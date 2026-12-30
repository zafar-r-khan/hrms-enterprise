<?php
require_once __DIR__.'/inc/crud.php'; require_once __DIR__.'/inc/mohre.php'; requireLogin(); ensureV2Tables();
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 if(!isAdmin()){ flash('error','Only admin/HR can change UAE rule settings.'); redirect('uae_rules.php'); }
 if(post('action')==='save_rules'){
  // Statutory guardrails: policy may be MORE generous than FDL 33/2021,
  // never less. Clamp saved values to the legal floor/ceiling.
  $floors=['annual_leave_days'=>30,'sick_leave_days'=>90,'sick_full_pay_days'=>15,'maternity_leave_days'=>60,
    'maternity_full_pay_days'=>45,'parental_leave_days'=>5,'bereavement_spouse_days'=>5,'bereavement_family_days'=>3,
    'notice_min_days'=>30,'ramadan_reduction_hours'=>2,'overtime_normal_pct'=>25,'overtime_night_pct'=>50,'eos_days_first5'=>21,'eos_days_after5'=>30];
  $ceilings=['probation_max_months'=>6,'notice_max_days'=>90,'work_hours_per_day'=>8,'work_hours_per_week'=>48,
    'max_overtime_hours_day'=>2,'final_dues_days'=>14];
  foreach(uaeDefaults() as $key=>$def){
   $v=post('uae_'.$key);
   if($v!=='' && is_numeric($v) && (float)$v>=0){
     $v=(float)$v;
     if(isset($floors[$key])) $v=max($v,$floors[$key]);
     if(isset($ceilings[$key])) $v=min($v,$ceilings[$key]);
     setSetting('uae_'.$key,(string)($v+0));
   }
  }
  logActivity('uae_rules_update','UAE Labour Law settings updated');
  flash('success','UAE rule settings saved. Company policy may be more generous than the statutory minimum, never less.');
 }
 if(post('action')==='save_ramadan'){
  setSetting('ramadan_start',post('ramadan_start')); setSetting('ramadan_end',post('ramadan_end'));
  logActivity('ramadan_update','Ramadan window '.post('ramadan_start').' to '.post('ramadan_end'));
  flash('success','Ramadan dates saved. Attendance standard hours reduce by '.uaeRule('ramadan_reduction_hours').' hrs in this window.');
 }
 if(post('action')==='seed_types'){
  [$created,$updated]=ensureUaeLeaveTypes();
  flash('success','UAE leave types ready: '.$created.' created, '.$updated.' updated.');
 }
 if(post('action')==='allocate'){
  $empIds=q("SELECT id FROM users WHERE role='employee' AND status='active'");
  $rows=0; foreach($empIds as $e2) $rows+=allocateLeaveBalances((int)$e2['id'],(int)date('Y'));
  flash('success','Leave balances allocated for '.count($empIds).' employees for '.date('Y').' ('.$rows.' balance rows).');
 }
 redirect('uae_rules.php');}
$r=uaeRules();
// Mini calculators (GET, no data saved)
$sickDays=max(0.0,(float)get('sick_days',0)); $dailyWage=max(0.0,(float)get('daily_wage',0));
$sick=$sickDays>0?sickLeavePaySplit($sickDays,$dailyWage):null;
$otBasic=max(0.0,(float)get('ot_basic',0)); $otHours=max(0.0,(float)get('ot_hours',0));
$ot=$otHours>0?overtimePay($otBasic,$otHours,get('ot_when')==='night'):null;
$joinCalc=get('join_date',''); $annualCalc=$joinCalc?annualLeaveEntitlement($joinCalc):null;
$svcCalc=$joinCalc?serviceLength($joinCalc):null;
layout_start('UAE Labour Law Rules','uae_rules.php','Ministry of Human Resources & Emiratisation (MoHRE) · Federal Decree-Law No. 33 of 2021, private sector');
function ruleRow(string $label,$value,string $note=''): void {
 echo '<div class="list-row"><span class="grow"><strong>'.e($label).'</strong>'.($note?'<br><small class="muted">'.e($note).'</small>':'').'</span>'.badge((string)$value,'indigo').'</div>';
}
?>
<section class="card"><div class="section-title"><h2>Leave Entitlements</h2>
<?php if(isAdmin()):?><div class="flex">
<form method="post" style="display:inline"><?=csrfField()?><input type="hidden" name="action" value="seed_types"><button class="btn btn-outline btn-sm" type="submit" data-confirm="Create/update UAE statutory leave types?">Create UAE Leave Types</button></form>
<form method="post" style="display:inline"><?=csrfField()?><input type="hidden" name="action" value="allocate"><button class="btn btn-outline btn-sm" type="submit" data-confirm="Allocate <?=date('Y')?> balances for all active employees by service length? Used days are kept.">Allocate Balances <?=date('Y')?></button></form>
<a class="btn btn-outline btn-sm" href="leave.php">Leave Types (Edit / Delete)</a></div><?php endif;?></div>
<?php
ruleRow('Annual leave', $r['annual_leave_days'].' calendar days / year', 'After 1 year of service. At 6–12 months: '.$r['annual_accrual_per_month'].' days per completed month. Public holidays falling inside annual leave count within it unless policy says otherwise; unused leave may be carried forward / encashed per policy and on termination.');
ruleRow('Sick leave', $r['sick_leave_days'].' days / year', 'After probation, with medical report: first '.$r['sick_full_pay_days'].' days full pay, next '.$r['sick_half_pay_days'].' days half pay, remaining '.$r['sick_unpaid_days'].' days unpaid. Not payable during probation (unpaid, conditions apply).');
ruleRow('Maternity leave', $r['maternity_leave_days'].' days', $r['maternity_full_pay_days'].' days full pay + '.$r['maternity_half_pay_days'].' days half pay. Extra unpaid leave may be taken for illness of mother/child with medical report; nursing breaks after return.');
ruleRow('Parental leave', $r['parental_leave_days'].' working days', 'Either parent, paid, taken within 6 months of the child\'s birth.');
ruleRow('Bereavement leave', $r['bereavement_spouse_days'].' / '.$r['bereavement_family_days'].' days', $r['bereavement_spouse_days'].' days on death of spouse; '.$r['bereavement_family_days'].' days on death of parent, child, sibling, grandparent or grandchild.');
ruleRow('Hajj leave', $r['hajj_leave_days'].' days unpaid', 'Once during service, subject to approval/policy. Not a paid statutory entitlement under FDL 33/2021.');
ruleRow('Study / exam leave', $r['study_leave_days'].' days paid', 'For employees enrolled in an approved UAE educational institution, after 2 years of service, to sit exams (conditions apply).');
?>
</section>
<section class="grid grid-2">
<div class="card"><div class="section-title"><h2>Contract, Probation & Notice</h2></div>
<?php
ruleRow('Probation period', 'Max '.$r['probation_max_months'].' months', 'Must be stated in the contract; cannot be extended or repeated with the same employer. Notice rules apply during probation (generally 14 days; 30/90 days in specific cases).');
ruleRow('Notice period', $r['notice_min_days'].'–'.$r['notice_max_days'].' days', 'After probation, as agreed in the contract, minimum '.$r['notice_min_days'].' and maximum '.$r['notice_max_days'].' days. Pay in lieu if not served.');
ruleRow('Contract type', 'Fixed term', 'All contracts are fixed-term (max 3 years, renewable) under FDL 33/2021. Part-time, temporary and flexible work models are permitted.');
ruleRow('Final dues', 'Within '.$r['final_dues_days'].' days', 'All end-of-service dues (gratuity, unused leave, notice pay, unpaid salary) must be paid within '.$r['final_dues_days'].' days of contract end.');
?>
<a class="btn btn-primary mt" href="eos.php">EOS Gratuity Calculator</a></div>
<div class="card"><div class="section-title"><h2>Working Hours & Overtime</h2></div>
<?php
ruleRow('Normal working hours', $r['work_hours_per_day'].' hrs/day · '.$r['work_hours_per_week'].' hrs/week', 'Excluding breaks (1–2 hours, not counted). At least 12 hours rest between working days in split-shift cases.');
ruleRow('Ramadan hours', '-'.$r['ramadan_reduction_hours'].' hours/day', 'Working hours are reduced by '.$r['ramadan_reduction_hours'].' hours daily during Ramadan for all employees.');
ruleRow('Overtime (normal)', 'Basic +'.$r['overtime_normal_pct'].'%', 'Hours beyond normal working hours, normally max '.$r['max_overtime_hours_day'].' hours/day (exceptions apply).');
ruleRow('Overtime (night / rest day / holiday)', 'Basic +'.$r['overtime_night_pct'].'%', 'Work between 10pm and 4am, on the weekly rest day, or on a public holiday. A substitute rest day may be given for rest-day work.');
ruleRow('Weekly rest', 'Min. 1 day / week', 'As per contract/policy (commonly Friday, or Saturday–Sunday weekend).');
?>
</div></section>
<section class="grid grid-2">
<div class="card"><div class="section-title"><h2>WPS & Salary</h2></div>
<?php
ruleRow('Wage Protection System (WPS)', 'Mandatory', 'Salaries must be paid through WPS (bank/exchange house) on the contractual due date, in AED, with a payslip showing basic, allowances and deductions. Keep IBAN and labour card details updated in the employee profile.');
ruleRow('Salary records', 'Payslip every month', 'Use Payroll to process monthly salary and generate payslips; employees see them in My Payslips.');
?>
<a class="btn btn-outline mt" href="payroll.php">Open Payroll & WPS</a></div>
<div class="card"><div class="section-title"><h2>UAE Documents & Expiry</h2></div>
<?php
ruleRow('Emirates ID', 'Renew before expiry', 'Keep Emirates ID number and expiry in the employee profile; fines apply for late renewal.');
ruleRow('Residence visa', 'Renew before expiry', 'Visa expiry, medical and Emirates ID renewal must be tracked; overstay fines apply.');
ruleRow('Labour card / work permit', 'MoHRE', 'Work permit must stay valid for the employee to work legally; renew through MoHRE.');
ruleRow('Passport', 'Min. 6 months validity', 'Track passport expiry for visa renewal and travel.');
ruleRow('Expiry alerts', $r['doc_expiry_alert_days'].' days ahead', 'Dashboard and Expiry Alerts flag documents expiring within the alert window.');
?>
<a class="btn btn-outline mt" href="expiry.php">Open Expiry Alerts</a></div>
</section>
<section class="card"><div class="section-title"><h2>Quick Calculators</h2></div>
<form method="get"><div class="form-grid">
<div class="field"><label>Joining date (annual leave entitlement)</label><input type="date" name="join_date" value="<?=e($joinCalc)?>"></div>
<div class="field"><label>Sick days taken this year</label><input type="number" step="0.5" min="0" name="sick_days" value="<?=e($sickDays?:'')?>"></div>
<div class="field"><label>Daily wage (AED, optional)</label><input type="number" step="0.01" min="0" name="daily_wage" value="<?=e($dailyWage?:'')?>"></div>
<div class="field"><label>Monthly basic salary (AED, overtime)</label><input type="number" step="0.01" min="0" name="ot_basic" value="<?=e($otBasic?:'')?>"></div>
<div class="field"><label>Overtime hours</label><input type="number" step="0.5" min="0" name="ot_hours" value="<?=e($otHours?:'')?>"></div>
<div class="field"><label>Overtime when</label><select name="ot_when"><option value="normal" <?=get('ot_when')!=='night'?'selected':''?>>Normal (+<?=e($r['overtime_normal_pct'])?>%)</option><option value="night" <?=get('ot_when')==='night'?'selected':''?>>Night 10pm–4am / rest day / holiday (+<?=e($r['overtime_night_pct'])?>%)</option></select></div>
</div><button class="btn btn-primary" type="submit">Calculate</button></form>
<?php if($svcCalc):?><div class="list-row mt"><span class="grow"><strong>Service: <?=e($svcCalc['years'])?> yr <?=e($svcCalc['months'])?> mo <?=e($svcCalc['days'])?> days</strong><br><small class="muted">Probation ends <?=dFmt(probationEndDate($joinCalc))?> (max <?=e($r['probation_max_months'])?> months)</small></span><?=badge('Annual leave: '.$annualCalc.' days','green')?></div><?php endif;?>
<?php if($sick):?><div class="list-row"><span class="grow"><strong>Sick leave pay split</strong><br><small class="muted"><?=e($sick['full_days'])?> full-pay · <?=e($sick['half_days'])?> half-pay · <?=e($sick['unpaid_days'])?> unpaid<?= $sick['beyond_days']>0?' · '.e($sick['beyond_days']).' beyond 90 days':''?></small></span><?php if($sick['pay']!==null) echo badge(money($sick['pay']),'green');?></div><?php endif;?>
<?php if($ot):?><div class="list-row"><span class="grow"><strong>Overtime pay</strong><br><small class="muted">Hourly basic <?=money($ot['hourly_basic'])?> × <?=e($ot['hours'])?> hrs × (1 + <?=e($ot['premium_pct'])?>%)</small></span><?=badge(money($ot['pay']),'green')?></div><?php endif;?>
</section>
<?php if(isAdmin()):?>
<section class="card"><div class="section-title"><h2>UAE Rule Settings (Admin)</h2></div>
<p class="muted">Statutory defaults from FDL 33/2021. Change only where company policy/contract is more generous; these values drive leave allocation, calculators and EOS.</p>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="save_rules"><div class="form-grid">
<?php $labels=['annual_leave_days'=>'Annual leave days/year','annual_accrual_per_month'=>'Annual accrual days/month (6–12 mo)','sick_leave_days'=>'Sick leave days/year','sick_full_pay_days'=>'Sick full-pay days','sick_half_pay_days'=>'Sick half-pay days','sick_unpaid_days'=>'Sick unpaid days','maternity_leave_days'=>'Maternity total days','maternity_full_pay_days'=>'Maternity full-pay days','maternity_half_pay_days'=>'Maternity half-pay days','parental_leave_days'=>'Parental working days','bereavement_spouse_days'=>'Bereavement (spouse) days','bereavement_family_days'=>'Bereavement (family) days','hajj_leave_days'=>'Hajj leave days (unpaid)','study_leave_days'=>'Study/exam leave days','probation_max_months'=>'Probation max months','notice_min_days'=>'Notice min days','notice_max_days'=>'Notice max days','work_hours_per_day'=>'Work hours/day','work_hours_per_week'=>'Work hours/week','ramadan_reduction_hours'=>'Ramadan reduction hours','overtime_normal_pct'=>'Overtime normal %','overtime_night_pct'=>'Overtime night/holiday %','max_overtime_hours_day'=>'Max overtime hrs/day','eos_days_first5'=>'EOS days/year (first 5 yrs)','eos_days_after5'=>'EOS days/year (after 5 yrs)','eos_cap_months'=>'EOS cap (months of wage)','eos_min_service_years'=>'EOS min service years','final_dues_days'=>'Final dues within days','doc_expiry_alert_days'=>'Document expiry alert days'];
foreach($labels as $key=>$label):?>
<div class="field"><label><?=e($label)?></label><input type="number" step="any" min="0" name="uae_<?=e($key)?>" value="<?=e($r[$key])?>"></div>
<?php endforeach;?>
</div><button class="btn btn-primary" type="submit">Save UAE Settings</button></form></section>
<?php endif;?>
<?php if(isAdmin()):?><section class="card"><div class="section-title"><h2>Ramadan Working Hours</h2><?=ramadanActive()?badge('Ramadan active now','green'):badge('Not active','grey')?></div>
<p class="muted">Set the Ramadan window: attendance standard day becomes <?=(float)uaeRule('work_hours_per_day')-(float)uaeRule('ramadan_reduction_hours')?> hours (-<?=e(uaeRule('ramadan_reduction_hours'))?> hrs) and overtime / weekly-rest warnings apply automatically.</p>
<form method="post" class="flex"><?=csrfField()?><input type="hidden" name="action" value="save_ramadan">
<div class="field narrow"><label>Ramadan Start</label><input type="date" name="ramadan_start" value="<?=e(getSetting('ramadan_start')?:'')?>"></div>
<div class="field narrow"><label>Ramadan End</label><input type="date" name="ramadan_end" value="<?=e(getSetting('ramadan_end')?:'')?>"></div>
<button class="btn btn-primary" type="submit">Save Ramadan Dates</button></form></section><?php endif;?>
<p class="muted"><small>Reference: UAE Federal Decree-Law No. 33 of 2021 on Regulation of Labour Relations and its executive regulations (MoHRE). Free-zone / DIFC / ADGM and government employees may follow different rules. This page is HR guidance, not legal advice — confirm special cases with MoHRE or a UAE labour lawyer.</small></p>
<?php layout_end(); ?>
