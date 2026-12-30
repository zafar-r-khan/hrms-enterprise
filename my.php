<?php
require_once __DIR__.'/inc/portal.php'; requireLogin(); ensurePortalTables();
$u=currentUser(); $today=date('Y-m-d');
$att=q1("SELECT * FROM attendance WHERE `".attOwnerCol()."`=? AND `".attDateCol()."`=? ORDER BY id DESC LIMIT 1",[uid(),$today]);
$bTot=pickCol('leave_balances',['total_days','total','allocated_days','entitlement_days','balance']);
$bUsed=pickCol('leave_balances',['used_days','used','used_leave','taken_days']);
$bRem=pickCol('leave_balances',['remaining_days','remaining','balance','remaining_leave']);
$balances=q("SELECT b.`$bTot` AS total_days,b.`$bUsed` AS used_days,b.`$bRem` AS remaining_days,t.type_name AS name FROM leave_balances b JOIN leave_types t ON t.id=b.leave_type_id WHERE b.employee_id=? AND b.year=?",[uid(),date('Y')]);
$recentAtt=q("SELECT * FROM attendance WHERE `".attOwnerCol()."`=? ORDER BY `".attDateCol()."` DESC,id DESC LIMIT 7",[uid()]);
$payslips=q("SELECT * FROM processed_salary WHERE employee_id=? ORDER BY year DESC,month DESC LIMIT 3",[uid()]);
$ann=q("SELECT * FROM announcements ".(hasCol('announcements','is_active')?"WHERE is_active=1 AND (expires_at IS NULL OR expires_at>=CURDATE()) ":'')."ORDER BY created_at DESC LIMIT 4");
$tasks=tableExists('v2_tasks')?q("SELECT * FROM v2_tasks WHERE assigned_to=? AND status<>'completed' ORDER BY due_date LIMIT 5",[uid()]):[];
layout_start('My Dashboard','my.php',date('l, d F Y').' · '.($u['department']?:'').' '.($u['designation']?'· '.$u['designation']:''));
pageActions('<a class="btn btn-primary" href="my_attendance.php">Clock In / Out</a><a class="btn btn-outline" href="my_leave.php">Apply Leave</a>');
?>
<?php broadcastBanners(); ?>
<section class="card"><div class="flex"><span class="avatar avatar-fallback" style="width:68px;height:68px;flex-basis:68px;font-size:22px"><?=e(initials($u['name']??null))?></span>
<div class="grow"><h2 style="margin:0"><?=nt($u['name']??null)?></h2><p class="muted" style="margin:4px 0"><?=e($u['employee_id']?:$u['email'])?> · <?=e($u['designation']?:'Employee')?></p>
<?=statusBadge($u['status']??null)?> <?=badge($u['department']?:'No department')?></div>
<div class="right"><div class="muted small">Today</div><strong><?= $att?e(ucwords($att['status'])):'Not clocked in'?></strong><br><small class="muted"><?=e($att?rowFirst($att,['check_in','clock_in','in_time','time_in'],''):'')?> <?=($att&&rowFirst($att,['check_out','clock_out','out_time','time_out']))?'– '.e(rowFirst($att,['check_out','clock_out','out_time','time_out'])):''?></small></div></div></section>
<section class="grid grid-4 mb">
<div class="kpi"><div class="kpi-label">Leave Balance</div><div class="kpi-value"><?=e(array_sum(array_column($balances,'remaining_days'))?:0)?></div><div class="kpi-sub">days remaining</div></div>
<div class="kpi"><div class="kpi-label">Open Tasks</div><div class="kpi-value"><?=count($tasks)?></div><div class="kpi-sub"><a href="my_tasks.php">View tasks</a></div></div>
<div class="kpi"><div class="kpi-label">Passport Expiry</div><div class="kpi-value" style="font-size:19px;padding-top:8px"><?=expiryBadge($u['passport_expiry']??null)?></div><div class="kpi-sub"><?=dFmt($u['passport_expiry']??null)?></div></div>
<div class="kpi"><div class="kpi-label">Visa Expiry</div><div class="kpi-value" style="font-size:19px;padding-top:8px"><?=expiryBadge($u['visa_expiry']??null)?></div><div class="kpi-sub"><?=dFmt($u['visa_expiry']??null)?></div></div></section>
<section class="grid grid-2">
<div class="card"><div class="section-title"><h2>My Leave Balances</h2></div>
<?php if(!$balances)echo emptyState('No leave balance set','HR will set your leave balance.');foreach($balances as $b):?><div class="list-row"><span class="grow"><strong><?=nt($b['name']??null)?></strong><br><small class="muted">Used <?=e($b['used_days']??null)?> of <?=e($b['total_days']??null)?></small></span><?=badge($b['remaining_days'].' left','green')?></div><?php endforeach;?>
<a class="btn btn-primary btn-sm mt" href="my_leave.php">Apply for Leave</a></div>
<div class="card"><div class="section-title"><h2>Announcements</h2></div>
<?php if(!$ann)echo emptyState('No announcements');foreach($ann as $a):?><div class="list-row"><span class="grow"><strong><?=e($a['title']??null)?></strong><br><small class="muted"><?=e(substr($a['content'],0,110))?></small></span><?=badge(ucfirst($a['priority']),$a['priority']==='urgent'?'red':'indigo')?></div><?php endforeach;?></div>
</section>
<section class="grid grid-2">
<div class="card"><div class="section-title"><h2>Recent Attendance</h2></div>
<?php if(!$recentAtt)echo emptyState('No attendance yet');foreach($recentAtt as $a):?><div class="list-row"><span class="grow"><strong><?=dFmt(rowFirst($a,['attendance_date','date','att_date','work_date']))?></strong><br><small class="muted"><?=e(rowFirst($a,['check_in','clock_in','in_time','time_in'],'—'))?> – <?=e(rowFirst($a,['check_out','clock_out','out_time','time_out'],'—'))?></small></span><?=statusBadge($a['status']??null)?></div><?php endforeach;?></div>
<div class="card"><div class="section-title"><h2>Recent Payslips</h2></div>
<?php if(!$payslips)echo emptyState('No payslips yet');foreach($payslips as $p):?><div class="list-row"><span class="grow"><strong><?=date('F',mktime(0,0,0,(int)$p['month'],1))?> <?=e($p['year']??null)?></strong><br><small class="muted">Net <?=e(money($p['net_salary']??null))?></small></span><a class="btn btn-outline btn-sm" href="payslip.php?month=<?=(int)$p['month']?>&year=<?=(int)$p['year']?>">View</a></div><?php endforeach;?></div>
</section>
<?php layout_end(); ?>
