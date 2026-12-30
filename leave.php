<?php
require_once __DIR__.'/inc/crud.php'; require_once __DIR__.'/inc/uae.php'; requireStaff();
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 $id=(int)post('id'); $act=post('action');
 if(in_array($act,['approve','reject'],true)){
  $lr=q1("SELECT * FROM leave_requests WHERE id=?",[$id]);
  if($lr && $lr['status']==='pending'){
   $st=$act==='approve'?'approved':'rejected';
   updateRow('leave_requests',$id,['status'=>$st,'approved_by'=>uid(),'approved_at'=>gmdate('Y-m-d H:i:s'),'rejection_reason'=>post('rejection_reason')?:null]);
   if($st==='approved'){
    $usedCol=pickWritableCol('leave_balances',['used_days','used','used_leave','taken_days']);
    $remCol=pickWritableCol('leave_balances',['remaining_days','remaining','balance','remaining_leave']);
    $yearSql=hasCol('leave_balances','year')?' AND year=?':'';
    $lrDays=leaveRequestDays($lr); $bp=[$lrDays,$lrDays,(int)$lr['employee_id'],(int)$lr['leave_type_id']];
    if($yearSql)$bp[]=date('Y',strtotime((string)$lr['start_date']));
    try{x("UPDATE leave_balances SET `$usedCol`=`$usedCol`+?,`$remCol`=GREATEST(`$remCol`-?,0) WHERE employee_id=? AND leave_type_id=?$yearSql",$bp);}catch(Throwable $e){}
   }
   logActivity('leave_'.$st,'Leave request #'.$id.' '.$st); flash('success','Leave request '.$st.'.');
  } else flash('error','Request already processed.');
 }
 if($act==='add_type' && isAdmin()){
  $name=trim((string)post('name')); $days=(int)post('days_per_year');
  if($name==='') flash('error','Leave type name is required.');
  elseif(q1("SELECT id FROM leave_types WHERE LOWER(type_name)=LOWER(?)",[$name])) flash('error','A leave type named "'.$name.'" already exists.');
  else{ $paid=post('is_paid')?1:0; $newId=insertRow('leave_types',['company_id'=>$_SESSION['company_id']??1,'type_name'=>$name,'name'=>$name,'description'=>post('description'),'requires_approval'=>1,'color'=>post('color','#4f46e5')]+leaveTypeData((float)$days,$paid)); if($newId) fixLeavePaid((int)$newId,$paid); logActivity('leave_type_add','Leave type added: '.$name); flash('success','Leave type added ('.($paid?'Paid':'Unpaid').').'); }
 }
 if($act==='edit_type' && isAdmin()){
  $typeId=(int)post('type_id'); $name=trim((string)post('name')); $days=(int)post('days_per_year');
  $existing=q1("SELECT * FROM leave_types WHERE id=?",[$typeId]);
  if(!$existing) flash('error','Leave type not found.');
  elseif($name==='') flash('error','Leave type name is required.');
  elseif($days<0) flash('error','Days per year cannot be negative.');
  elseif(q1("SELECT id FROM leave_types WHERE LOWER(type_name)=LOWER(?) AND id<>?",[$name,$typeId])) flash('error','Another leave type named "'.$name.'" already exists.');
  else{
   $paid=post('is_paid')?1:0;
   updateRow('leave_types',$typeId,['type_name'=>$name,'name'=>$name,'description'=>post('description'),'color'=>post('color','#4f46e5')]+leaveTypeData((float)$days,$paid));
   fixLeavePaid($typeId,$paid); // re-read + alternative representations if enum/varchar column rejected the value
   logActivity('leave_type_edit','Leave type #'.$typeId.' updated: '.$name.' ('.$days.' days/year)');
   flash('success','Leave type "'.$name.'" updated ('.($paid?'Paid':'Unpaid').', '.$days.' days/year).');
  }
 }
 if($act==='delete_type' && isAdmin()){
  $typeId=(int)post('type_id');
  $existing=q1("SELECT * FROM leave_types WHERE id=?",[$typeId]);
  if(!$existing) flash('error','Leave type not found.');
  else{
   $reqCount=(int)qv("SELECT COUNT(*) FROM leave_requests WHERE leave_type_id=?",[$typeId]);
   if($reqCount>0){
    flash('error','Cannot delete "'.($existing['type_name']??'leave type').'": '.$reqCount.' leave request(s) use this type. Edit it instead, or delete/reassign those requests first.');
   } else {
    try{ x("DELETE FROM leave_balances WHERE leave_type_id=?",[$typeId]); }catch(Throwable $e){}
    x("DELETE FROM leave_types WHERE id=?",[$typeId]);
    logActivity('leave_type_delete','Leave type deleted: '.($existing['type_name']??$typeId));
    flash('success','Leave type "'.($existing['type_name']??'').'" deleted.');
   }
  }
 }
 if($act==='seed_uae_types' && isAdmin()){
  [$created,$updated]=ensureUaeLeaveTypes();
  logActivity('leave_types_seed_uae','UAE statutory leave types seeded ('.$created.' created, '.$updated.' updated)');
  flash('success','UAE leave types ready: '.$created.' created, '.$updated.' updated (Annual 30, Sick 90, Maternity 60, Parental 5, Bereavement 5, Emergency 5).');
 }
 if($act==='allocate_balances' && isAdmin()){
  $empIds=q("SELECT id FROM users WHERE role='employee' AND status='active'");
  $rows=0; foreach($empIds as $e2) $rows+=allocateLeaveBalances((int)$e2['id'],(int)date('Y'));
  logActivity('leave_balances_allocate','UAE leave balances allocated for '.count($empIds).' employees ('.$rows.' rows)');
  flash('success','Leave balances allocated for '.count($empIds).' employees for '.date('Y').' by service length (annual: 30 days after 1 year or when no join date is on file, 2/month at 6–12 months, none under 6 months).');
 }
 redirect('leave.php');}
$status=get('status','all'); $where='1=1'; $p=[];
if($status!=='all'){$where='l.status=?';$p[]=$status;}
$rows=q("SELECT l.*,u.name,u.department,t.type_name AS type_name FROM leave_requests l JOIN users u ON u.id=l.employee_id LEFT JOIN leave_types t ON t.id=l.leave_type_id WHERE $where ORDER BY l.created_at DESC LIMIT 100",$p);
$types=q("SELECT t.*,(SELECT COUNT(*) FROM leave_requests r WHERE r.leave_type_id=t.id) AS request_count FROM leave_types t ORDER BY t.type_name");
$editType=null;
if(isAdmin() && (int)get('edit_type')) $editType=q1("SELECT * FROM leave_types WHERE id=?",[(int)get('edit_type')]);
$bTotE=greatestColExpr('leave_balances',['total_days','total','allocated_days','entitlement_days','default_quota','quota'],'b.');
$bUsedE=greatestColExpr('leave_balances',['used_days','used','used_leave','taken_days'],'b.');
$bRemE=greatestColExpr('leave_balances',['remaining_days','remaining','remaining_leave'],'b.');
$yearCond=hasCol('leave_balances','year')?' AND b.year=?':'';
$balances=q("SELECT t.type_name AS name,COALESCE(SUM($bTotE),0) total,COALESCE(SUM($bUsedE),0) used,COALESCE(SUM($bRemE),0) rem FROM leave_types t LEFT JOIN leave_balances b ON b.leave_type_id=t.id$yearCond GROUP BY t.id,t.type_name ORDER BY t.type_name",$yearCond?[date('Y')]:[]);
layout_start('Leave Management','leave.php','Approve requests and manage UAE leave types (MoHRE / FDL 33/2021)');
?>
<nav class="tabs"><?php foreach(['all','pending','approved','rejected'] as $s):?><a class="tab <?=$status===$s?'active':''?>" href="?status=<?=$s?>"><?=ucfirst($s)?></a><?php endforeach;?></nav>
<section class="card"><div class="section-title"><h2>Leave Requests</h2></div><div class="table-wrap"><table>
<thead><tr><th>Employee</th><th>Type</th><th>Dates</th><th>Days</th><th>Reason</th><th>Status</th><th class="right">Action</th></tr></thead><tbody>
<?php if(!$rows):?><tr><td colspan="7"><?=emptyState('No leave requests')?></td></tr><?php endif;?>
<?php foreach($rows as $r):?><tr><td><strong><?=nt($r['name']??null)?></strong><br><small class="muted"><?=e($r['department']??'')?></small></td><td><?=e($r['type_name']??'')?></td>
<td><?=dFmt($r['start_date']??null)?> – <?=dFmt($r['end_date']??null)?></td><td><?=e(leaveRequestDaysFmt($r))?></td><td><?=e(($r['reason']??null)?:'—')?></td><td><?=statusBadge($r['status']??null)?></td>
<td class="right"><?php if($r['status']==='pending'):?>
<form method="post" style="display:inline"><?=csrfField()?><input type="hidden" name="id" value="<?=(int)$r['id']?>"><button class="btn btn-success btn-sm" name="action" value="approve" data-confirm="Approve this leave request?" type="submit">Approve</button>
<button class="btn btn-outline btn-sm" style="color:var(--red)" name="action" value="reject" data-confirm="Reject this leave request?" type="submit">Reject</button></form>
<?php else:?>—<?php endif;?></td></tr><?php endforeach;?>
</tbody></table></div></section>
<section class="card"><div class="section-title"><h2>Leave Types</h2>
<?php if(isAdmin()):?><div class="flex">
<form method="post" style="display:inline"><?=csrfField()?><input type="hidden" name="action" value="seed_uae_types"><button class="btn btn-outline btn-sm" type="submit" data-confirm="Create/update UAE statutory leave types (Annual 30, Sick 90, Maternity 60, Parental 5, Bereavement 5)?">UAE Default Types</button></form>
<form method="post" style="display:inline"><?=csrfField()?><input type="hidden" name="action" value="allocate_balances"><button class="btn btn-outline btn-sm" type="submit" data-confirm="Allocate <?=date('Y')?> leave balances for all active employees by service length? Used days are kept.">Allocate Balances <?=date('Y')?></button></form>
<a class="btn btn-outline btn-sm" href="uae_rules.php">UAE Rules</a></div><?php endif;?></div>
<div class="table-wrap"><table>
<thead><tr><th>Type</th><th>Days / year</th><th>Paid</th><th>Requests</th><th>Description</th><?php if(isAdmin()):?><th class="right">Actions</th><?php endif;?></tr></thead><tbody>
<?php if(!$types):?><tr><td colspan="6"><?=emptyState('No leave types configured','Use UAE Default Types to create Annual, Sick, Maternity, Parental and Bereavement leave.')?></td></tr><?php endif;?>
<?php foreach($types as $t): $tDays=leaveTypeDays($t); ?>
<tr><td><strong><?=e($t['type_name']??null)?></strong></td><td><?=e($tDays)?></td>
<td><?=leaveTypePaid($t)?badge('Paid','green'):badge('Unpaid','grey')?></td>
<td><?=e($t['request_count']??0)?></td><td><small class="muted"><?=e(($t['description']??null)?:'—')?></small></td>
<?php if(isAdmin()):?><td class="right" style="white-space:nowrap">
<a class="btn btn-outline btn-sm" href="leave.php?edit_type=<?=(int)$t['id']?>#leave-type-form">Edit</a>
<form method="post" style="display:inline"><?=csrfField()?><input type="hidden" name="action" value="delete_type"><input type="hidden" name="type_id" value="<?=(int)$t['id']?>">
<button class="btn btn-outline btn-sm" style="color:var(--red)" type="submit" data-confirm="Delete leave type &quot;<?=e($t['type_name']??'')?>&quot;? Its balances will also be removed. This cannot be undone.">Delete</button></form>
</td><?php endif;?></tr><?php endforeach;?>
</tbody></table></div></section>
<section class="grid grid-2"><div class="card"><div class="section-title"><h2>Leave Balances <?=date('Y')?> (all employees)</h2></div>
<?php foreach($balances as $b):?><div class="list-row"><span class="grow"><strong><?=e($b['name']??null)?></strong><br><small class="muted">Used <?=e($b['used']??null)?> of <?=e($b['total']??null)?> days</small></span><?=badge($b['rem'].' remaining','indigo')?></div><?php endforeach;?>
<?php if(!$balances) echo emptyState('No leave types configured');?></div>
<?php if(isAdmin()):?><div class="card" id="leave-type-form"><div class="section-title"><h2><?=$editType?'Edit Leave Type':'Add Leave Type'?></h2></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="<?=$editType?'edit_type':'add_type'?>">
<?php if($editType):?><input type="hidden" name="type_id" value="<?=(int)$editType['id']?>"><?php endif;?>
<div class="form-grid">
<div class="field"><label>Name</label><input name="name" required placeholder="Annual Leave" value="<?=e($editType['type_name']??'')?>"></div>
<div class="field"><label>Days per year</label><input type="number" name="days_per_year" min="0" required value="<?=e($editType?leaveTypeDays($editType):'')?>"></div>
<div class="field"><label>Description</label><input name="description" value="<?=e($editType['description']??'')?>"></div>
<div class="field"><label>Paid leave</label><select name="is_paid"><option data-i18n value="1" <?=!$editType||leaveTypePaid($editType)?'selected':''?>>Paid</option><option data-i18n value="0" <?=$editType&&!leaveTypePaid($editType)?'selected':''?>>Unpaid</option></select></div></div>
<button class="btn btn-primary" type="submit"><?=$editType?'Save Changes':'Add Leave Type'?></button>
<?php if($editType):?><a class="btn btn-outline" href="leave.php">Cancel</a><?php endif;?>
</form>
<p class="muted mt"><small>UAE defaults: Annual 30 · Sick 90 (15 full / 30 half / 45 unpaid) · Maternity 60 (45 full / 15 half) · Parental 5 working days · Bereavement 5 / 3 days. A type with leave requests cannot be deleted.</small></p>
</div><?php endif;?></section>
<?php layout_end(); ?>
