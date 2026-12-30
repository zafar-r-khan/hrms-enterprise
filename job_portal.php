<?php
require_once __DIR__.'/inc/portal.php'; requireLogin(); ensurePortalTables();
$me=currentUser(); $JT=jobTable(); $AT=jobAppTable(); $appOwner=pickCol($AT,['employee_id','user_id','emp_id','staff_id']); $appJob=pickCol($AT,['job_id','posting_id','job_posting_id']);
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 if(post('action')==='apply'){
  $jid=(int)post('job_id');
  $job=q1("SELECT *, ".jobDeadlineExpr($JT,'j')." AS _deadline FROM `$JT` j WHERE j.id=? AND ".jobOpenWhere($JT,'j'),[$jid]);
  if(!$job) flash('error','This job is no longer open.');
  elseif(($dup=q1("SELECT * FROM `$AT` WHERE `$appJob`=? AND `$appOwner`=? ORDER BY id DESC",[$jid,uid()])) && !in_array(appStatusOf($dup),['withdrawn','rejected'],true))
      flash('error','You have already applied for this job.');
  else{
      insertRaw($AT,fillRequired($AT,['job_id'=>$jid,'posting_id'=>$jid,'employee_id'=>uid(),'user_id'=>uid(),'emp_id'=>uid(),
        'name'=>$me['name']??displayName(),'candidate_name'=>$me['name']??displayName(),
        'email'=>$me['email']??($_SESSION['user_email']??''),'phone'=>$me['phone']??'',
        'cover_letter'=>post('cover_letter'),'source'=>'internal',...appStatusData($AT,'pending'),
        'applied_at'=>gmdate('Y-m-d H:i:s'),'created_at'=>gmdate('Y-m-d H:i:s')]));
      logActivity('job_apply_internal','Internal application: '.($job['title']??$jid));
      flash('success','Application submitted. HR will review and update the status here.');
  }
 }
 if(post('action')==='withdraw'){
  $app=q1("SELECT * FROM `$AT` WHERE id=? AND `$appOwner`=?",[(int)post('id'),uid()]);
  if(!$app) flash('error','Application not found.');
  elseif(!in_array(appStatusOf($app),['pending','shortlisted','applied','new','interview'],true))
      flash('warning','This application can no longer be withdrawn (status: '.appStatusOf($app).').');
  else{ $n=setAppStatus($AT,(int)post('id'),'withdrawn',uid(),$appOwner);
      flash($n?'success':'warning',$n?'Application withdrawn.':'Application status unchanged.'); }
 }
 redirect('job_portal.php');}
$vis=hasCol($JT,'visibility')?"AND COALESCE(j.visibility,'internal') IN ('internal','both','')":'';
$dl=jobDeadlineExpr($JT,'j');
$jobs=q("SELECT j.*, $dl AS _deadline,
  (SELECT COUNT(*) FROM `$AT` a WHERE a.`$appJob`=j.id AND a.`$appOwner`=?) my_apps,
  (SELECT COUNT(*) FROM `$AT` a WHERE a.`$appJob`=j.id) total_apps
  FROM `$JT` j WHERE ".jobOpenWhere($JT,'j')." $vis
  AND ($dl IS NULL OR $dl='0000-00-00' OR $dl>=CURDATE())
  ORDER BY j.id DESC LIMIT 50",[uid()]);
$mine=q("SELECT a.*,j.".pickCol($JT,['title','job_title','name','position'])." job_title,".(hasCol($JT,'department')?'j.department':'NULL AS department').",".(hasCol($JT,'location')?'j.location':'NULL AS location')." FROM `$AT` a
  JOIN `$JT` j ON j.id=a.`$appJob` WHERE a.`$appOwner`=? ORDER BY a.id DESC LIMIT 30",[uid()]);
layout_start('Internal Job Portal','job_portal.php','Jobs posted by HR — employees can apply here');
if(isAdmin()) pageActions('<a class="btn btn-primary" href="recruitment.php">Post / Manage Jobs (HR)</a>');
?>
<section class="grid grid-2">
<?php if(!$jobs)echo '<div class="card">'.emptyState('No open internal jobs','When HR posts a job, it will appear here.').'</div>';?>
<?php foreach($jobs as $j):?><article class="card card-hover">
<div class="flex between"><h2><?=e(jobTitle($j))?></h2><?=statusBadge($j['status']??'open')?></div>
<p class="muted"><?=e(rowFirst($j,['department','dept'],'')??'')?> · <?=e($j['location']??'')?> · <?=e(rowFirst($j,['employment_type','type'],'Full-time')??'Full-time')?>
<?=!empty($j['openings'])?' · '.(int)$j['openings'].' opening(s)':''?></p>
<p><?=nl2br(e($j['description']??''))?></p>
<?php if(!empty($j['requirements'])):?><p><strong>Requirements</strong><br><?=nl2br(e($j['requirements']))?></p><?php endif;?>
<p class="small muted"><?=e($j['salary_range']??'')?> <?=jobDeadline($j)?'· Apply by '.dFmt(jobDeadline($j)):''?> · <?=(int)$j['total_apps']?> application(s)</p>
<?php if($j['my_apps']):?><?=badge('Applied ✓','green')?>
<?php else:?><form method="post"><?=csrfField()?><input type="hidden" name="action" value="apply"><input type="hidden" name="job_id" value="<?=(int)$j['id']?>">
<div class="field"><label>Cover letter / why are you applying? (optional)</label><textarea name="cover_letter" placeholder="Write about your experience and interest..."></textarea></div>
<button class="btn btn-primary" type="submit">Apply Internally</button></form><?php endif;?>
</article><?php endforeach;?>
</section>
<section class="card"><div class="section-title"><h2>My Applications</h2></div><div class="table-wrap"><table>
<thead><tr><th>Job</th><th>Department</th><th>Applied</th><th>Status</th><th class="right">Action</th></tr></thead><tbody>
<?php if(!$mine):?><tr><td colspan="5"><?=emptyState('No applications yet')?></td></tr><?php endif;?>
<?php foreach($mine as $a):?><tr><td><strong><?=e($a['job_title']??null)?></strong></td><td><?=e($a['department']??'—')?></td>
<td><?=e(dtFmt($a['applied_at']??$a['created_at']??null))?></td><td><?=statusBadge(appStatusOf($a))?></td>
<td class="right"><?php if(in_array(appStatusOf($a),['pending','shortlisted','applied','new','interview'],true)):?>
<form method="post" style="display:inline"><?=csrfField()?><input type="hidden" name="action" value="withdraw"><input type="hidden" name="id" value="<?=(int)$a['id']?>">
<button class="btn btn-outline btn-sm" data-confirm="Withdraw this application?" type="submit">Withdraw</button></form><?php endif;?></td></tr><?php endforeach;?>
</tbody></table></div></section>
<?php layout_end(); ?>
