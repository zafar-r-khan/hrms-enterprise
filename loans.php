<?php
require_once __DIR__.'/inc/crud.php'; requireStaff(); ensureV2Tables();
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 if(post('action')==='add'){insertRow('v2_loans',['company_id'=>$_SESSION['company_id']??1,'user_id'=>post('user_id'),'amount'=>post('amount'),'monthly_deduction'=>post('monthly_deduction'),'start_date'=>post('start_date'),'reason'=>post('reason'),'status'=>'pending']);flash('success','Loan request created.');}
 if(post('action')==='status'){updateRow('v2_loans',(int)post('id'),['status'=>post('status'),'approved_by'=>uid()]);flash('success','Loan status updated. Approved loans deduct from payroll.');}
 if(post('action')==='delete'){
  if(!isAdmin()) flash('error','Only HR/admin can delete loans.');
  else{ $lid=(int)post('id'); $loan=q1("SELECT * FROM v2_loans WHERE id=?",[$lid]);
   if(!$loan) flash('error','Loan not found.');
   else{ x("DELETE FROM v2_loans WHERE id=?",[$lid]); logActivity('loan_delete','Loan #'.$lid.' deleted ('.money($loan['amount']??0).')'); flash('success','Loan deleted.'); } }
 }
 redirect('loans.php');}
$rows=q("SELECT l.*,u.name,u.department FROM v2_loans l JOIN users u ON u.id=l.user_id ORDER BY l.created_at DESC LIMIT 100");
layout_start('Loans & Advances','loans.php','Employee loans with monthly payroll deduction');
?>
<section class="card"><div class="section-title"><h2>New Loan / Advance</h2></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="add"><div class="form-grid">
<div class="field"><label>Employee</label><select name="user_id" required><?=empOptions()?></select></div>
<div class="field"><label>Loan amount (AED)</label><input type="number" step="0.01" min="0" name="amount" required></div>
<div class="field"><label>Monthly deduction (AED)</label><input type="number" step="0.01" min="0" name="monthly_deduction" required></div>
<div class="field"><label>Start date</label><input type="date" name="start_date" value="<?=date('Y-m-d')?>"></div>
<div class="field span2"><label>Reason</label><input name="reason"></div></div>
<button class="btn btn-primary" type="submit">Create Loan Request</button></form></section>
<section class="card"><div class="table-wrap"><table><thead><tr><th>Employee</th><th>Amount</th><th>Monthly Deduction</th><th>Start</th><th>Reason</th><th>Status</th><th class="right">Action</th></tr></thead><tbody>
<?php if(!$rows):?><tr><td colspan="7"><?=emptyState('No loans yet')?></td></tr><?php endif;?>
<?php foreach($rows as $r):?><tr><td><strong><?=nt($r['name']??null)?></strong><br><small class="muted"><?=e($r['department']??null)?></small></td><td><?=e(money($r['amount']??null))?></td><td><?=e(money($r['monthly_deduction']??null))?></td><td><?=dFmt($r['start_date']??null)?></td><td><?=e($r['reason']?:'—')?></td><td><?=statusBadge($r['status']??null)?></td>
<td class="right"><form method="post" class="flex" style="justify-content:flex-end"><?=csrfField()?><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?=(int)$r['id']?>">
<select name="status" style="width:auto"><?=statusSelect(['pending','approved','rejected','completed'],$r['status'])?></select><button class="btn btn-outline btn-sm" type="submit">Save</button></form>
<?php if(isAdmin()):?><form method="post" style="display:inline"><?=csrfField()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><button class="btn btn-outline btn-sm" style="color:var(--red)" type="submit" data-confirm="Delete this loan (<?=e(money($r['amount']??0))?> for <?=nt($r['name']??'')?>)? This cannot be undone.">Delete</button></form><?php endif;?></td></tr><?php endforeach;?>
</tbody></table></div></section>
<?php layout_end(); ?>
