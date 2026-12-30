<?php
require_once __DIR__.'/inc/crud.php'; requireStaff();
$has=tableExists('training_programs'); $hasEnroll=tableExists('training_enrollments');
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 if(post('action')==='add'&&$has&&isAdmin()){insertRow('training_programs',['company_id'=>$_SESSION['company_id']??1,'title'=>post('title'),'name'=>post('title'),'description'=>post('description'),'trainer'=>post('trainer'),'start_date'=>post('start_date'),'end_date'=>post('end_date'),'location'=>post('location'),'status'=>post('status','upcoming')]);flash('success','Training program added.');}
 if(post('action')==='enroll'&&$hasEnroll){insertRow('training_enrollments',['program_id'=>post('training_id'),'employee_id'=>post('employee_id'),'status'=>'enrolled','enrolled_at'=>gmdate('Y-m-d H:i:s')]);flash('success','Employee enrolled.');}
 if(post('action')==='delete'&&$has&&isAdmin()){x("DELETE FROM training_programs WHERE id=?",[(int)post('id')]);flash('success','Training deleted.');}
 redirect('training.php');}
$rows=$has?q("SELECT * FROM training_programs ORDER BY start_date DESC,id DESC LIMIT 50"):[];
$enroll=$hasEnroll?q("SELECT e.*,u.name emp,t.title prog FROM training_enrollments e LEFT JOIN users u ON u.id=e.employee_id LEFT JOIN training_programs t ON t.id=e.program_id ORDER BY e.id DESC LIMIT 50"):[];
layout_start('Training','training.php','Training programs and enrollments');
?>
<?php if(isAdmin()):?><section class="grid grid-2"><div class="card"><div class="section-title"><h2>Add Training Program</h2></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="add"><div class="form-grid">
<div class="field"><label>Title</label><input name="title" required></div><div class="field"><label>Trainer</label><input name="trainer"></div>
<div class="field"><label>Start date</label><input type="date" name="start_date"></div><div class="field"><label>End date</label><input type="date" name="end_date"></div>
<div class="field"><label>Location</label><input name="location"></div>
<div class="field"><label>Status</label><select name="status"><?=statusSelect(['upcoming','ongoing','completed','cancelled'])?></select></div>
<div class="field span2"><label>Description</label><textarea name="description"></textarea></div></div>
<button class="btn btn-primary" type="submit">Add Training</button></form></div>
<div class="card"><div class="section-title"><h2>Enroll Employee</h2></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="enroll"><div class="form-grid">
<div class="field"><label>Program</label><select name="training_id" required><option value="">Select program</option><?php foreach($rows as $r):?><option value="<?=(int)$r['id']?>"><?=e($r['title']??$r['name']??'Training')?></option><?php endforeach;?></select></div>
<div class="field"><label>Employee</label><select name="employee_id" required><?=empOptions()?></select></div></div>
<button class="btn btn-primary" type="submit">Enroll</button></form></div></section><?php endif;?>
<section class="grid grid-2">
<?php if(!$rows)echo '<div class="card">'.emptyState('No training programs yet').'</div>';?>
<?php foreach($rows as $r):?><article class="card card-hover"><div class="flex between"><h2><?=e($r['title']??$r['name']??'Training')?></h2><?=statusBadge($r['status']??'upcoming')?></div>
<p class="muted"><?=e($r['trainer']??'')?> · <?=e($r['location']??'')?></p><p><?=e($r['description']??'')?></p>
<p class="small muted"><?=dFmt($r['start_date']??null)?> – <?=dFmt($r['end_date']??null)?></p>
<?php if(isAdmin()):?><form method="post"><?=csrfField()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><button class="btn btn-outline btn-sm" style="color:var(--red)" data-confirm="Delete this training?" type="submit">Delete</button></form><?php endif;?></article><?php endforeach;?>
</section>
<section class="card"><div class="section-title"><h2>Enrollments</h2></div>
<?php if(!$enroll)echo emptyState('No enrollments yet');foreach($enroll as $e2):?><div class="list-row"><span class="grow"><strong><?=e($e2['emp']?:'Employee')?></strong><br><small class="muted"><?=e($e2['prog']?:'Training')?></small></span><?=statusBadge($e2['status']??'enrolled')?></div><?php endforeach;?></section>
<?php layout_end(); ?>
