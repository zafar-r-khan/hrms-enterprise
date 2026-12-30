<?php
require_once __DIR__.'/inc/crud.php'; require_once __DIR__.'/inc/mohre.php'; requireStaff(); ensureMohreTables();
$hasShifts=tableExists('shifts'); $hasAssign=tableExists('employee_shift_assignments');
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck(); if(!isAdmin()){flash('error','Only HR/admin can manage shifts.');redirect('shifts.php');}
 if(post('action')==='add_shift'&&$hasShifts){insertRow('shifts',['company_id'=>$_SESSION['company_id']??1,'name'=>post('name'),'start_time'=>post('start_time'),'end_time'=>post('end_time'),'break_duration'=>post('break_duration'),'description'=>post('description'),'status'=>'active']);flash('success','Shift added.');}
 if(post('action')==='assign'&&$hasAssign){insertRow('employee_shift_assignments',['employee_id'=>post('employee_id'),'shift_id'=>post('shift_id'),'start_date'=>post('start_date'),'end_date'=>post('end_date'),'assigned_by'=>uid(),'status'=>'active']);flash('success','Shift assigned.');}
 if(post('action')==='delete_shift'&&$hasShifts){x("DELETE FROM shifts WHERE id=?",[(int)post('id')]);flash('success','Shift deleted.');}
 redirect('shifts.php');}
$shifts=$hasShifts?q("SELECT * FROM shifts ORDER BY name"):[];
$assign=$hasAssign?q("SELECT a.*,u.name emp,s.name shift_name,s.start_time,s.end_time FROM employee_shift_assignments a LEFT JOIN users u ON u.id=a.employee_id LEFT JOIN shifts s ON s.id=a.shift_id ORDER BY a.id DESC LIMIT 50"):[];
layout_start('Shifts','shifts.php','Work shifts and employee assignments');
if(!$hasShifts)echo '<section class="card">'.emptyState('Shifts table not found','Run setup or check database tables.').'</section>';
?>
<section class="grid grid-3"><?php foreach($shifts as $s):?><article class="card card-hover"><h2><?=nt($s['name']??null)?></h2>
<div class="kpi-value" style="font-size:22px"><?=e(substr($s['start_time']??'',0,5))?> – <?=e(substr($s['end_time']??'',0,5))?></div>
<p class="muted"><?=e($s['description']??'')?></p>
<?php $sh=timeToHours($s['start_time']??null,$s['end_time']??null); $brk=(float)($s['break_duration']??0)/60; $net=$sh!==null?$sh-$brk:null;
if($net!==null&&$net>standardHours())echo '<p>'.badge('Exceeds standard '.standardHours().' hrs'.(ramadanActive()?' (Ramadan)':'').' — overtime rules apply','amber').'</p>';
if(($s['break_duration']??0)<60)echo '<p>'.badge('Break under 1 hour — check policy','amber').'</p>';?>
<?php if(isAdmin()):?><form method="post"><?=csrfField()?><input type="hidden" name="action" value="delete_shift"><input type="hidden" name="id" value="<?=(int)$s['id']?>"><button class="btn btn-outline btn-sm" style="color:var(--red)" data-confirm="Delete this shift?" type="submit">Delete</button></form><?php endif;?></article><?php endforeach;?>
<?php if($hasShifts&&!$shifts)echo '<div class="card">'.emptyState('No shifts yet').'</div>';?></section>
<?php if(isAdmin()):?><section class="grid grid-2"><div class="card"><div class="section-title"><h2>Add Shift</h2></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="add_shift"><div class="form-grid">
<div class="field"><label>Shift name</label><input name="name" required placeholder="Morning Shift"></div>
<div class="field"><label>Break (minutes)</label><input type="number" name="break_duration" value="60"></div>
<div class="field"><label>Start time</label><input type="time" name="start_time" required></div>
<div class="field"><label>End time</label><input type="time" name="end_time" required></div>
<div class="field span2"><label>Description</label><input name="description"></div></div>
<button class="btn btn-primary" type="submit">Add Shift</button></form></div>
<div class="card"><div class="section-title"><h2>Assign Shift</h2></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="assign"><div class="form-grid">
<div class="field"><label>Employee</label><select name="employee_id" required><?=empOptions()?></select></div>
<div class="field"><label>Shift</label><select name="shift_id" required><option value="">Select shift</option><?php foreach($shifts as $s):?><option value="<?=(int)$s['id']?>"><?=e($s['name']??null)?></option><?php endforeach;?></select></div>
<div class="field"><label>Start date</label><input type="date" name="start_date" value="<?=date('Y-m-d')?>"></div>
<div class="field"><label>End date</label><input type="date" name="end_date"></div></div>
<button class="btn btn-primary" type="submit">Assign Shift</button></form></div></section><?php endif;?>
<section class="card"><div class="section-title"><h2>Shift Assignments</h2></div>
<?php if(!$assign)echo emptyState('No shift assignments yet');foreach($assign as $a):?><div class="list-row"><span class="grow"><strong><?=e($a['emp']?:'Employee')?></strong><br><small class="muted"><?=e($a['shift_name']?:'')?> · <?=e(substr($a['start_time']??'',0,5))?>–<?=e(substr($a['end_time']??'',0,5))?></small></span><span class="muted"><?=dFmt($a['start_date']??null)?></span></div><?php endforeach;?></section>
<?php layout_end(); ?>
