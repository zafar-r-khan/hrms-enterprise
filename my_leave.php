<?php
require_once __DIR__.'/inc/crud.php'; requireLogin(); ensureV2Tables();
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 $start=post('start_date');$end=post('end_date');
 if(!$start||!$end||strtotime($end)<strtotime($start))flash('error','Please choose valid leave dates.');
 else{$days=(int)((strtotime($end)-strtotime($start))/86400)+1;
 insertRow('leave_requests',['company_id'=>$_SESSION['company_id']??1,'employee_id'=>uid(),'leave_type_id'=>(int)post('leave_type_id'),'start_date'=>$start,'end_date'=>$end]+leaveRequestDaysData((float)$days)+['reason'=>post('reason'),'status'=>'pending']);
 flash('success','Leave request submitted for approval.');}
 redirect('my_leave.php');}
$types=q("SELECT * FROM leave_types ORDER BY type_name");
$bTotE=greatestColExpr('leave_balances',['total_days','total','allocated_days','entitlement_days','default_quota','quota'],'b.');
$bUsedE=greatestColExpr('leave_balances',['used_days','used','used_leave','taken_days'],'b.');
$bRemE=greatestColExpr('leave_balances',['remaining_days','remaining','remaining_leave'],'b.');
$yearCond=hasCol('leave_balances','year')?' AND b.year=?':'';
$balances=q("SELECT $bTotE AS total_days,$bUsedE AS used_days,$bRemE AS remaining_days,t.type_name AS name FROM leave_balances b JOIN leave_types t ON t.id=b.leave_type_id WHERE b.employee_id=?$yearCond",$yearCond?[uid(),date('Y')]:[uid()]);
$rows=q("SELECT l.*,t.type_name AS type_name FROM leave_requests l LEFT JOIN leave_types t ON t.id=l.leave_type_id WHERE l.employee_id=? ORDER BY l.created_at DESC",[uid()]);
layout_start('My Leave','my_leave.php','Apply for leave and track approvals · UAE entitlement: Annual 30 days after 1 year (2/month at 6–12 months), Sick 90, Maternity 60 — see UAE Labour Law in the menu');
?>
<section class="grid grid-3 mb"><?php foreach($balances as $b):?><div class="kpi"><div class="kpi-label"><?=e($b['name']??null)?></div><div class="kpi-value"><?=e($b['remaining_days']??null)?></div><div class="kpi-sub">days left · used <?=e($b['used_days']??null)?>/<?=e($b['total_days']??null)?></div></div><?php endforeach;?>
<?php if(!$balances)echo '<div class="card">'.emptyState('No balance set by HR yet').'</div>';?></section>
<section class="card"><div class="section-title"><h2>Apply for Leave</h2></div>
<form method="post"><?=csrfField()?><div class="form-grid">
<div class="field"><label>Leave type</label><select name="leave_type_id" required><option value="">Select type</option><?php foreach($types as $t):?><option data-i18n value="<?=(int)$t['id']?>"><?=e($t['type_name']??null)?> (<?=e(leaveTypeDays($t))?> days/year)</option><?php endforeach;?></select></div>
<div class="field"><label>Reason</label><input name="reason" placeholder="Reason for leave"></div>
<div class="field"><label>Start date</label><input type="date" name="start_date" required></div>
<div class="field"><label>End date</label><input type="date" name="end_date" required></div></div>
<button class="btn btn-primary" type="submit">Submit Leave Request</button></form></section>
<section class="card"><div class="section-title"><h2>My Requests</h2></div><div class="table-wrap"><table>
<thead><tr><th>Type</th><th>Dates</th><th>Days</th><th>Reason</th><th>Status</th></tr></thead><tbody>
<?php if(!$rows):?><tr><td colspan="5"><?=emptyState('No leave requests yet')?></td></tr><?php endif;?>
<?php foreach($rows as $r):?><tr><td><strong><?=e($r['type_name']??'')?></strong></td><td><?=dFmt($r['start_date']??null)?> – <?=dFmt($r['end_date']??null)?></td><td><?=e(leaveRequestDaysFmt($r))?></td><td><?=e(($r['reason']??null)?:'—')?></td><td><?=statusBadge($r['status']??null)?></td></tr><?php endforeach;?>
</tbody></table></div></section>
<?php layout_end(); ?>
