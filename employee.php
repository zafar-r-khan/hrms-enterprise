<?php
require_once __DIR__.'/inc/hr_history.php'; requireStaff(); ensureV2Tables();
$id=(int)get('id'); $u=q1("SELECT u.*,b.name branch_name FROM users u LEFT JOIN branches b ON b.id=u.branch_id WHERE u.id=?",[$id]);
if(!$u){flash('error','Employee not found.');redirect('employees.php');}
$docs=q("SELECT d.*,t.name type_name FROM employee_documents d LEFT JOIN document_types t ON t.id=d.document_type_id WHERE d.user_id=? ORDER BY d.expiry_date",[$id]);
$leave=q("SELECT l.*,t.type_name AS type_name FROM leave_requests l LEFT JOIN leave_types t ON t.id=l.leave_type_id WHERE l.employee_id=? ORDER BY l.created_at DESC LIMIT 10",[$id]);
$att=q("SELECT * FROM attendance WHERE `".attOwnerCol()."`=? ORDER BY `".attDateCol()."` DESC,id DESC LIMIT 10",[$id]);
$history=salaryHistory($id); $transfers=transferHistory($id); $empAssets=employeeAssets($id); $timeline=careerTimeline($u); $salStruct=salaryStructure($u);
layout_start($u['name']??'Employee','employees.php',(($u['designation']??null)?:'Employee').' · '.(($u['department']??null)?:'—').' · '.(($u['branch_name']??null)?:'—'),true,true);
pageActions('<a class="btn btn-outline" href="employees.php">← Employees</a><a class="btn btn-outline" href="lifecycle.php?employee_id='.$id.'">Lifecycle</a><a class="btn btn-outline" href="salary.php?employee_id='.$id.'">Salary & Increments</a><a class="btn btn-outline" href="eos.php?employee_id='.$id.'">EOS</a><a class="btn btn-outline" href="clearance.php?employee_id='.$id.'">Clearance</a><a class="btn btn-outline" href="compliance.php?id='.$id.'">Compliance</a><a class="btn btn-outline" href="scan.php?employee_id='.$id.'">Scan</a><a class="btn btn-outline" href="id_cards.php?id='.$id.'">ID Card</a><a class="btn btn-outline" href="profile_photo.php?id='.$id.'">Photo</a>'.(isAdmin()?'<a class="btn btn-primary" href="employee_edit.php?id='.$id.'">Edit Employee</a>':''));
?>
<section class="card"><div class="flex"><?php if(!empty($u['profile_picture'])):?><img src="<?=e(fileUrl($u['profile_picture']))?>" alt="" style="width:72px;height:72px;border-radius:16px;object-fit:cover"><?php else:?><span class="avatar avatar-fallback" style="width:72px;height:72px;flex-basis:72px;font-size:24px"><?=e(initials($u['name']??null))?></span><?php endif;?>
<div class="grow"><h2 style="margin:0"><?=nt($u['name']??null)?></h2><p class="muted" style="margin:4px 0"><?=e(($u['employee_id']??null)?:'No employee ID')?> · <?=e($u['email']??null)?> · <?=e(($u['phone']??null)?:'No phone')?></p><?=statusBadge($u['status']??null)?> <?=badge(($u['department']??null)?:'No department')?></div></div></section>
<section class="grid grid-2">
<div class="card"><div class="section-title"><h2>Personal & Job</h2></div><dl class="kv">
<dt>Designation</dt><dd><?=e(($u['designation']??null)?:'—')?></dd><dt>Department</dt><dd><?=e(($u['department']??null)?:'—')?></dd><dt>Branch</dt><dd><?=e(($u['branch_name']??null)?:'—')?></dd>
<dt>Joining date</dt><dd><?=dFmt(($u['join_date']??null)?:$u['joining_date'])?></dd><dt>Date of birth</dt><dd><?=dFmt($u['date_of_birth']??null)?></dd><dt>Gender</dt><dd><?=e(($u['gender']??null)?:'—')?></dd>
<dt>Address</dt><dd><?=e(trim(($u['address']??'').' '.($u['city']??''))?:'—')?></dd><dt>Emergency contact</dt><dd><?=e(trim(($u['emergency_contact_name']??'').' '.($u['emergency_contact_phone']??''))?:'—')?></dd>
<dt>Qualification</dt><dd><?=e(($u['qualification']??null)?:'—')?></dd><dt>Experience</dt><dd><?=e(($u['experience']??null)?:'—')?></dd></dl></div>
<div class="card"><div class="section-title"><h2>UAE Documents & Salary</h2></div><dl class="kv">
<dt>Emirates ID</dt><dd><?=e(($u['emirates_id']??null)?:'Not entered')?></dd>
<dt>Passport</dt><dd><?=e(($u['passport_no']??null)?:'Not entered')?> · <?=dFmt($u['passport_expiry']??null)?> <?=expiryBadge($u['passport_expiry']??null)?></dd>
<dt>Visa</dt><dd><?=e(($u['visa_no']??null)?:'Not entered')?> · <?=dFmt($u['visa_expiry']??null)?> <?=expiryBadge($u['visa_expiry']??null)?></dd>
<dt>Labour card</dt><dd><?=e(($u['labour_card_no']??null)?:'Not entered')?> · <?=dFmt($u['labour_card_expiry']??null)?> <?=expiryBadge($u['labour_card_expiry']??null)?></dd>
<dt>Salary (gross)</dt><dd><?=e(money($salStruct['gross']))?> <small class="muted">Basic <?=e(money($salStruct['basic']))?> + Housing <?=e(money($salStruct['housing']))?> + Transport <?=e(money($salStruct['transport']))?> + Other <?=e(money($salStruct['other']))?></small></dd><dt>Bank / IBAN</dt><dd><?=e(($u['bank_name']??null)?:'—')?> · <?=e(($u['iban']??null)?:'IBAN not entered')?></dd>
<dt>Biometric PIN</dt><dd><?=e(($u['biometric_pin']??null)?:'Not set')?></dd></dl></div>
</section>
<section class="grid grid-2">
<div class="card"><div class="section-title"><h2>Documents</h2></div>
<?php if(!$docs) echo emptyState('No documents uploaded'); foreach($docs as $d):?><div class="list-row"><span class="grow"><strong><?=e(($d['type_name']??null)?:'Document')?></strong><br><small class="muted">Expiry <?=dFmt($d['expiry_date']??null)?></small></span><?=expiryBadge($d['expiry_date']??null)?></div><?php endforeach;?></div>
<div class="card"><div class="section-title"><h2>Recent Leave</h2></div>
<?php if(!$leave) echo emptyState('No leave requests'); foreach($leave as $l):?><div class="list-row"><span class="grow"><strong><?=e(($l['type_name']??null)?:'Leave')?></strong><br><small class="muted"><?=dFmt($l['start_date']??null)?> – <?=dFmt($l['end_date']??null)?> · <?=e(leaveRequestDaysFmt($l))?> days</small></span><?=statusBadge($l['status']??null)?></div><?php endforeach;?></div>
</section>
<section class="grid grid-2">
<div class="card"><div class="section-title"><h2>Recent Attendance</h2></div>
<?php if(!$att) echo emptyState('No attendance records'); foreach($att as $a):?><div class="list-row"><span class="grow"><strong><?=dFmt(rowFirst($a,['attendance_date','date','att_date','work_date']))?></strong><br><small class="muted"><?=e(rowFirst($a,['check_in','clock_in','in_time','time_in'],'—'))?> – <?=e(rowFirst($a,['check_out','clock_out','out_time','time_out'],'—'))?></small></span><?=statusBadge($a['status']??null)?></div><?php endforeach;?></div>
<div class="card"><div class="section-title"><h2>Salary & Increment History</h2></div>
<?php if(!$history) echo emptyState('No salary history recorded'); foreach(array_slice($history,0,10) as $h):$inc=(float)($h['increment_amount']??0);?><div class="list-row"><span class="grow"><strong><?=e(money($h['gross_salary']??0))?></strong> <?=$inc!=0?badge(($inc>0?'+':'').money($inc).' ('.($h['increment_percent']??0).'%)',$inc>0?'green':'red'):''?><br><small class="muted"><?=dFmt($h['effective_date']??null)?> · <?=e(ucfirst(str_replace('_',' ',(string)($h['change_type']??'record'))))?> <?=e($h['reason']??'')?></small></span></div><?php endforeach;?></div>
</section>
<section class="grid grid-2">
<div class="card"><div class="section-title"><h2>Transfer & Position History</h2></div>
<?php if(!$transfers) echo emptyState('No transfers recorded','Where they were, in which position — transfer/promotion history will appear here.'); foreach($transfers as $t):?><div class="list-row"><span class="grow"><strong><?=e(ucfirst((string)($t['change_type']??'transfer')))?> — <?=dFmt($t['effective_date']??null)?></strong><br><small class="muted"><?=e(($t['from_branch']??null)?:'—')?> / <?=e(($t['from_department']??null)?:'—')?> / <?=e(($t['from_designation']??null)?:'—')?> → <strong><?=e(($t['to_branch']??null)?:'—')?> / <?=e(($t['to_department']??null)?:'—')?> / <?=e(($t['to_designation']??null)?:'—')?></strong></small></span></div><?php endforeach;?></div>
<div class="card"><div class="section-title"><h2>Assets Given / Clearance</h2></div>
<?php if(!$empAssets) echo emptyState('No assets assigned'); foreach($empAssets as $a):$ret=assetIsReturned($a);?><div class="list-row"><span class="grow"><strong><?=e(($a['asset_name']??null)?:($a['asset_name2']??'Asset'))?></strong><br><small class="muted">Issued <?=dFmt(assetAssignDate($a))?><?=$ret?' · Returned '.dFmt(assetReturnDate($a)):''?></small></span><?=badge($ret?'Returned':'With employee',$ret?'green':'amber')?></div><?php endforeach;?>
<p class="mt"><a class="btn btn-outline btn-sm" href="clearance.php?employee_id=<?=$id?>">Open Clearance Checklist</a></p></div>
</section>
<section class="card"><div class="section-title"><h2>Career Timeline</h2></div>
<?php if(!$timeline) echo emptyState('No timeline events yet'); foreach(array_slice($timeline,0,15) as $ev):?><div class="list-row"><span class="grow"><strong><?=e($ev['title'])?></strong><br><small class="muted"><?=e($ev['detail']??'')?></small></span><?=badge(dFmt($ev['date']),'indigo')?></div><?php endforeach;?>
<p class="mt"><a class="btn btn-primary btn-sm" href="lifecycle.php?employee_id=<?=$id?>">Full Lifecycle Report (Print)</a></p></section>
<?php layout_end(); ?>
