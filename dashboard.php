<?php
require_once __DIR__.'/inc/portal.php'; requireStaff(); ensurePortalTables();
$today=date('Y-m-d');
// One headcount definition for the whole dashboard (hero, Total Employees
// card, department bars, percentages): active employees only, super_admin /
// admin / hr excluded. See activeEmployeeCount() in inc/helpers.php.
$empWhere=activeEmployeeWhere();
$total=activeEmployeeCount();
$present=0; try{$present=(int)qv("SELECT COUNT(DISTINCT a.`".attOwnerCol()."`) FROM attendance a JOIN users u ON u.id=a.`".attOwnerCol()."` WHERE ".activeEmployeeWhere('u')." AND a.`".attDateCol()."`=? AND a.status IN('present','late','half_day')",[$today]);}catch(Throwable $e){}
$onLeave=(int)qv("SELECT COUNT(DISTINCT l.employee_id) FROM leave_requests l JOIN users u ON u.id=l.employee_id WHERE ".activeEmployeeWhere('u')." AND l.status='approved' AND ? BETWEEN l.start_date AND l.end_date",[$today]);
$pending=(int)qv("SELECT COUNT(*) FROM leave_requests l JOIN users u ON u.id=l.employee_id WHERE ".activeEmployeeWhere('u')." AND l.status='pending'");
$expiring=(int)qv("SELECT COUNT(*) FROM users WHERE $empWhere AND ((passport_expiry BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 30 DAY)) OR (visa_expiry BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 30 DAY)) OR (labour_card_expiry BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 30 DAY)))");
$payroll=(float)qv("SELECT COALESCE(SUM(COALESCE(NULLIF(salary,0),basic_salary,0)),0) FROM users WHERE $empWhere");
$branches=(int)qv(hasCol('branches','status')?"SELECT COUNT(*) FROM branches WHERE status='active'":"SELECT COUNT(*) FROM branches");
$depts=q("SELECT COALESCE(NULLIF(department,''),'Unassigned') dept,COUNT(*) c FROM users WHERE $empWhere GROUP BY dept ORDER BY c DESC");
$recent=q("SELECT * FROM users WHERE $empWhere ORDER BY created_at DESC,id DESC LIMIT 6");
$expiry=q("SELECT id,name,department,passport_expiry,visa_expiry,labour_card_expiry FROM users WHERE $empWhere AND ((passport_expiry IS NOT NULL AND passport_expiry<=DATE_ADD(CURDATE(),INTERVAL 60 DAY)) OR (visa_expiry IS NOT NULL AND visa_expiry<=DATE_ADD(CURDATE(),INTERVAL 60 DAY)) OR (labour_card_expiry IS NOT NULL AND labour_card_expiry<=DATE_ADD(CURDATE(),INTERVAL 60 DAY))) ORDER BY LEAST(COALESCE(passport_expiry,'2999-01-01'),COALESCE(visa_expiry,'2999-01-01'),COALESCE(labour_card_expiry,'2999-01-01')) LIMIT 6");
$activity=[]; try{$activity=q("SELECT l.*,u.name AS user_name FROM activity_logs l LEFT JOIN users u ON u.id=l.user_id ORDER BY l.id DESC LIMIT 8");}catch(Throwable $e){try{$activity=q("SELECT * FROM activity_logs ORDER BY id DESC LIMIT 8");}catch(Throwable $e2){}}
$presentPct=$total?min(100,round($present/$total*100)):0;
$greet=greeting(); // by company timezone (Asia/Dubai default), not server clock
layout_start($greet.', '.explode(' ',displayName()?:'User')[0],'dashboard.php',date('l, d F Y').' · '.$branches.' active branches');
pageActions('<a class="btn btn-outline" href="reports.php">Reports</a>'.(isAdmin()?'<a class="btn btn-primary" href="employee_edit.php">+ Add Employee</a>':''));
?>
<?php broadcastBanners(); ?>
<section class="hero-banner flex between">
 <div class="flex" style="align-items:center;gap:16px"><?=brandMark('brand-mark hero-logo')?><div><div class="hero-eyebrow" style="margin-bottom:8px"><?=e(brand()['company_name'])?></div><h2>Workforce at a glance</h2><p><?=$total?> active employees across <?=$branches?> branches — attendance, leave, documents and payroll in one secure workspace.</p></div></div>
 <div class="flex"><a class="btn btn-outline" href="expiry.php">Expiry alerts</a><a class="btn btn-primary" href="attendance.php">Today's attendance</a></div>
</section>
<section class="grid grid-5 mb">
 <div class="kpi"><div class="kpi-top"><div class="kpi-label">Total Employees</div><span class="icon-chip chip-indigo"><?=icon('users')?></span></div><div class="kpi-value"><?=$total?></div><div class="kpi-sub good"><?=$branches?> active branches</div></div>
 <div class="kpi"><div class="kpi-top"><div class="kpi-label">Present Today</div><span class="icon-chip chip-teal"><?=icon('check')?></span></div><div class="kpi-value"><?=$present?></div><div class="kpi-sub"><?=$present?$presentPct.'% of workforce':'Awaiting punches'?></div><div class="kpi-meter"><span style="width:<?=$presentPct?>%"></span></div></div>
 <div class="kpi"><div class="kpi-top"><div class="kpi-label">On Leave</div><span class="icon-chip chip-sky"><?=icon('calendar')?></span></div><div class="kpi-value"><?=$onLeave?></div><div class="kpi-sub">Approved leave today</div></div>
 <div class="kpi"><div class="kpi-top"><div class="kpi-label">Pending Leave</div><span class="icon-chip chip-amber"><?=icon('clock')?></span></div><div class="kpi-value"><?=$pending?></div><div class="kpi-sub warn"><a href="leave.php">Review requests →</a></div></div>
 <div class="kpi"><div class="kpi-top"><div class="kpi-label">Expiring Docs</div><span class="icon-chip chip-rose"><?=icon('alert')?></span></div><div class="kpi-value"><?=$expiring?></div><div class="kpi-sub warn">Passport / visa / labour · 30 days</div></div>
</section>
<section class="quick-actions" aria-label="Quick actions">
 <div class="quick-actions-heading"><h2>Quick Actions</h2></div>
 <?php if(isAdmin()):?><a class="quick-action" href="employee_edit.php"><span class="icon-chip chip-indigo"><?=icon('plus')?></span><span class="qa-text"><span class="qa-title">Add Employee</span><small>Onboard a new joiner</small></span></a><?php endif;?>
 <a class="quick-action" href="leave.php"><span class="icon-chip chip-amber"><?=icon('calendar')?></span><span class="qa-text"><span class="qa-title">Leave Approvals</span><small><?=$pending?> pending request<?=$pending===1?'':'s'?></small></span></a>
 <a class="quick-action" href="payroll.php"><span class="icon-chip chip-teal"><?=icon('wallet')?></span><span class="qa-text"><span class="qa-title">Payroll &amp; WPS</span><small><?=e(money($payroll))?> monthly</small></span></a>
 <a class="quick-action" href="documents.php"><span class="icon-chip chip-sky"><?=icon('file')?></span><span class="qa-text"><span class="qa-title">Documents</span><small>Upload &amp; track files</small></span></a>
 <a class="quick-action" href="announcements.php"><span class="icon-chip chip-violet"><?=icon('mega')?></span><span class="qa-text"><span class="qa-title">Announce</span><small>Message all staff</small></span></a>
 <a class="quick-action" href="reports.php"><span class="icon-chip chip-rose"><?=icon('chart')?></span><span class="qa-text"><span class="qa-title">Reports</span><small>HR insights &amp; export</small></span></a>
</section>
<section class="grid grid-2">
 <div class="card"><div class="section-title"><h2>Department Distribution</h2><a class="section-link" href="departments.php">Manage →</a></div>
 <?php $di=0; foreach($depts as $d): $pct=$total?round($d['c']/$total*100,1):0; $di++;?>
  <div class="bar-row"><div class="bar-head"><span><?=e($d['dept']??null)?></span><strong><?=e($d['c']??null)?> · <?=number_format($pct,1)?>%</strong></div><div class="bar-track"><div class="bar-fill<?=$di%2?'':' alt'?>" style="width:<?=max($pct,1)?>%"></div></div></div>
 <?php endforeach; if(!$depts) echo emptyState('No departments yet');?>
 <div class="list-row"><span class="activity-dot"><?=icon('wallet')?></span><span class="grow"><strong>Monthly payroll</strong><br><small class="muted">Based on entered salaries</small></span><strong><?=e(money($payroll))?></strong></div>
 </div>
 <div class="card"><div class="section-title"><h2>Document Expiry Alerts</h2><a class="section-link" href="expiry.php">View all →</a></div>
 <?php if(!$expiry) echo emptyState('All clear','No passport, visa or labour card expiries in the next 60 days.');?>
 <?php foreach($expiry as $u):?><div class="list-row"><span class="avatar avatar-fallback"><?=e(initials($u['name']??null))?></span><span class="grow"><strong><?=nt($u['name']??null)?></strong><br><small class="muted"><?=e($u['department']??'')?></small></span><span class="flex"><?=expiryBadge($u['passport_expiry']??null)?><?=expiryBadge($u['visa_expiry']??null)?></span></div><?php endforeach;?>
 </div>
</section>
<section class="grid grid-2">
 <div class="card" style="padding:0;overflow:hidden"><div style="padding:22px 24px 4px"><div class="section-title"><h2>Recent Employees</h2><a class="section-link" href="employees.php">View all →</a></div></div>
 <div class="table-wrap" style="border:0;border-radius:0"><table><thead><tr><th>Employee</th><th>Department</th><th>Status</th><th></th></tr></thead><tbody>
 <?php foreach($recent as $u):?><tr><td><span class="cell-user"><?=avatar($u)?><span><strong><?=nt($u['name']??null)?></strong><small><?=e(($u['employee_id']??null)?:($u['email']??''))?></small></span></span></td><td><span class="dept-pill"><?=e(($u['department']??null)?:'Unassigned')?></span></td><td><?=statusBadge($u['status']??null)?></td><td class="right"><a class="btn btn-outline btn-sm" href="employee.php?id=<?=(int)$u['id']?>">View</a></td></tr><?php endforeach;?>
 </tbody></table></div></div>
 <div class="card"><div class="section-title"><h2>Recent Activity</h2><?php if(isAdmin()):?><a class="section-link" href="audit_logs.php">Activity Center →</a><?php endif;?></div>
 <?php if(!$activity) echo emptyState('No activity yet','Actions across the HRMS will appear here.');?>
 <?php foreach($activity as $a): $what=$a['action']??$a['activity']??$a['description']??$a['event']??'Activity'; $who=$a['user_name']??$a['name']??$a['email']??''; $when=$a['created_at']??$a['timestamp']??$a['date']??'';?>
 <div class="list-row"><span class="activity-dot"><?=icon('task')?></span><span class="grow"><strong><?=e(ucwords(str_replace('_',' ',(string)$what)))?></strong><?php $desc=$a['details']??$a['description']??''; if($who||$desc):?><br><small class="muted"><?=nt($who)?><?=($who&&$desc)?' · ':''?><?=e($desc)?></small><?php endif;?></span><?php if($when):?><small class="muted"><?=e(dtFmt($when))?></small><?php endif;?></div>
 <?php endforeach;?>
 </div>
</section>
<?php layout_end(); ?>
