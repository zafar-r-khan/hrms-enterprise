<?php
require_once __DIR__.'/inc/crud.php'; require_once __DIR__.'/inc/mohre.php'; requireStaff(); ensureMohreTables();
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 if(post('action')==='mark'){
  $uid2=(int)post('user_id'); $date=post('date',date('Y-m-d'));
  $ownerCol=attOwnerCol(); $dateCol=attDateCol();
  $ex=q1("SELECT id FROM attendance WHERE `$ownerCol`=? AND `$dateCol`=?",[$uid2,$date]);
  $in=post('check_in')?:null; $out=post('check_out')?:null;
  $attData=['check_in'=>$in,'clock_in'=>$in,'in_time'=>$in,'time_in'=>$in,
    'check_out'=>$out,'clock_out'=>$out,'out_time'=>$out,'time_out'=>$out,
    'status'=>post('status','present'),'notes'=>post('notes'),'remarks'=>post('notes')];
  $attData['status']=enumPick('attendance','status',[post('status','present'),'present','absent','late']);
  if($ex){ try{updateRaw('attendance',(int)$ex['id'],$attData);}catch(Throwable $e){updateRaw('attendance',(int)$ex['id'],['status'=>$attData['status']]);} $savedId=(int)$ex['id']; $err=''; }
  else{
    $base=['employee_id'=>$uid2,'user_id'=>$uid2,'company_id'=>$_SESSION['company_id']??1,
      'date'=>$date,'attendance_date'=>$date,'att_date'=>$date,'work_date'=>$date];
    [$savedId,$err]=insertProgressive('attendance',[
      $base+$attData,
      ['employee_id'=>$uid2,'attendance_date'=>$date,'check_in'=>$in,'check_out'=>$out,'status'=>$attData['status']],
      ['user_id'=>$uid2,'date'=>$date,'check_in'=>$in,'check_out'=>$out,'status'=>$attData['status']],
      fillRequired('attendance',$base,['employee_id'=>$uid2,'user_id'=>$uid2,'date'=>$date,'attendance_date'=>$date,'status'=>$attData['status']]),
    ]);
  }
  if($savedId) flash('success','Attendance saved.');
  else flash('error','Attendance could not be saved'.($err?': '.$err:'').'.'); redirect('attendance.php?date='.$date);
 }}
$date=get('date',date('Y-m-d'));
$ownerCol=attOwnerCol(); $dateCol=attDateCol();
$rows=q("SELECT a.*,u.name,u.department,u.employee_id AS emp_code FROM attendance a JOIN users u ON u.id=a.`$ownerCol` WHERE a.`$dateCol`=? ORDER BY u.name",[$date]);
$emps=q("SELECT id,name,department FROM users WHERE role='employee' AND status='active' ORDER BY name");
$punches=tableExists('biometric_punches')?q("SELECT p.*,u.name FROM biometric_punches p LEFT JOIN users u ON u.biometric_pin=p.pin ORDER BY p.punch_time DESC LIMIT 15"):[];
layout_start('Attendance','attendance.php','Daily attendance and biometric punches');
$workWarn=workWarnings($rows,$date);
if(ramadanActive($date)) echo '<section class="card"><strong>Ramadan Hours:</strong> standard day is '.standardHours($date).' hours (-'.uaeRule('ramadan_reduction_hours').' hrs). Overtime beyond that needs OT pay; cap '.uaeRule('max_overtime_hours_day').' hrs/day.</section>';
if($workWarn){echo '<section class="card"><div class="section-title"><h2>Working Hours Warnings</h2></div>';foreach($workWarn as $w)echo '<div class="list-row"><span class="grow">'.e($w).'</span>'.badge('Check','amber').'</div>';echo '</section>';}
?>
<form class="toolbar" method="get"><div class="field narrow"><label>Date</label><input type="date" name="date" value="<?=e($date)?>"></div><button class="btn btn-primary" type="submit">View</button></form>
<section class="grid grid-4 mb">
<div class="kpi"><div class="kpi-label">Present</div><div class="kpi-value"><?=count(array_filter($rows,fn($r)=>in_array($r['status'],['present','late','half_day'])))?></div></div>
<div class="kpi"><div class="kpi-label">Absent</div><div class="kpi-value"><?=count(array_filter($rows,fn($r)=>$r['status']==='absent'))?></div></div>
<div class="kpi"><div class="kpi-label">Late</div><div class="kpi-value"><?=count(array_filter($rows,fn($r)=>$r['status']==='late'))?></div></div>
<div class="kpi"><div class="kpi-label">Records</div><div class="kpi-value"><?=count($rows)?></div></div></section>
<section class="card"><div class="section-title"><h2>Mark Attendance</h2></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="mark"><div class="form-grid-3">
<div class="field"><label>Employee</label><select name="user_id" required><option value="">Select employee</option><?php foreach($emps as $e2):?><option value="<?=(int)$e2['id']?>"><?=e($e2['name']??null)?> · <?=e($e2['department']??null)?></option><?php endforeach;?></select></div>
<div class="field"><label>Date</label><input type="date" name="date" value="<?=e($date)?>" required></div>
<div class="field"><label>Status</label><select name="status"><?php foreach(['present','absent','late','half_day','leave'] as $s):?><option value="<?=$s?>"><?=ucwords(str_replace('_',' ',$s))?></option><?php endforeach;?></select></div>
<div class="field"><label>Check in</label><input type="time" name="check_in"></div>
<div class="field"><label>Check out</label><input type="time" name="check_out"></div>
<div class="field"><label>Notes</label><input name="notes"></div></div>
<button class="btn btn-primary" type="submit">Save Attendance</button></form></section>
<section class="card"><div class="section-title"><h2>Attendance · <?=dFmt($date)?></h2></div>
<div class="table-wrap"><table><thead><tr><th>Employee</th><th>Department</th><th>Check in</th><th>Check out</th><th>Hours</th><th>Status</th></tr></thead><tbody>
<?php if(!$rows):?><tr><td colspan="6"><?=emptyState('No attendance records','Mark attendance above or connect the biometric device.')?></td></tr><?php endif;?>
<?php foreach($rows as $r):?><tr><td><strong><?=nt($r['name']??null)?></strong><br><small class="muted"><?=e($r['emp_code']??null)?></small></td><td><?=e($r['department']??null)?></td><td><?=e(rowFirst($r,['check_in','clock_in','in_time','time_in'],'—'))?></td><td><?=e(rowFirst($r,['check_out','clock_out','out_time','time_out'],'—'))?></td><td><?=e(rowFirst($r,['working_hours','total_hours','hours','work_hours'],'—'))?></td><td><?=statusBadge($r['status']??null)?></td></tr><?php endforeach;?>
</tbody></table></div></section>
<section class="card"><div class="section-title"><h2>Recent Biometric Punches</h2></div>
<?php if(!$punches) echo emptyState('No biometric punches yet','Connect the ZKTeco device to start receiving punches.');?>
<?php foreach($punches as $p):?><div class="list-row"><span class="grow"><strong><?=nt($p['name']?:'PIN '.$p['pin'])?></strong><br><small class="muted">Device <?=e($p['device_sn']??null)?></small></span><span><?=e($p['punch_time']??null)?></span></div><?php endforeach;?>
<a class="btn btn-outline btn-sm mt" href="biometric.php">Biometric setup</a></section>
<?php layout_end(); ?>
