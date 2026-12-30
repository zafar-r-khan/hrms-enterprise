<?php
require_once __DIR__.'/inc/crud.php'; require_once __DIR__.'/inc/mohre.php'; requireLogin(); ensureMohreTables();
$staff=isStaff();
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck(); $act=post('action');
 if($act==='acknowledge'){ // employee acknowledges own warning
  x("UPDATE v2_disciplinary SET status='acknowledged',acknowledged_at=NOW(),ack_note=? WHERE id=? AND employee_id=?",[post('ack_note'),(int)post('id'),uid()]);
  flash('success','Warning acknowledged.'); logActivity('disciplinary_ack','Warning #'.post('id').' acknowledged');
 } elseif($act==='appeal'){
  x("UPDATE v2_disciplinary SET status='appealed',appeal_note=? WHERE id=? AND employee_id=?",[post('appeal_note'),(int)post('id'),uid()]);
  flash('success','Appeal submitted to HR.'); logActivity('disciplinary_appeal','Warning #'.post('id').' appealed');
 } elseif($staff && $act==='add'){
  $fine=max(0,(float)post('fine_amount'));
  // Art.39: disciplinary fine max 5 days' wage per month — warn HR.
  $basic=(float)qv("SELECT COALESCE(salary,0) FROM users WHERE id=?",[(int)post('employee_id')]);
  if($fine>0 && $basic>0 && $fine>($basic/30*5)) flash('error','Fine exceeds 5 days wage cap (AED '.number_format($basic/30*5,2).'). Record saved — please correct the fine.');
  insertDynamic('v2_disciplinary',['company_id'=>$_SESSION['company_id']??1,'employee_id'=>(int)post('employee_id'),
   'warning_type'=>post('warning_type','written'),'incident_date'=>post('incident_date')?:date('Y-m-d'),
   'reason'=>post('reason'),'description'=>post('description'),'investigation'=>post('investigation'),
   'action_taken'=>post('action_taken'),'fine_amount'=>$fine,'status'=>'active','issued_by'=>uid(),
   'expiry_date'=>post('expiry_date')?:date('Y-m-d',strtotime('+6 months'))]);
  flash('success','Disciplinary warning issued. Employee can acknowledge or appeal.'); logActivity('disciplinary_add','Warning issued to employee #'.post('employee_id'));
 } elseif($staff && $act==='status'){
  updateDynamic('v2_disciplinary',(int)post('id'),['status'=>post('status')]);
  flash('success','Warning updated.'); logActivity('disciplinary_update','Warning #'.post('id').' '.post('status'));
 } elseif($staff && $act==='delete'){
  x("DELETE FROM v2_disciplinary WHERE id=?",[(int)post('id')]); flash('success','Warning deleted.');
  logActivity('disciplinary_delete','Warning #'.post('id').' deleted');
 }
 redirect('disciplinary.php');}
$status=get('status','all'); $where='1=1'; $p=[];
if(!$staff){$where='d.employee_id=?';$p[]=uid();}
if($status!=='all'){$where.=' AND d.status=?';$p[]=$status;}
$rows=q("SELECT d.*,u.name,u.department FROM v2_disciplinary d JOIN users u ON u.id=d.employee_id WHERE $where ORDER BY d.created_at DESC LIMIT 100",$p);
layout_start($staff?'Disciplinary Register':'My Warnings','disciplinary.php','Warning letters, investigation record and employee acknowledgement (FDL 33/2021 Art. 39/44)');
?>
<nav class="tabs"><?php foreach(['all','active','acknowledged','appealed','closed','expired'] as $s):?><a class="tab <?=$status===$s?'active':''?>" href="?status=<?=$s?>"><?=ucwords($s)?></a><?php endforeach;?></nav>
<?php if($staff):?><section class="card"><div class="section-title"><h2>Issue Warning</h2></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="add"><div class="form-grid">
<div class="field"><label>Employee</label><select name="employee_id" required><?=empOptions()?></select></div>
<div class="field"><label>Warning Type</label><select name="warning_type"><?php foreach(['verbal','written','final','suspension','fine'] as $t):?><option value="<?=$t?>"><?=ucwords($t)?></option><?php endforeach;?></select></div>
<div class="field"><label>Incident Date</label><input type="date" name="incident_date" value="<?=date('Y-m-d')?>"></div>
<div class="field"><label>Fine Amount (AED, max 5 days wage)</label><input type="number" step="0.01" min="0" name="fine_amount" value="0"></div>
<div class="field span2"><label>Reason</label><input name="reason" required placeholder="e.g. Repeated late attendance"></div>
<div class="field span2"><label>Description</label><textarea name="description"></textarea></div>
<div class="field span2"><label>Investigation Record</label><textarea name="investigation" placeholder="Employee heard on... witnesses... evidence..."></textarea></div>
<div class="field"><label>Action Taken</label><input name="action_taken" placeholder="Written warning issued"></div>
<div class="field"><label>Expiry Date</label><input type="date" name="expiry_date" value="<?=date('Y-m-d',strtotime('+6 months'))?>"></div>
</div><button class="btn btn-primary" type="submit">Issue Warning</button></form></section><?php endif;?>
<section class="grid grid-2">
<?php if(!$rows)echo '<div class="card">'.emptyState('No warnings here').'</div>';?>
<?php foreach($rows as $r):?><article class="card card-hover"><div class="flex between"><h2><?=e(ucwords($r['warning_type']))?> Warning</h2><?=statusBadge($r['status'])?></div>
<p class="muted small"><?=nt($r['name']??null)?> · <?=e($r['department']??null)?> · <?=dFmt($r['incident_date'])?> · Expires <?=dFmt($r['expiry_date'])?><?php if((float)$r['fine_amount']>0):?> · Fine <?=money($r['fine_amount'])?><?php endif;?></p>
<p><strong><?=e($r['reason'])?></strong></p><p><?=nl2br(e($r['description']?:''))?></p>
<?php if($r['investigation']):?><p class="small"><strong>Investigation:</strong> <?=nl2br(e($r['investigation']))?></p><?php endif;?>
<?php if($r['acknowledged_at']):?><p class="small muted">Acknowledged <?=dtFmt($r['acknowledged_at'])?> <?=e($r['ack_note']?:'')?></p><?php endif;?>
<?php if($r['appeal_note']):?><p class="small"><strong>Appeal:</strong> <?=e($r['appeal_note'])?></p><?php endif;?>
<?php if(!$staff && $r['status']==='active'):?>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="acknowledge"><input type="hidden" name="id" value="<?=(int)$r['id']?>">
<div class="field"><label>Acknowledgement Note</label><input name="ack_note" placeholder="I have read and understood"></div>
<button class="btn btn-primary btn-sm" type="submit">Acknowledge</button></form>
<form method="post" class="mt"><?=csrfField()?><input type="hidden" name="action" value="appeal"><input type="hidden" name="id" value="<?=(int)$r['id']?>">
<div class="field"><label>Appeal to HR</label><textarea name="appeal_note" required></textarea></div>
<button class="btn btn-outline btn-sm" type="submit">Submit Appeal</button></form>
<?php endif;?>
<?php if($staff):?><form method="post" class="flex"><?=csrfField()?><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?=(int)$r['id']?>">
<select name="status" style="width:auto"><?=statusSelect(['active','acknowledged','appealed','closed','expired'],$r['status'])?></select>
<button class="btn btn-primary btn-sm" type="submit">Update</button></form>
<form method="post" class="mt"><?=csrfField()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$r['id']?>">
<button class="btn btn-outline btn-sm" style="color:var(--red)" data-confirm="Delete this warning?" type="submit">Delete</button></form><?php endif;?>
</article><?php endforeach;?></section>
<?php layout_end(); ?>
