<?php
require_once __DIR__.'/inc/crud.php'; require_once __DIR__.'/inc/mohre.php'; requireStaff(); ensureMohreTables();
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck(); $act=post('action');
 if($act==='add'){
  $exit=post('exit_date')?:date('Y-m-d');
  $g=(float)post('gratuity');$l=(float)post('leave_encashment');$n=(float)post('notice_pay');$u=(float)post('unpaid_salary');$d=(float)post('deductions');
  $total=max(0,$g+$l+$n+$u-$d); $due=date('Y-m-d',strtotime($exit.' +'.(int)uaeRule('final_dues_days').' days'));
  insertDynamic('v2_final_dues',['company_id'=>$_SESSION['company_id']??1,'employee_id'=>(int)post('employee_id'),
   'exit_date'=>$exit,'reason'=>post('reason'),'gratuity'=>$g,'leave_encashment'=>$l,'notice_pay'=>$n,
   'unpaid_salary'=>$u,'deductions'=>$d,'total_due'=>$total,'due_date'=>$due,'status'=>'pending',
   'notes'=>post('notes'),'created_by'=>uid()]);
  flash('success','Final dues recorded. Pay by '.dFmt($due).' (14-day rule).');
  logActivity('final_dues_add','Final dues for employee #'.post('employee_id').' due '.$due);
 } elseif($act==='pay'){
  $r=q1("SELECT * FROM v2_final_dues WHERE id=?",[(int)post('id')]);
  $paidDate=post('paid_date')?:date('Y-m-d'); $amt=(float)post('paid_amount');
  updateDynamic('v2_final_dues',(int)post('id'),['paid_date'=>$paidDate,'paid_amount'=>$amt,
   'payment_ref'=>post('payment_ref'),'status'=>($r&&$amt>=(float)$r['total_due'])?'paid':'pending']);
  flash('success','Payment recorded.'); logActivity('final_dues_pay','Final dues #'.post('id').' paid '.money($amt));
 } elseif($act==='delete'){ x("DELETE FROM v2_final_dues WHERE id=?",[(int)post('id')]); flash('success','Record deleted.'); }
 redirect('final_dues.php');}
$rows=q("SELECT f.*,u.name,u.department FROM v2_final_dues f JOIN users u ON u.id=f.employee_id ORDER BY f.due_date ASC LIMIT 100");
$overdue=0;$pendingAmt=0; foreach($rows as $r){$st=finalDuesStatus($r); if($st==='overdue')$overdue++; if($st!=='paid')$pendingAmt+=(float)$r['total_due']-(float)$r['paid_amount'];}
layout_start('Final Dues Tracker','final_dues.php','End-of-service dues must be paid within 14 days of contract end (FDL 33/2021)');
?>
<section class="grid grid-4 mb">
<div class="kpi"><div class="kpi-label">Exit Cases</div><div class="kpi-value"><?=count($rows)?></div></div>
<div class="kpi"><div class="kpi-label">Overdue</div><div class="kpi-value"><?=$overdue?></div></div>
<div class="kpi"><div class="kpi-label">Pending Amount</div><div class="kpi-value" style="font-size:20px"><?=money($pendingAmt)?></div></div>
<div class="kpi"><div class="kpi-label">Paid</div><div class="kpi-value"><?=count(array_filter($rows,fn($r)=>finalDuesStatus($r)==='paid'))?></div></div></section>
<section class="card"><div class="section-title"><h2>Add Exit / Final Dues</h2><a class="btn btn-outline btn-sm" href="eos.php">EOS Calculator</a></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="add"><div class="form-grid">
<div class="field"><label>Employee</label><select name="employee_id" required><?=empOptions()?></select></div>
<div class="field"><label>Exit Date</label><input type="date" name="exit_date" value="<?=date('Y-m-d')?>" required></div>
<div class="field"><label>Reason</label><select name="reason"><?php foreach(['Resignation','Termination','Contract End','Retirement','Other'] as $t):?><option><?=$t?></option><?php endforeach;?></select></div>
<div class="field"><label>Gratuity (AED)</label><input type="number" step="0.01" min="0" name="gratuity" value="0"></div>
<div class="field"><label>Leave Encashment (AED)</label><input type="number" step="0.01" min="0" name="leave_encashment" value="0"></div>
<div class="field"><label>Notice Pay (AED)</label><input type="number" step="0.01" min="0" name="notice_pay" value="0"></div>
<div class="field"><label>Unpaid Salary (AED)</label><input type="number" step="0.01" min="0" name="unpaid_salary" value="0"></div>
<div class="field"><label>Deductions (AED)</label><input type="number" step="0.01" min="0" name="deductions" value="0"></div>
<div class="field span2"><label>Notes</label><input name="notes"></div>
</div><button class="btn btn-primary" type="submit">Save Final Dues</button></form></section>
<section class="card"><div class="section-title"><h2>Settlement Cases</h2></div>
<div class="table-wrap"><table><thead><tr><th>Employee</th><th>Exit</th><th>Due Date (14 days)</th><th>Total Due</th><th>Paid</th><th>Status</th><th>Record Payment</th></tr></thead><tbody>
<?php if(!$rows):?><tr><td colspan="7"><?=emptyState('No exit cases yet')?></td></tr><?php endif;?>
<?php foreach($rows as $r): $st=finalDuesStatus($r);?><tr>
<td><strong><?=nt($r['name']??null)?></strong><br><small class="muted"><?=e($r['department']??null)?> · <?=e($r['reason']?:'')?></small></td>
<td><?=dFmt($r['exit_date'])?></td><td><?=dFmt($r['due_date'])?></td>
<td><?=money($r['total_due'])?><br><small class="muted">Gratuity <?=money($r['gratuity'])?> · Leave <?=money($r['leave_encashment'])?></small></td>
<td><?=money($r['paid_amount'])?><?php if($r['paid_date']):?><br><small class="muted"><?=dFmt($r['paid_date'])?> <?=e($r['payment_ref']?:'')?></small><?php endif;?></td>
<td><?=badge(ucwords(str_replace('_',' ',$st)),$st==='paid'?'green':($st==='overdue'?'red':($st==='due_soon'?'amber':'indigo')))?></td>
<td><?php if($st!=='paid'):?><form method="post" class="flex"><?=csrfField()?><input type="hidden" name="action" value="pay"><input type="hidden" name="id" value="<?=(int)$r['id']?>">
<input type="date" name="paid_date" value="<?=date('Y-m-d')?>" style="width:auto"><input type="number" step="0.01" min="0" name="paid_amount" value="<?=e($r['total_due'])?>" style="width:110px">
<input name="payment_ref" placeholder="WPS / bank ref" style="width:120px"><button class="btn btn-primary btn-sm" type="submit">Mark Paid</button></form>
<form method="post" class="mt"><?=csrfField()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$r['id']?>">
<button class="btn btn-outline btn-sm" style="color:var(--red)" data-confirm="Delete this record?" type="submit">Delete</button></form><?php endif;?></td></tr><?php endforeach;?>
</tbody></table></div></section>
<?php layout_end(); ?>
