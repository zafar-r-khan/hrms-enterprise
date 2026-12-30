<?php
require_once __DIR__.'/inc/crud.php'; requireLogin(); ensureV2Tables();
appTimezone(); // Asia/Dubai default — clock must show UAE time, not server UTC
$today=date('Y-m-d'); $now=date('H:i:s'); $nowDt=date('Y-m-d H:i:s');
$ownerCol=attOwnerCol(); $dateCol=attDateCol();
$inCols=['check_in','clock_in','in_time','time_in','checkin','check_in_time','clock_in_time'];
$outCols=['check_out','clock_out','out_time','time_out','checkout','check_out_time','clock_out_time'];
$findToday=function() use($ownerCol,$dateCol,$today){
  // Match on either owner alias: the row may have been written under user_id
  // while employee_id is a generated compat column (or vice versa).
  $conds=[];$p=[];
  foreach(array_unique([$ownerCol,'employee_id','user_id']) as $oc){
    if(hasCol('attendance',$oc)){ $conds[]="`$oc`=?"; $p[]=uid(); }
  }
  if(!$conds) return null;
  try{ return q1("SELECT * FROM attendance WHERE (".implode(' OR ',$conds).") AND `$dateCol`=? ORDER BY id DESC LIMIT 1",[...$p,$today]); }
  catch(Throwable $e){ return null; }
};
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 $att=$findToday();
 $act=(string)post('action');
 if($act==='clock_in'||$act==='in'){
  if($att && rowFirst($att,$inCols)) flash('warning','You already clocked in today at '.e(rowFirst($att,$inCols)).'.');
  else{
   $status=enumPick('attendance','status',['present','Present','P','present_today','checked_in']);
   $hints=['employee_id'=>uid(),'user_id'=>uid(),'company_id'=>$_SESSION['company_id']??1,
     'branch_id'=>$_SESSION['branch_id']??1,'date'=>$today,'attendance_date'=>$today,
     'check_in'=>$now,'clock_in'=>$now,'status'=>$status];
   // Progressively minimal attempts. insertRaw does NOT de-duplicate
   // employee_id/user_id (insertDynamic dropped user_id when both were
   // writable, failing NOT NULL / writing the wrong owner => no row).
   $attempts=[
     ['employee_id'=>uid(),'user_id'=>uid(),'company_id'=>$_SESSION['company_id']??1,'branch_id'=>$_SESSION['branch_id']??1,
      'date'=>$today,'attendance_date'=>$today,'att_date'=>$today,'work_date'=>$today,
      'check_in'=>$now,'clock_in'=>$now,'in_time'=>$now,'time_in'=>$now,'checkin'=>$now,
      'check_in_time'=>$nowDt,'clock_in_time'=>$nowDt,'status'=>$status,
      'notes'=>'Web clock-in','remarks'=>'Web clock-in','source'=>'web'],
     // owner + date + in, each alias family on its own
     ['employee_id'=>uid(),'attendance_date'=>$today,'check_in'=>$now,'status'=>$status],
     ['user_id'=>uid(),'date'=>$today,'check_in'=>$now,'status'=>$status],
     ['employee_id'=>uid(),'date'=>$today,'clock_in'=>$now],
     ['user_id'=>uid(),'attendance_date'=>$today,'clock_in'=>$now],
     ['employee_id'=>uid(),'user_id'=>uid(),'date'=>$today,'attendance_date'=>$today,'check_in'=>$now,'clock_in'=>$now],
     fillRequired('attendance',['employee_id'=>uid(),'user_id'=>uid(),'date'=>$today,'attendance_date'=>$today,'check_in'=>$now,'clock_in'=>$now],$hints),
     fillRequired('attendance',[],$hints),
   ];
   $newId=0;$err='';
   if($att){
     // Existing row for today without check-in: update it, progressively.
     foreach($attempts as $data){
       try{ updateRaw('attendance',(int)$att['id'],$data); $newId=(int)$att['id']; $err=''; break; }
       catch(Throwable $e){ $err=$e->getMessage(); }
     }
   } else {
     [$newId,$err]=insertProgressive('attendance',$attempts);
   }
   $saved=$newId?q1("SELECT * FROM attendance WHERE id=?",[$newId]):$findToday();
   if($saved && rowFirst($saved,$inCols))
     flash('success','Clocked in at '.date('h:i A').' ('.appTimezone().').');
   elseif($saved)
     flash('warning','Attendance row saved for today, but check-in time column was not recognised. Please tell HR. (Row #'.(int)$saved['id'].')');
   else
     flash('error','Clock-in could not be saved'.($err?': '.$err:'').'. Please try again or contact HR.');
  }
 }
 elseif($act==='clock_out'||$act==='out'){
  $inVal=$att?rowFirst($att,$inCols):null;
  $outVal=$att?rowFirst($att,$outCols):null;
  if(!$att||!$inVal)flash('error','Please clock in first.');
  elseif($outVal)flash('warning','You already clocked out today.');
  else{
   $inTs=strtotime((string)$inVal); $hrs=$inTs?round(max(strtotime($now)-$inTs,0)/3600,2):0;
   $attempts=[
     ['check_out'=>$now,'clock_out'=>$now,'out_time'=>$now,'time_out'=>$now,'checkout'=>$now,
      'check_out_time'=>$nowDt,'clock_out_time'=>$nowDt,
      'working_hours'=>$hrs,'total_hours'=>$hrs,'hours'=>$hrs,'work_hours'=>$hrs],
     ['check_out'=>$now],['clock_out'=>$now],['out_time'=>$now],
   ];
   $err='';$done=false;
   foreach($attempts as $data){
     try{ updateRaw('attendance',(int)$att['id'],$data); $done=true; break; }
     catch(Throwable $e){ $err=$e->getMessage(); }
   }
   $saved=q1("SELECT * FROM attendance WHERE id=?",[(int)$att['id']]);
   if($done && $saved && rowFirst($saved,$outCols))
     flash('success','Clocked out at '.date('h:i A').' ('.appTimezone().'). Working hours: '.$hrs);
   else flash('error','Clock-out could not be saved'.($err?': '.$err:'').'. Please try again or contact HR.');
  }
 }
 else flash('error','Clock action was not received. Please try again.');
 redirect('my_attendance.php');}
$att=$findToday();
$rows=q("SELECT * FROM attendance WHERE `$ownerCol`=? ORDER BY `$dateCol` DESC,id DESC LIMIT 30",[uid()]);
$inVal=$att?rowFirst($att,$inCols):null;
$outVal=$att?rowFirst($att,$outCols):null;
layout_start('Clock In / Out','my_attendance.php','Web attendance for today, '.date('d F Y'));
?>
<section class="card" style="text-align:center;padding:38px"><div class="muted">Current time</div><div style="font-size:44px;font-weight:850;letter-spacing:-.03em"><?=date('h:i A')?></div>
<p class="muted"><?= $inVal?('Clocked in '.e($inVal).($outVal?' · Clocked out '.e($outVal):'')):'You have not clocked in today.'?> <small>(<?=e(appTimezone())?>)</small></p>
<div class="flex" style="justify-content:center">
<form method="post" action="my_attendance.php" data-no-processing><?=csrfField()?><input type="hidden" name="action" value="clock_in">
<button class="btn btn-success" name="action" value="clock_in" type="submit" <?=$inVal?'disabled':''?>>Clock In</button></form>
<form method="post" action="my_attendance.php" data-no-processing><?=csrfField()?><input type="hidden" name="action" value="clock_out">
<button class="btn btn-primary" name="action" value="clock_out" type="submit" <?=(!$inVal||$outVal)?'disabled':''?>>Clock Out</button></form></div></section>
<section class="card"><div class="section-title"><h2>My Attendance History</h2></div><div class="table-wrap"><table>
<thead><tr><th>Date</th><th>Check in</th><th>Check out</th><th>Hours</th><th>Status</th></tr></thead><tbody>
<?php if(!$rows):?><tr><td colspan="5"><?=emptyState('No attendance history')?></td></tr><?php endif;?>
<?php foreach($rows as $r):?><tr><td><?=dFmt(rowFirst($r,['attendance_date','date','att_date','work_date']))?></td><td><?=e(rowFirst($r,$inCols,'—'))?></td><td><?=e(rowFirst($r,$outCols,'—'))?></td><td><?=e(rowFirst($r,['working_hours','total_hours','hours','work_hours'],'—'))?></td><td><?=statusBadge($r['status']??null)?></td></tr><?php endforeach;?>
</tbody></table></div></section>
<?php layout_end(); ?>
