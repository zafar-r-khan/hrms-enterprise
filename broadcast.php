<?php
require_once __DIR__.'/inc/portal.php'; requireLogin(); ensurePortalTables();
require_once __DIR__.'/inc/payslip_auto.php'; // sendHrmsEmail/sendEmailQueue + queue
$depts=q("SELECT name FROM departments ORDER BY name");
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck(); $act=post('action');
 if($act==='mark_read'){
  x("INSERT INTO v2_broadcast_reads (broadcast_id,user_id,read_at) VALUES (?,?,?)
     ON DUPLICATE KEY UPDATE read_at=VALUES(read_at)",[(int)post('id'),uid(),gmdate('Y-m-d H:i:s')]);
  flash('success','Broadcast marked as read.');
  redirect('broadcast.php');
 }
 if($act==='send'&&isAdmin()){
  $type=post('audience_type','all'); $dept=(string)post('department'); $emp=(int)post('employee_id');
  $channels=(array)($_POST['channels']??['dashboard']);
  $channels=array_values(array_intersect($channels,['dashboard','message','email']))?:['dashboard'];
  $recipients=broadcastRecipients($type,$dept,$emp);
  if(!$recipients){ flash('error','No employees found in this audience.'); redirect('broadcast.php'); }
  $bid=insertRaw('v2_broadcasts',['company_id'=>$_SESSION['company_id']??1,'title'=>post('title'),
    'message'=>post('message'),'audience_type'=>$type,'department'=>$type==='department'?$dept:null,
    'employee_id'=>$type==='employee'?$emp:null,'priority'=>post('priority','normal'),
    'channels'=>implode(',',$channels),'sent_by'=>uid(),'expires_at'=>post('expires_at')?:null,
    'created_at'=>gmdate('Y-m-d H:i:s')]);
  $msgCount=0;$mailCount=0;
  foreach($recipients as $r){
    if(in_array('message',$channels,true)&&(int)$r['id']!==uid()){
      try{ insertRaw('internal_messages',['sender_id'=>uid(),'recipient_id'=>(int)$r['id'],'receiver_id'=>(int)$r['id'],
        'subject'=>'📢 '.post('title'),'message'=>post('message'),'body'=>post('message'),'is_read'=>0,
        'created_at'=>gmdate('Y-m-d H:i:s')]); $msgCount++; }catch(Throwable $e){}
    }
    if(in_array('email',$channels,true)&&!empty($r['email'])&&filter_var($r['email'],FILTER_VALIDATE_EMAIL)){
      try{ insertRaw('v2_email_queue',['employee_id'=>(int)$r['id'],'kind'=>'broadcast','to_email'=>$r['email'],
        'subject'=>'📢 '.post('title').' — '.brand()['app_name'],
        'body'=>"Hello ".($r['name']??'').",\n\n".post('message')."\n\n".brand()['company_name']." HR",
        'status'=>'queued','created_at'=>gmdate('Y-m-d H:i:s')]); $mailCount++; }catch(Throwable $e){}
    }
  }
  $sentTxt='';
  if($mailCount&&post('send_now')==='1'){ [$sent,$failed]=sendEmailQueue(300); $sentTxt=" Email sent $sent, failed $failed."; }
  logActivity('broadcast','Broadcast "'.post('title').'" to '.$type.' ('.count($recipients).' people) via '.implode(',',$channels));
  flash('success','Broadcast sent to '.count($recipients).' employee(s) via '.implode(', ',$channels)
    .". Messages: $msgCount, emails queued: $mailCount.".$sentTxt);
 }
 if($act==='delete'&&isAdmin()){
  x("DELETE FROM v2_broadcast_reads WHERE broadcast_id=?",[(int)post('id')]);
  x("DELETE FROM v2_broadcasts WHERE id=?",[(int)post('id')]);
  flash('success','Broadcast deleted.');
 }
 if($act==='send_queue'&&isAdmin()){ [$sent,$failed]=sendEmailQueue(300); flash($failed?'warning':'success',"Email queue: sent $sent, failed $failed."); }
 redirect('broadcast.php');}
$mine=myBroadcasts(30);
$all=isAdmin()?q("SELECT b.*,u.name sender,(SELECT COUNT(*) FROM v2_broadcast_reads r WHERE r.broadcast_id=b.id) AS read_count
  FROM v2_broadcasts b LEFT JOIN users u ON u.id=b.sent_by ORDER BY b.id DESC LIMIT 30"):[];
$queued=(int)qv("SELECT COUNT(*) FROM v2_email_queue WHERE status='queued'");
layout_start('Broadcast','broadcast.php','HR message: to everyone, department-wise, or one employee — dashboard, message and email');
?>
<?php if(isAdmin()):?><section class="card"><div class="section-title"><h2>📢 Send Broadcast</h2></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="send"><div class="form-grid">
<div class="field"><label>Title</label><input name="title" required placeholder="Office timing change"></div>
<div class="field"><label>Priority</label><select name="priority"><option>normal</option><option>high</option><option>urgent</option></select></div>
<div class="field"><label>Send to</label><select name="audience_type" id="audType">
<option value="all">All employees</option><option value="department">Department-wise</option><option value="employee">Specific employee</option></select></div>
<div class="field"><label>Department</label><select name="department"><option value="">Select department</option>
<?php foreach($depts as $d):?><option class="no-translate" translate="no"><?=e($d['name']??null)?></option><?php endforeach;?></select></div>
<div class="field"><label>Employee</label><select name="employee_id"><?=empOptions()?></select></div>
<div class="field"><label>Show on dashboard until (expiry)</label><input type="date" name="expires_at"></div>
<div class="field span2"><label>Channels</label><div class="flex" style="flex-wrap:wrap;gap:14px">
<label><input type="checkbox" name="channels[]" value="dashboard" checked style="width:auto"> Dashboard banner</label>
<label><input type="checkbox" name="channels[]" value="message" checked style="width:auto"> Internal message / chat</label>
<label><input type="checkbox" name="channels[]" value="email" style="width:auto"> Email</label>
<label><input type="checkbox" name="send_now" value="1" style="width:auto"> Send email now (otherwise queue)</label></div></div>
<div class="field span2"><label>Message</label><textarea name="message" required rows="4"></textarea></div></div>
<button class="btn btn-primary" type="submit">Send Broadcast</button></form>
<?php if($queued):?><form method="post" class="mt"><?=csrfField()?><input type="hidden" name="action" value="send_queue">
<button class="btn btn-outline btn-sm" type="submit">Send Queued Emails (<?=$queued?>)</button></form><?php endif;?>
</section><?php endif;?>

<section class="card"><div class="section-title"><h2>Broadcasts For Me</h2></div>
<?php if(!$mine)echo emptyState('No broadcasts yet');foreach($mine as $b):?>
<article class="list-row" style="align-items:flex-start"><span class="grow">
<strong><?=e($b['title'])?></strong> <?=badge(ucfirst((string)$b['priority']),$b['priority']==='urgent'?'red':($b['priority']==='high'?'amber':'indigo'))?>
<?=empty($b['is_read'])?badge('New','green'):''?>
<br><small class="muted"><?=e(($b['sender']??null)?:'HR')?> · <?=e(dtFmt($b['created_at']))?> ·
<?=e($b['audience_type']==='department'?($b['department'].' department'):($b['audience_type']==='employee'?'For you':'All staff'))?></small>
<p><?=nl2br(e($b['message']))?></p></span>
<?php if(empty($b['is_read'])):?><form method="post"><?=csrfField()?><input type="hidden" name="action" value="mark_read">
<input type="hidden" name="id" value="<?=(int)$b['id']?>"><button class="btn btn-outline btn-sm" type="submit">Mark read</button></form><?php endif;?>
</article><?php endforeach;?></section>

<?php if(isAdmin()):?><section class="card"><div class="section-title"><h2>Sent Broadcasts (HR)</h2></div>
<div class="table-wrap"><table><thead><tr><th>Title</th><th>Audience</th><th>Channels</th><th>Read by</th><th>Sent</th><th class="right">Action</th></tr></thead><tbody>
<?php if(!$all):?><tr><td colspan="6"><?=emptyState('No broadcasts sent yet')?></td></tr><?php endif;?>
<?php foreach($all as $b):?><tr><td><strong><?=e($b['title'])?></strong></td>
<td><?=e($b['audience_type']==='department'?$b['department']:($b['audience_type']==='employee'?'Employee #'.$b['employee_id']:'All'))?></td>
<td><?=e($b['channels'])?></td><td><?=e($b['read_count']??0)?></td><td><?=e(dtFmt($b['created_at']))?></td>
<td class="right"><form method="post" style="display:inline"><?=csrfField()?><input type="hidden" name="action" value="delete">
<input type="hidden" name="id" value="<?=(int)$b['id']?>"><button class="btn btn-outline btn-sm" style="color:var(--red)" data-confirm="Delete broadcast?" type="submit">Delete</button></form></td></tr>
<?php endforeach;?></tbody></table></div></section><?php endif;?>
<?php layout_end(); ?>
