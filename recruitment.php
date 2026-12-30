<?php
require_once __DIR__.'/inc/portal.php'; requireStaff(); ensurePortalTables();
$JT=jobTable(); $hasJobs=tableExists($JT); $appTable=jobAppTable(); $hasApps=tableExists($appTable); $appOwner=pickCol($appTable,['employee_id','user_id','emp_id']); $appJob=pickCol($appTable,['job_id','posting_id']);
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck(); if(!isAdmin()){flash('error','Only HR/admin can manage recruitment.');redirect('recruitment.php');}
 if(post('action')==='add_job'&&$hasJobs){$dl=post('deadline')?:null; insertRaw($JT,fillRequired($JT,['company_id'=>$_SESSION['company_id']??1,'title'=>post('title'),'job_title'=>post('title'),'name'=>post('title'),'position'=>post('title'),'department'=>post('department'),'dept'=>post('department'),'location'=>post('location'),'description'=>post('description'),'requirements'=>post('requirements'),'salary_range'=>post('salary_range'),'salary'=>post('salary_range'),'employment_type'=>post('employment_type'),'type'=>post('employment_type'),'visibility'=>post('visibility','both'),'openings'=>max(1,(int)post('openings',1)),'status'=>post('status','open'),'application_deadline'=>$dl,'deadline'=>$dl,'closing_date'=>$dl,'close_date'=>$dl,'expiry_date'=>$dl,'end_date'=>$dl,'created_by'=>uid(),'created_at'=>gmdate('Y-m-d H:i:s')]));flash('success',in_array(post('visibility','both'),['both','external'],true)?'Job posting created and live on the public careers page (careers.php).':'Job posting created (internal only — not on the public careers page).');}
 if(post('action')==='job_status'&&$hasJobs){$upd=['status'=>post('status')];if(hasCol($JT,'visibility')&&in_array(post('visibility'),['internal','both','external'],true))$upd['visibility']=post('visibility');updateRaw($JT,(int)post('id'),$upd);flash('success','Job status updated.');}
 if(post('action')==='app_status'&&$hasApps){$n=setAppStatus($appTable,(int)post('id'),(string)post('status','pending'));flash($n?'success':'warning',$n?'Application status updated.':'Application status unchanged / not found.');}
 if(post('action')==='delete_job'&&$hasJobs){
  $jid=(int)post('id'); $job=q1("SELECT * FROM `$JT` WHERE id=?",[$jid]); if($job)$job['title']=jobTitle($job);
  if(!$job) flash('error','Job posting not found.');
  else{
   $appCount=0;
   if($hasApps && hasCol($appTable,$appJob)) $appCount=(int)qv("SELECT COUNT(*) FROM `$appTable` WHERE `$appJob`=?",[$jid]);
   if($appCount>0) flash('error','Cannot delete "'.($job['title']??'job').'": '.$appCount.' application(s) are linked. Close the job instead.');
   else{ x("DELETE FROM `$JT` WHERE id=?",[$jid]); logActivity('job_delete','Job posting deleted: '.($job['title']??$jid)); flash('success','Job posting deleted.'); }
  }
 }
 redirect('recruitment.php');}
$jobs=$hasJobs?q("SELECT j.*, ".jobDeadlineExpr($JT,'j')." AS _deadline FROM `$JT` j ORDER BY j.id DESC LIMIT 50"):[];
$apps=$hasApps?q("SELECT a.*,j.".pickCol($JT,['title','job_title','name','position'])." job_title,u.name emp_name,u.department emp_dept FROM `$appTable` a LEFT JOIN `$JT` j ON j.id=a.`$appJob` LEFT JOIN users u ON u.id=a.`$appOwner` ORDER BY a.id DESC LIMIT 50"):[];
$depts=q("SELECT name FROM departments ORDER BY name");
layout_start('Recruitment','recruitment.php','Job postings, internal portal applications, shortlist / reject / hire');
pageActions('<a class="btn btn-outline" href="careers.php" target="_blank" rel="noopener">Public Careers Page</a><a class="btn btn-outline" href="job_portal.php">Job Portal</a><a class="btn btn-primary" href="interviews.php">Interviews & Assessment</a>');
?>
<?php if(isAdmin()):?><section class="card"><div class="section-title"><h2>Create Job Posting</h2></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="add_job"><div class="form-grid">
<div class="field"><label>Job title</label><input name="title" required placeholder="ATM Support Engineer"></div>
<div class="field"><label>Department</label><select name="department"><option value="">Select</option><?php foreach($depts as $d):?><option class="no-translate" translate="no"><?=e($d['name']??null)?></option><?php endforeach;?></select></div>
<div class="field"><label>Location</label><input name="location" placeholder="Abu Dhabi, UAE"></div>
<div class="field"><label>Employment type</label><select name="employment_type"><option>Full-time</option><option>Part-time</option><option>Contract</option></select></div>
<div class="field"><label>Salary range</label><input name="salary_range" placeholder="AED 5,000 – 7,000"></div>
<div class="field"><label>Visibility</label><select name="visibility"><option value="both" selected>Internal + Public careers page</option><option value="external">Public careers page only</option><option value="internal">Internal only (not public)</option></select><small class="muted">Public jobs appear on careers.php (linked from the login page) while open and before the deadline.</small></div>
<div class="field"><label>Openings</label><input type="number" name="openings" value="1" min="1"></div>
<div class="field"><label>Application deadline</label><input type="date" name="deadline"></div>
<div class="field span2"><label>Description</label><textarea name="description"></textarea></div>
<div class="field span2"><label>Requirements</label><textarea name="requirements"></textarea></div></div>
<button class="btn btn-primary" type="submit">Publish Job</button></form></section><?php endif;?>
<section class="grid grid-2">
<?php if(!$jobs)echo '<div class="card">'.emptyState('No job postings yet').'</div>';?>
<?php foreach($jobs as $j):?><article class="card card-hover"><div class="flex between"><h2><?=e(jobTitle($j))?></h2><?=statusBadge($j['status']??'open')?></div>
<p class="muted"><?=e($j['department']??'')?> · <?=e($j['location']??'')?> · <?=e($j['employment_type']??'')?> · <?=badge(ucfirst((string)($j['visibility']??'internal')),'indigo')?></p>
<p><?=e(substr($j['description']??'',0,220))?></p><p class="small muted"><?=e($j['salary_range']??'')?> <?=jobDeadline($j)?'· Deadline '.dFmt(jobDeadline($j)):''?></p>
<?php if(isAdmin()):?><form method="post" class="flex"><?=csrfField()?><input type="hidden" name="action" value="job_status"><input type="hidden" name="id" value="<?=(int)$j['id']?>">
<select name="status" style="width:auto"><?=statusSelect(['open','closed','draft'],$j['status']??'open')?></select><select name="visibility" style="width:auto"><?php foreach(['both'=>'Internal + Public','external'=>'Public only','internal'=>'Internal only'] as $vv=>$vl):?><option value="<?=$vv?>"<?=strtolower((string)($j['visibility']??'internal'))===$vv?' selected':''?>><?=$vl?></option><?php endforeach;?></select><button class="btn btn-outline btn-sm" type="submit">Update</button><?php if(in_array(strtolower((string)($j['visibility']??'')),['both','external','public'],true)&&strtolower((string)($j['status']??'open'))==='open'):?> <a class="btn btn-outline btn-sm" href="careers.php?job=<?=(int)$j['id']?>" target="_blank" rel="noopener">View on Careers</a><?php endif;?></form>
<form method="post" style="display:inline"><?=csrfField()?><input type="hidden" name="action" value="delete_job"><input type="hidden" name="id" value="<?=(int)$j['id']?>"><button class="btn btn-outline btn-sm" style="color:var(--red)" type="submit" data-confirm="Delete job posting &quot;<?=e($j['title']??'')?>&quot;? This cannot be undone.">Delete</button></form><?php endif;?></article><?php endforeach;?>
</section>
<section class="card"><div class="section-title"><h2>Applications</h2></div><div class="table-wrap"><table>
<thead><tr><th>Candidate</th><th>Job</th><th>Email / Phone</th><th>Status</th><th class="right">Update</th></tr></thead><tbody>
<?php if(!$apps):?><tr><td colspan="5"><?=emptyState('No applications yet')?></td></tr><?php endif;?>
<?php foreach($apps as $a):?><tr><td><strong><?=nt($a['emp_name']??$a['name']??$a['candidate_name']??$a['full_name']??'Candidate')?></strong><?=!empty($a['employee_id'])?' '.badge('Internal · '.($a['emp_dept']??''),'teal'==='teal'?'indigo':'indigo'):''?><?php if(!empty($a['cover_letter'])):?><br><small class="muted"><?=e(substr((string)$a['cover_letter'],0,140))?></small><?php endif;?></td><td><?=e($a['job_title']??'—')?></td>
<td><?=e($a['email']??'')?><br><small class="muted"><?=e($a['phone']??'')?></small><?php if(!empty($a['resume_path'])||!empty($a['cv_path'])):?><br><a href="download.php?cv=<?=(int)$a['id']?>">Download CV</a><?php endif;?></td><td><?=statusBadge(appStatusOf($a))?></td>
<td class="right"><?php if(isAdmin()):?><form method="post" class="flex" style="justify-content:flex-end"><?=csrfField()?><input type="hidden" name="action" value="app_status"><input type="hidden" name="id" value="<?=(int)$a['id']?>">
<select name="status" style="width:auto"><?=statusSelect(['pending','shortlisted','interview','selected','hired','rejected','withdrawn'],appStatusOf($a))?></select><button class="btn btn-outline btn-sm" type="submit">Save</button></form><?php endif;?></td></tr><?php endforeach;?>
</tbody></table></div></section>
<?php layout_end(); ?>
