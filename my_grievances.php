<?php
require_once __DIR__.'/inc/crud.php'; requireLogin(); ensureV2Tables();
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 insertRow('v2_grievances',['company_id'=>$_SESSION['company_id']??1,'user_id'=>uid(),'category'=>post('category'),'subject'=>post('subject'),'description'=>post('description'),'priority'=>post('priority'),'status'=>'open']);
 flash('success','Your request has been submitted to HR.'); redirect('my_grievances.php');}
$rows=q("SELECT * FROM v2_grievances WHERE user_id=? ORDER BY created_at DESC",[uid()]);
layout_start('My Requests','my_grievances.php','Raise a grievance or HR request and track resolution');
?>
<section class="card"><div class="section-title"><h2>New Request</h2></div>
<form method="post"><?=csrfField()?><div class="form-grid">
<div class="field"><label>Category</label><select name="category"><?php foreach(['General','Salary Certificate','NOC','Leave','Payroll','Document','Grievance','IT Support','Other'] as $c):?><option><?=$c?></option><?php endforeach;?></select></div>
<div class="field"><label>Priority</label><select name="priority"><?=statusSelect(['low','medium','high','urgent'],'medium')?></select></div>
<div class="field span2"><label>Subject</label><input name="subject" required></div>
<div class="field span2"><label>Details</label><textarea name="description" required></textarea></div></div>
<button class="btn btn-primary" type="submit">Submit to HR</button></form></section>
<section class="grid grid-2">
<?php if(!$rows)echo '<div class="card">'.emptyState('No requests yet').'</div>';?>
<?php foreach($rows as $r):?><article class="card card-hover"><div class="flex between"><h2><?=e($r['subject']??null)?></h2><?=statusBadge($r['status']??null)?></div>
<p class="muted small"><?=e($r['category']??null)?> · <?=dFmt($r['created_at']??null)?></p><p><?=nl2br(e($r['description']?:''))?></p>
<?php if($r['resolution']):?><p class="small"><strong>HR reply:</strong> <?=e($r['resolution']??null)?></p><?php endif;?></article><?php endforeach;?>
</section>
<?php layout_end(); ?>
