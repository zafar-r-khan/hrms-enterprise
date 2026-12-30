<?php
require_once __DIR__.'/inc/compliance.php'; requireStaff(); ensureComplianceTables();
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 if(post('action')==='status'){
  $st=(string)post('status');
  $data=['status'=>$st,'approved_by'=>uid(),'approved_at'=>gmdate('Y-m-d H:i:s'),
         'approval_note'=>post('approval_note')?:null];
  if(post('approved_amount')!=='') $data['approved_amount']=(float)post('approved_amount');
  elseif(in_array($st,['approved','paid'],true)){
    $row=q1("SELECT amount FROM v2_expenses WHERE id=?",[(int)post('id')]);
    if($row) $data['approved_amount']=(float)$row['amount'];
  }
  updateDynamic('v2_expenses',(int)post('id'),$data);
  flash('success','Bill claim '.$st.'.'); logActivity('expense_'.$st,'Expense #'.post('id'));
 }
 redirect('expenses.php'.(get('status')?'?status='.urlencode((string)get('status')):''));}
$status=get('status','all');$where='1=1';$p=[];if($status!=='all'){$where='e.status=?';$p[]=$status;}
$rows=q("SELECT e.*,u.name,u.department FROM v2_expenses e JOIN users u ON u.id=e.user_id WHERE $where ORDER BY e.created_at DESC LIMIT 100",$p);
$totalPending=(float)qv("SELECT COALESCE(SUM(amount),0) FROM v2_expenses WHERE status='pending'");
layout_start('Bill Claims & Expenses','expenses.php','Approve employee bill claims with bill photo · Pending '.money($totalPending));
?>
<nav class="tabs"><?php foreach(['all','pending','approved','rejected','paid'] as $s):?><a class="tab <?=$status===$s?'active':''?>" href="?status=<?=$s?>"><?=ucfirst($s)?></a><?php endforeach;?></nav>
<section class="card"><div class="table-wrap"><table><thead><tr><th>Employee</th><th>Category</th><th>Date</th><th>Vendor / Bill</th><th>Description</th><th>Amount</th><th>Bill Photo</th><th>Status</th><th class="right">Approval</th></tr></thead><tbody>
<?php if(!$rows):?><tr><td colspan="9"><?=emptyState('No bill claims')?></td></tr><?php endif;?>
<?php foreach($rows as $r):?><tr><td><strong><?=nt($r['name']??null)?></strong><br><small class="muted"><?=e($r['department']??null)?></small></td>
<td><?=e($r['category']??null)?></td><td><?=dFmt($r['expense_date']??null)?></td>
<td><?=e(($r['vendor']??null)?:'—')?><?php if(!empty($r['bill_number'])):?><br><small class="muted">#<?=e($r['bill_number'])?></small><?php endif;?></td>
<td><?=e($r['description']?:'—')?><?php if(!empty($r['approval_note'])):?><br><small class="muted">Note: <?=e($r['approval_note'])?></small><?php endif;?></td>
<td><strong><?=e(money($r['amount']??null))?></strong><?php if(isset($r['approved_amount'])&&$r['approved_amount']!==null):?><br><small class="muted">Approved <?=e(money($r['approved_amount']))?></small><?php endif;?></td>
<td><?php if(!empty($r['receipt_path'])):?><a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="receipt.php?id=<?=(int)$r['id']?>">View Bill</a><?php else:?>—<?php endif;?></td>
<td><?=statusBadge($r['status']??null)?></td>
<td class="right"><form method="post" class="flex" style="justify-content:flex-end;gap:6px;flex-wrap:wrap"><?=csrfField()?>
<input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?=(int)$r['id']?>">
<input name="approved_amount" type="number" step="0.01" min="0" placeholder="Approved AED" value="<?=e($r['approved_amount']??'')?>" style="width:120px">
<input name="approval_note" placeholder="Note" value="<?=e($r['approval_note']??'')?>" style="width:120px">
<select name="status" style="width:auto"><?=statusSelect(['pending','approved','rejected','paid'],$r['status'])?></select>
<button class="btn btn-outline btn-sm" type="submit">Save</button></form></td></tr><?php endforeach;?>
</tbody></table></div></section>
<?php layout_end(); ?>
