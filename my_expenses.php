<?php
require_once __DIR__.'/inc/compliance.php'; requireLogin(); ensureComplianceTables();
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 try{
  $receipt=saveUpload('bill','receipts',['jpg','jpeg','png','webp','pdf'],10);
  insertDynamic('v2_expenses',['company_id'=>$_SESSION['company_id']??1,'user_id'=>uid(),
    'category'=>post('category'),'amount'=>(float)post('amount'),'expense_date'=>post('expense_date'),
    'description'=>post('description'),'vendor'=>post('vendor')?:null,'bill_number'=>post('bill_number')?:null,
    'receipt_path'=>$receipt,'status'=>'pending']);
  logActivity('bill_claim','Bill claim '.money(post('amount')).' submitted');
  flash('success','Bill claim submitted for approval.');
 }catch(Throwable $e){ flash('error',$e->getMessage()); }
 redirect('my_expenses.php');}
$rows=q("SELECT * FROM v2_expenses WHERE user_id=? ORDER BY created_at DESC",[uid()]);
layout_start('My Bill Claims','my_expenses.php','Submit a claim with bill photo — HR will approve it for payroll/reimbursement');
?>
<section class="card"><div class="section-title"><h2>New Bill Claim</h2></div>
<form method="post" enctype="multipart/form-data"><?=csrfField()?><div class="form-grid">
<div class="field"><label>Category</label><select name="category"><?php foreach(['Travel','Food','Transport','Fuel','Office Supplies','Medical','Communication','Accommodation','Other'] as $c):?><option><?=$c?></option><?php endforeach;?></select></div>
<div class="field"><label>Amount (AED)</label><input type="number" step="0.01" min="0" name="amount" required></div>
<div class="field"><label>Bill date</label><input type="date" name="expense_date" value="<?=date('Y-m-d')?>" required></div>
<div class="field"><label>Vendor / shop name</label><input name="vendor" placeholder="e.g. ADNOC, Carrefour"></div>
<div class="field"><label>Bill / invoice number</label><input name="bill_number" placeholder="Optional"></div>
<div class="field"><label>Description</label><input name="description" required placeholder="What was this expense for"></div>
<div class="field"><label>Bill photo / receipt</label>
<input type="file" name="bill" id="billInput" accept="image/*,.pdf" capture="environment">
<small class="muted">Take a photo of the bill with your mobile camera (JPG/PNG/PDF, max 10MB).</small></div>
<div class="field"><label>Bill preview</label><div id="billPreview" class="muted" style="border:1px dashed var(--border-strong);border-radius:12px;padding:14px;text-align:center">No bill selected</div></div>
</div>
<button class="btn btn-primary" type="submit">Submit Bill Claim</button></form></section>
<section class="card"><div class="section-title"><h2>My Claims</h2></div><div class="table-wrap"><table>
<thead><tr><th>Category</th><th>Date</th><th>Vendor / Bill No.</th><th>Description</th><th>Amount</th><th>Approved</th><th>Bill</th><th>Status</th></tr></thead><tbody>
<?php if(!$rows):?><tr><td colspan="8"><?=emptyState('No bill claims yet')?></td></tr><?php endif;?>
<?php foreach($rows as $r):?><tr><td><strong><?=e($r['category']??null)?></strong></td><td><?=dFmt($r['expense_date']??null)?></td>
<td><?=e(($r['vendor']??null)?:'—')?><?php if(!empty($r['bill_number'])):?><br><small class="muted">#<?=e($r['bill_number'])?></small><?php endif;?></td>
<td><?=e($r['description']??null)?><?php if(!empty($r['approval_note'])):?><br><small class="muted">HR: <?=e($r['approval_note'])?></small><?php endif;?></td>
<td><strong><?=e(money($r['amount']??null))?></strong></td>
<td><?=isset($r['approved_amount'])&&$r['approved_amount']!==null?e(money($r['approved_amount'])):'—'?></td>
<td><?php if(!empty($r['receipt_path'])):?><a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="receipt.php?id=<?=(int)$r['id']?>">View Bill</a><?php else:?>—<?php endif;?></td>
<td><?=statusBadge($r['status']??null)?></td></tr><?php endforeach;?>
</tbody></table></div></section>
<script>
document.getElementById('billInput').addEventListener('change',function(){
  var f=this.files[0],box=document.getElementById('billPreview'); if(!f)return;
  if(f.type.indexOf('image/')===0){var img=document.createElement('img');img.style.maxWidth='100%';img.style.maxHeight='220px';img.style.borderRadius='10px';img.src=URL.createObjectURL(f);box.innerHTML='';box.appendChild(img);}
  else box.textContent=f.name+' ('+Math.round(f.size/1024)+' KB)';
});
</script>
<?php layout_end(); ?>
