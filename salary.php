<?php
require_once __DIR__.'/inc/hr_history.php'; requireStaff(); ensureV2Tables();
$empId=(int)get('employee_id',0);
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 if(!isAdmin()){flash('error','Only HR/admin can change salary.');redirect('salary.php'.($empId?'?employee_id='.$empId:''));}
 $target=(int)post('employee_id',$empId);
 try{
  if(post('action')==='structure'){
   [$old,$new,$inc,$pct]=saveSalaryStructure($target,[
     'basic'=>post('basic'),'housing'=>post('housing'),'transport'=>post('transport'),
     'other'=>post('other'),'fixed_deductions'=>post('fixed_deductions')],
     post('effective_date',date('Y-m-d'))?:date('Y-m-d'),trim((string)post('reason')),
     post('change_type','increment')?:'increment');
   flash('success','Salary saved: '.money($old).' → '.money($new).' ('.($inc>=0?'+':'').money($inc).', '.$pct.'%) effective '.dFmt(post('effective_date')).'. Increment history updated.');
  }
  if(post('action')==='deduction_add'){
   insertRaw('v2_deductions',['company_id'=>$_SESSION['company_id']??1,'employee_id'=>$target,'user_id'=>$target,
     'deduction_type'=>post('deduction_type','Other'),'amount'=>max(0.0,(float)post('amount')),
     'deduction_date'=>post('deduction_date',date('Y-m-d'))?:date('Y-m-d'),
     'reason'=>trim((string)post('reason')),'status'=>post('status','pending'),'created_by'=>uid()]);
   logActivity('deduction_add','Deduction '.money(post('amount')).' for employee #'.$target.' on '.post('deduction_date'));
   flash('success','Deduction recorded. It will be deducted in that month\'s payroll when status is approved/applied.');
  }
  if(post('action')==='deduction_status'){
   updateRaw('v2_deductions',(int)post('id'),['status'=>post('status')]);
   flash('success','Deduction status updated.');
  }
  if(post('action')==='deduction_delete'){
   x("DELETE FROM v2_deductions WHERE id=?",[(int)post('id')]); flash('success','Deduction deleted.');
  }
  if(post('action')==='history_delete'){
   $hid=(int)post('id');
   $row=q1("SELECT * FROM v2_salary_history WHERE id=? AND employee_id=?",[$hid,$target]);
   if(!$row) throw new RuntimeException('Salary history record not found.');
   x("DELETE FROM v2_salary_history WHERE id=? AND employee_id=?",[$hid,$target]);
   // Revert current salary to latest remaining history row (or zero if none).
   $u2=q1("SELECT * FROM users WHERE id=?",[$target]);
   $latest=q1("SELECT * FROM v2_salary_history WHERE employee_id=? ORDER BY effective_date DESC,id DESC LIMIT 1",[$target]);
   if($latest){ $s2=salaryStructure($u2);
     updateRaw('users',$target,['basic_salary'=>$s2['basic'],'salary'=>$s2['basic'],
       'allowances'=>$s2['allowances'],'deductions'=>$s2['fixed_deductions']]);
     flash('success','Salary history record deleted. Current salary reverted to '.money($s2['gross']).' (effective '.dFmt($s2['effective_date']).').');
   } else {
     updateRaw('users',$target,['basic_salary'=>0,'salary'=>0,'allowances'=>0,'deductions'=>0]);
     flash('success','Salary history record deleted. No history left — current salary reset to AED 0.');
   }
   logActivity('salary_history_delete','Deleted salary history #'.$hid.' for employee #'.$target.' (was gross '.money($row['gross_salary']??0).' effective '.($row['effective_date']??'').')');
  }
  if(post('action')==='transfer'){
   $summary=saveTransfer($target,(int)post('branch_id')?:null,trim((string)post('department')),
     trim((string)post('designation')),post('effective_date',date('Y-m-d'))?:date('Y-m-d'),
     trim((string)post('reason')),post('change_type','transfer')?:'transfer');
   flash('success',$summary.'. Position history updated.');
  }
 }catch(Throwable $e){ flash('error',$e->getMessage()); }
 redirect('salary.php?employee_id='.$target);
}
layout_start('Salary & Increments','salary.php','UAE salary structure (basic + housing + transport + other), increment history with dates, and deduction records');
if(!$empId){
 $search=trim((string)get('q')); $page=max(1,(int)get('page',1)); $per=25; $off=($page-1)*$per;
 $where="role='employee' AND status='active'"; $params=[];
 if($search!==''){$where.=" AND (name LIKE ? OR email LIKE ? OR employee_id LIKE ? OR department LIKE ?)";$like='%'.$search.'%';$params=[$like,$like,$like,$like];}
 $total=(int)qv("SELECT COUNT(*) FROM users WHERE $where",$params);
 $pages=max(1,(int)ceil($total/$per)); if($page>$pages){$page=$pages;$off=($page-1)*$per;}
 $emps=q("SELECT * FROM users WHERE $where ORDER BY name LIMIT $per OFFSET $off",$params);
 $grossTotal=0; foreach(q("SELECT * FROM users WHERE role='employee' AND status='active'") as $u2) $grossTotal+=salaryStructure($u2)['gross'];
 ?>
 <section class="grid grid-3 mb">
 <div class="kpi"><div class="kpi-label">Employees</div><div class="kpi-value"><?=$total?></div></div>
 <div class="kpi"><div class="kpi-label">Total Monthly Gross</div><div class="kpi-value" style="font-size:24px"><?=e(money($grossTotal))?></div><div class="kpi-sub">Basic + allowances</div></div>
 <div class="kpi"><div class="kpi-label">Salary Records</div><div class="kpi-value"><?=(int)qv("SELECT COUNT(*) FROM v2_salary_history")?></div><div class="kpi-sub">Structures & increments</div></div></section>
 <form class="toolbar" method="get"><div class="field search-field"><label>Search employees</label><input name="q" value="<?=e($search)?>" placeholder="Name, ID, email or department"></div>
 <button class="btn btn-primary" type="submit">Search</button><a class="btn btn-outline" href="salary.php">Reset</a></form>
 <section class="card"><p class="muted small"><?=$total?> employees · page <?=$page?> of <?=$pages?></p><div class="table-wrap"><table>
 <thead><tr><th>Employee</th><th>Basic</th><th>Housing</th><th>Transport</th><th>Other</th><th>Gross</th><th>Fixed Ded.</th><th>Net</th><th>Effective</th><th></th></tr></thead><tbody>
 <?php if(!$emps):?><tr><td colspan="10"><?=emptyState('No employees match')?></td></tr><?php endif;?>
 <?php foreach($emps as $u2): $s=salaryStructure($u2);?><tr>
 <td><strong><?=nt($u2['name']??null)?></strong><br><small class="muted"><?=e(($u2['designation']??null)?:'—')?> · <?=e(($u2['department']??null)?:'—')?></small></td>
 <td><?=e(money($s['basic']))?></td><td><?=e(money($s['housing']))?></td><td><?=e(money($s['transport']))?></td><td><?=e(money($s['other']))?></td>
 <td><strong><?=e(money($s['gross']))?></strong></td><td><?=e(money($s['fixed_deductions']))?></td><td><?=e(money($s['net']))?></td>
 <td><?=$s['effective_date']?dFmt($s['effective_date']):badge('Not set','amber')?></td>
 <td class="right"><a class="btn btn-outline btn-sm" href="salary.php?employee_id=<?=(int)$u2['id']?>">History</a></td></tr><?php endforeach;?>
 </tbody></table></div>
 <?php if($pages>1):?><nav class="pagination mt"><?php for($i=1;$i<=$pages;$i++):?><a class="btn <?=$i===$page?'btn-primary':'btn-outline'?> btn-sm" href="?<?=e(http_build_query(['q'=>$search,'page'=>$i]))?>"><?=$i?></a><?php endfor;?></nav><?php endif;?>
 </section>
 <?php layout_end(); exit;
}
$u=q1("SELECT u.*,b.name branch_name FROM users u LEFT JOIN branches b ON b.id=u.branch_id WHERE u.id=?",[$empId]);
if(!$u){flash('error','Employee not found.');redirect('salary.php');}
$s=salaryStructure($u); $history=salaryHistory($empId); $deds=deductionRecords($empId); $transfers=transferHistory($empId);
$branches=tableExists('branches')?q("SELECT id,name FROM branches ORDER BY name"):[];
pageActions('<a class="btn btn-outline" href="salary.php">← All Salaries</a><a class="btn btn-outline" href="employee.php?id='.$empId.'">Profile</a><a class="btn btn-outline" href="eos.php?employee_id='.$empId.'">EOS</a><a class="btn btn-outline" href="clearance.php?employee_id='.$empId.'">Clearance</a>');
?>
<section class="card"><div class="flex"><span class="avatar avatar-fallback" style="width:56px;height:56px;flex-basis:56px;font-size:20px"><?=e(initials($u['name']??null))?></span>
<div class="grow"><h2 style="margin:0"><?=nt($u['name']??null)?></h2><p class="muted" style="margin:4px 0"><?=e(($u['designation']??null)?:'—')?> · <?=e(($u['department']??null)?:'—')?> · <?=e(($u['branch_name']??null)?:'—')?> · Joined <?=dFmt(empJoinDate($u))?></p></div>
<div style="text-align:right"><div class="muted small">Current gross</div><strong style="font-size:22px"><?=e(money($s['gross']))?></strong><br><small class="muted">Net <?=e(money($s['net']))?><?=$s['effective_date']?' · from '.dFmt($s['effective_date']):''?></small></div></div></section>

<section class="grid grid-5 mb">
<?php foreach([['Basic',$s['basic']],['Housing',$s['housing']],['Transport',$s['transport']],['Other Allowances',$s['other']],['Fixed Deductions',$s['fixed_deductions']]] as [$lbl,$val]):?>
<div class="kpi"><div class="kpi-label"><?=e($lbl)?></div><div class="kpi-value" style="font-size:20px"><?=e(money($val))?></div></div><?php endforeach;?></section>

<?php if(isAdmin()):?>
<section class="grid grid-2">
<div class="card"><div class="section-title"><h2>New Salary / Increment</h2></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="structure"><input type="hidden" name="employee_id" value="<?=$empId?>">
<div class="form-grid">
<div class="field"><label>Change type</label><select name="change_type"><?=statusSelect(['increment','initial','promotion','adjustment','correction'],'increment')?></select></div>
<div class="field"><label>Effective date</label><input type="date" name="effective_date" required value="<?=date('Y-m-d')?>"></div>
<div class="field"><label>Basic salary (AED)</label><input type="number" step="0.01" min="0" name="basic" required value="<?=e($s['basic']?:'')?>"></div>
<div class="field"><label>Housing allowance (AED)</label><input type="number" step="0.01" min="0" name="housing" value="<?=e($s['housing']?:'')?>"></div>
<div class="field"><label>Transport allowance (AED)</label><input type="number" step="0.01" min="0" name="transport" value="<?=e($s['transport']?:'')?>"></div>
<div class="field"><label>Other allowances (AED)</label><input type="number" step="0.01" min="0" name="other" value="<?=e($s['other']?:'')?>"></div>
<div class="field"><label>Fixed monthly deductions (AED)</label><input type="number" step="0.01" min="0" name="fixed_deductions" value="<?=e($s['fixed_deductions']?:'')?>"></div>
<div class="field"><label>Reason</label><input name="reason" placeholder="Annual increment 2026"></div></div>
<p class="muted small">Old gross <?=e(money($s['gross']))?> — the increment amount and % will be calculated and saved in history with the date.</p>
<button class="btn btn-primary" type="submit">Save Salary / Increment</button></form></div>

<div class="card"><div class="section-title"><h2>Add Deduction</h2></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="deduction_add"><input type="hidden" name="employee_id" value="<?=$empId?>">
<div class="form-grid">
<div class="field"><label>Deduction type</label><select name="deduction_type"><?php foreach(['Absence','Late','Loan/Advance','Damage/Loss','Uniform/ID','Other'] as $t):?><option><?=e($t)?></option><?php endforeach;?></select></div>
<div class="field"><label>Amount (AED)</label><input type="number" step="0.01" min="0" name="amount" required></div>
<div class="field"><label>Deduction date</label><input type="date" name="deduction_date" required value="<?=date('Y-m-d')?>"></div>
<div class="field"><label>Status</label><select name="status"><?=statusSelect(['pending','approved','applied','waived'],'pending')?></select></div>
<div class="field span2"><label>Reason</label><input name="reason" placeholder="Reason with date reference"></div></div>
<button class="btn btn-primary" type="submit">Record Deduction</button></form>
<div class="section-title" style="margin-top:22px"><h2>Transfer / Promotion</h2></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="transfer"><input type="hidden" name="employee_id" value="<?=$empId?>">
<div class="form-grid">
<div class="field"><label>Change type</label><select name="change_type"><?=statusSelect(['transfer','promotion','department_change','branch_transfer'],'transfer')?></select></div>
<div class="field"><label>Effective date</label><input type="date" name="effective_date" required value="<?=date('Y-m-d')?>"></div>
<div class="field"><label>New branch</label><select name="branch_id"><option value="">Keep current (<?=e(($u['branch_name']??null)?:'—')?>)</option><?php foreach($branches as $b):?><option value="<?=(int)$b['id']?>"><?=e($b['name'])?></option><?php endforeach;?></select></div>
<div class="field"><label>New department</label><input name="department" placeholder="<?=e(($u['department']??null)?:'Department')?>"></div>
<div class="field"><label>New designation / position</label><input name="designation" placeholder="<?=e(($u['designation']??null)?:'Designation')?>"></div>
<div class="field"><label>Reason</label><input name="reason"></div></div>
<button class="btn btn-primary" type="submit">Save Transfer / Promotion</button></form></div>
</section>
<?php endif;?>

<section class="card"><div class="section-title"><h2>Salary &amp; Increment History</h2></div><div class="table-wrap"><table>
<thead><tr><th>Effective Date</th><th>Type</th><th>Basic</th><th>Housing</th><th>Transport</th><th>Other</th><th>Gross</th><th>Increment</th><th>Reason</th><th>Actions</th></tr></thead><tbody>
<?php if(!$history):?><tr><td colspan="10"><?=emptyState('No salary history yet','Save the first salary structure from the form above — every increment will appear here with its date.')?></td></tr><?php endif;?>
<?php foreach($history as $h): $inc=(float)($h['increment_amount']??0);?><tr>
<td><strong><?=dFmt($h['effective_date']??null)?></strong></td><td><?=badge(ucwords(str_replace('_',' ',(string)($h['change_type']??'record'))))?></td>
<td><?=e(money($h['basic_salary']??0))?></td><td><?=e(money($h['housing_allowance']??0))?></td><td><?=e(money($h['transport_allowance']??0))?></td><td><?=e(money($h['other_allowances']??0))?></td>
<td><strong><?=e(money($h['gross_salary']??0))?></strong></td>
<td><?=$inc!=0?badge(($inc>0?'+':'').money($inc).' ('.($h['increment_percent']??0).'%)',$inc>0?'green':'red'):'—'?></td>
<td><?=e(($h['reason']??null)?:'—')?></td>
<td class="right"><?php if(isAdmin()&&!empty($h['id'])&&empty($h['legacy'])):?><form method="post"><?=csrfField()?><input type="hidden" name="action" value="history_delete"><input type="hidden" name="employee_id" value="<?=$empId?>"><input type="hidden" name="id" value="<?=(int)$h['id']?>"><button class="btn btn-outline btn-sm" style="color:var(--red)" type="submit" data-confirm="Delete this salary/increment record? Current salary pichle record par revert ho jayegi.">Delete / Revert</button></form><?php else:?>—<?php endif;?></td></tr><?php endforeach;?>
</tbody></table></div></section>

<section class="grid grid-2">
<div class="card"><div class="section-title"><h2>Deduction Records</h2></div>
<?php if(!$deds)echo emptyState('No deductions recorded');foreach($deds as $d):?>
<div class="list-row"><span class="grow"><strong><?=e($d['deduction_type']??'Deduction')?> — <?=e(money($d['amount']??0))?></strong><br><small class="muted"><?=dFmt($d['deduction_date']??null)?><?=($d['reason']??'')?' · '.e($d['reason']):''?></small></span><?=statusBadge($d['status']??null)?>
<?php if(isAdmin()):?><form method="post" class="flex"><?=csrfField()?><input type="hidden" name="action" value="deduction_status"><input type="hidden" name="employee_id" value="<?=$empId?>"><input type="hidden" name="id" value="<?=(int)$d['id']?>">
<select name="status" style="width:auto"><?=statusSelect(['pending','approved','applied','waived'],$d['status'])?></select><button class="btn btn-outline btn-sm" type="submit">Save</button></form>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="deduction_delete"><input type="hidden" name="employee_id" value="<?=$empId?>"><input type="hidden" name="id" value="<?=(int)$d['id']?>"><button class="btn btn-outline btn-sm" style="color:var(--red)" data-confirm="Delete this deduction?" type="submit">Delete</button></form><?php endif;?></div><?php endforeach;?></div>

<div class="card"><div class="section-title"><h2>Transfer &amp; Position History</h2></div>
<?php if(!$transfers)echo emptyState('No transfers recorded','Where they were, in which position — every transfer/promotion will appear here with its date.');foreach($transfers as $t):?>
<div class="list-row"><span class="grow"><strong><?=e(ucfirst((string)($t['change_type']??'transfer')))?> — <?=dFmt($t['effective_date']??null)?></strong><br>
<small class="muted"><?=e(($t['from_branch']??null)?:'—')?> / <?=e(($t['from_department']??null)?:'—')?> / <?=e(($t['from_designation']??null)?:'—')?>
→ <strong><?=e(($t['to_branch']??null)?:'—')?> / <?=e(($t['to_department']??null)?:'—')?> / <?=e(($t['to_designation']??null)?:'—')?></strong><?=($t['reason']??'')?' · '.e($t['reason']):''?></small></span></div><?php endforeach;?></div>
</section>
<?php layout_end(); ?>
