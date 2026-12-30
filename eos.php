<?php
require_once __DIR__.'/inc/hr_history.php'; require_once __DIR__.'/inc/uae.php'; requireLogin(); ensureV2Tables();
$staff=isStaff();
$empId=$staff?(int)get('employee_id',0):uid();
$emp=$empId?q1("SELECT * FROM users WHERE id=?",[$empId]):null;
$joinDefault=$emp?(($emp['join_date']??null)?:($emp['joining_date']??'')):'';
$basicDefault=$emp?((float)(($emp['basic_salary']??null)?:($emp['salary']??0))):0;
$join=get('join_date',$joinDefault)?:$joinDefault;
$end=get('end_date',date('Y-m-d'))?:date('Y-m-d');
$basic=max(0.0,(float)get('basic_salary',$basicDefault?:''));
$unusedLeave=max(0.0,(float)get('unused_leave',0));
$noticePay=max(0.0,(float)get('notice_pay',0));
$otherDues=max(0.0,(float)get('other_dues',0));
$loanBal=$empId?loanBalance($empId,$end):0.0;
$pendingDed=0.0; if($empId && tableExists('v2_deductions')) $pendingDed=(float)qv("SELECT COALESCE(SUM(amount),0) FROM v2_deductions WHERE employee_id=? AND status IN ('pending','approved')",[$empId]);
$deductions=max(0.0,(float)get('deductions',$loanBal+$pendingDed));
$calc=($join && $basic>0)?eosGratuity($basic,$join,$end):null;
$leaveEncash=$calc?$unusedLeave*$calc['daily_basic']:0;
$finalTotal=$calc?($calc['gratuity']+$leaveEncash+$noticePay+$otherDues-$deductions):0;
layout_start('EOS Gratuity Calculator','eos.php','End-of-service benefits under UAE Labour Law (FDL 33/2021): 21 days/year for first 5 years, 30 days/year after, capped at 2 years\' wage');
?>
<section class="card"><div class="section-title"><h2>Calculate End-of-Service Gratuity</h2></div>
<form method="get"><div class="form-grid">
<?php if($staff):?><div class="field"><label>Employee (prefills joining date & basic salary)</label><select name="employee_id" onchange="this.form.submit()"><?=empOptions($empId?:null)?></select></div><?php endif;?>
<div class="field"><label>Joining date</label><input type="date" name="join_date" required value="<?=e($join)?>"></div>
<div class="field"><label>Last working day</label><input type="date" name="end_date" required value="<?=e($end)?>"></div>
<div class="field"><label>Monthly basic salary (AED)</label><input type="number" step="0.01" min="0" name="basic_salary" required value="<?=e($basic?:'')?>" placeholder="Basic only, without allowances"></div>
<div class="field"><label>Unused annual leave days (encashment)</label><input type="number" step="0.5" min="0" name="unused_leave" value="<?=e($unusedLeave?:'')?>"></div>
<div class="field"><label>Notice pay in lieu (AED, if any)</label><input type="number" step="0.01" min="0" name="notice_pay" value="<?=e($noticePay?:'')?>"></div>
<div class="field"><label>Other dues (AED: unpaid salary, overtime…)</label><input type="number" step="0.01" min="0" name="other_dues" value="<?=e($otherDues?:'')?>"></div>
<div class="field"><label>Deductions (AED: loans, advances…)</label><?php if($empId):?><small class="muted">Outstanding loan balance <?=e(money($loanBal))?> + pending deductions <?=e(money($pendingDed))?> pre-filled — edit if needed.</small><?php endif;?><input type="number" step="0.01" min="0" name="deductions" value="<?=e($deductions?:'')?>"></div>
</div><button class="btn btn-primary" type="submit">Calculate EOS</button>
<?php if($calc):?><button class="btn btn-outline" type="button" onclick="window.print()">Print</button><?php endif;?>
</form>
<p class="muted mt"><small>Gratuity is calculated on the <strong>basic wage only</strong> (allowances excluded), daily basic = monthly basic ÷ 30. Eligible after <?=e(uaeRule('eos_min_service_years'))?> year of continuous service; part years are pro-rata. Under FDL 33/2021 there is no reduction for resignation.</small></p>
</section>
<?php if($calc): $s=$calc['service']; ?>
<section class="grid grid-3 mb">
<div class="kpi"><div class="kpi-label">Length of service</div><div class="kpi-value"><?=e($s['years'])?>y <?=e($s['months'])?>m</div><div class="kpi-sub"><?=e($s['days'])?> days · <?=dFmt($join)?> – <?=dFmt($end)?></div></div>
<div class="kpi"><div class="kpi-label">Daily basic wage</div><div class="kpi-value"><?=money($calc['daily_basic'])?></div><div class="kpi-sub">Monthly basic <?=money($basic)?> ÷ 30</div></div>
<div class="kpi"><div class="kpi-label">Gratuity payable</div><div class="kpi-value"><?=money($calc['gratuity'])?></div><div class="kpi-sub"><?=$calc['eligible']?($calc['capped']?'Capped at 2 years\' wage':'Eligible'):'Not eligible — under 1 year of service'?></div></div>
</section>
<section class="card"><div class="section-title"><h2>Breakdown</h2></div><div class="table-wrap"><table>
<thead><tr><th>Item</th><th>Calculation</th><th class="right">Amount</th></tr></thead><tbody>
<tr><td>First 5 years</td><td><?=number_format($calc['first_years'],2)?> yrs × <?=e(uaeRule('eos_days_first5'))?> days × <?=money($calc['daily_basic'])?></td><td class="right"><?=money($calc['first_amount'])?></td></tr>
<tr><td>After 5 years</td><td><?=number_format($calc['after_years'],2)?> yrs × <?=e(uaeRule('eos_days_after5'))?> days × <?=money($calc['daily_basic'])?></td><td class="right"><?=money($calc['after_amount'])?></td></tr>
<tr><td>Cap (2 years' wage)</td><td><?=e(uaeRule('eos_cap_months'))?> × <?=money($basic)?></td><td class="right"><?=money($calc['cap'])?></td></tr>
<tr><td><strong>End-of-service gratuity</strong></td><td><?=$calc['eligible']?'':'Under 1 year — no gratuity due'?></td><td class="right"><strong><?=money($calc['gratuity'])?></strong></td></tr>
<?php if($unusedLeave>0):?><tr><td>Unused annual leave encashment</td><td><?=e($unusedLeave)?> days × <?=money($calc['daily_basic'])?></td><td class="right"><?=money($leaveEncash)?></td></tr><?php endif;?>
<?php if($noticePay>0):?><tr><td>Notice pay in lieu</td><td>Notice period <?=e(uaeRule('notice_min_days'))?>–<?=e(uaeRule('notice_max_days'))?> days as per contract</td><td class="right"><?=money($noticePay)?></td></tr><?php endif;?>
<?php if($otherDues>0):?><tr><td>Other dues</td><td>Unpaid salary / overtime / reimbursements</td><td class="right"><?=money($otherDues)?></td></tr><?php endif;?>
<?php if($deductions>0):?><tr><td>Deductions</td><td>Loans <?=e(money($loanBal))?> + pending deductions <?=e(money($pendingDed))?> / advances / recoveries</td><td class="right">-<?=money($deductions)?></td></tr><?php endif;?>
<tr><td><strong>Total final settlement</strong></td><td>Pay by <strong><?=dFmt($calc['final_dues_deadline'])?></strong> (within <?=e(uaeRule('final_dues_days'))?> days of contract end)</td><td class="right"><strong><?=money($finalTotal)?></strong></td></tr>
</tbody></table></div>
<p class="muted mt"><small>Notes: unpaid leave / absence without pay is excluded from service; dismissal for gross misconduct (Article 44) may forfeit gratuity; part-time employees are paid pro-rata by hours. Confirm special cases with MoHRE. See <a href="uae_rules.php">UAE Labour Law Rules</a>.</small></p>
</section>
<?php elseif($join||$basic>0):?>
<section class="card"><?=emptyState('Enter joining date and monthly basic salary','Gratuity needs both values. Basic salary is without allowances.')?></section>
<?php endif;?>
<?php layout_end(); ?>
