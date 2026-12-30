<?php
require_once __DIR__.'/inc/portal.php'; requireStaff(); ensurePortalTables(); $JT=jobTable(); $AT=jobAppTable(); $appJob=pickCol($AT,['job_id','posting_id']);
if(!isAdmin()){ flash('error','Only HR/admin can manage interviews.'); redirect('dashboard.php'); }
$jobs=q("SELECT id,".pickCol($JT,['title','job_title','name','position'])." AS title,".(hasCol($JT,'department')?'department':"NULL AS department")." FROM `$JT` ORDER BY id DESC LIMIT 50");
$apps=q("SELECT a.*,j.".pickCol($JT,['title','job_title','name','position'])." job_title FROM `$AT` a LEFT JOIN `$JT` j ON j.id=a.`$appJob`
  ORDER BY a.id DESC LIMIT 100");
// Filter in PHP: a legacy status enum may not store 'withdrawn' (override
// in v2_settings), so SQL on a.status alone would still list withdrawn apps.
$apps=array_values(array_filter($apps,fn($a)=>!in_array(appStatusOf($a),['withdrawn','rejected','hired'],true)));
$assessments=q("SELECT a.*,(SELECT COUNT(*) FROM v2_assessment_questions qq WHERE qq.assessment_id=a.id) qcount
  FROM v2_assessments a ORDER BY a.id DESC LIMIT 50");
function assessLink(string $code): string {
  $scheme=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'https':'http';
  $dir=rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME']??'/')),'/');
  return $scheme.'://'.($_SERVER['HTTP_HOST']??'').$dir.'/assessment.php?code='.urlencode($code);
}
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck(); $act=post('action');
 try{
 if($act==='schedule'){
  $appId=(int)post('application_id')?:null; $app=$appId?q1("SELECT a.*,j.".pickCol($JT,['title','job_title','name','position'])." job_title FROM `$AT` a LEFT JOIN `$JT` j ON j.id=a.`$appJob` WHERE a.id=?",[$appId]):null;
  $name=trim((string)post('candidate_name'))?:($app['name']??$app['candidate_name']??'');
  if($name==='') throw new RuntimeException('Select a candidate name or application.');
  $iid=insertRaw('v2_interviews',['company_id'=>$_SESSION['company_id']??1,'application_id'=>$appId,
   'job_id'=>(int)post('job_id')?:($app['job_id']??null),'candidate_name'=>$name,
   'candidate_email'=>post('candidate_email')?:($app['email']??null),'candidate_phone'=>post('candidate_phone')?:($app['phone']??null),
   'scheduled_at'=>str_replace('T',' ',(string)post('scheduled_at'))?:null,'mode'=>post('mode','in_person'),
   'location'=>post('location'),'interviewer_id'=>(int)post('interviewer_id')?:null,
   'interviewer_name'=>post('interviewer_name'),'status'=>'scheduled','created_by'=>uid(),
   'created_at'=>gmdate('Y-m-d H:i:s')]);
  if($appId) updateRaw($AT,$appId,['status'=>'interview']);
  logActivity('interview_schedule','Interview scheduled: '.$name);
  flash('success','Interview scheduled for '.$name.'.');
 }
 if($act==='add_assessment'){
  insertRaw('v2_assessments',['company_id'=>$_SESSION['company_id']??1,'job_id'=>(int)post('job_id')?:null,
   'title'=>post('title'),'description'=>post('description'),'pass_percent'=>max(1,min(100,(int)post('pass_percent',60))),
   'status'=>'open','created_by'=>uid(),'created_at'=>gmdate('Y-m-d H:i:s')]);
  flash('success','Assessment test created. Now add questions.');
 }
 if($act==='add_aquestion'){
  insertRaw('v2_assessment_questions',['assessment_id'=>(int)post('assessment_id'),'question'=>post('question'),
   'option_a'=>post('option_a'),'option_b'=>post('option_b'),'option_c'=>post('option_c')?:null,'option_d'=>post('option_d')?:null,
   'correct_option'=>strtolower((string)post('correct_option','a')),'marks'=>max(1,(int)post('marks',1)),
   'created_at'=>gmdate('Y-m-d H:i:s')]);
  flash('success','Assessment question added.');
 }
 if($act==='invite'){
  $appId=(int)post('application_id')?:null; $app=$appId?q1("SELECT * FROM job_applications WHERE id=?",[$appId]):null;
  $name=trim((string)post('candidate_name'))?:($app['name']??$app['candidate_name']??'');
  if($name==='') throw new RuntimeException('Select a candidate name or application.');
  $code=strtoupper(bin2hex(random_bytes(5))); // 10-char guest code
  $invId=insertRaw('v2_assessment_invites',['assessment_id'=>(int)post('assessment_id'),'application_id'=>$appId,
   'candidate_name'=>$name,'candidate_email'=>post('candidate_email')?:($app['email']??null),
   'candidate_phone'=>post('candidate_phone')?:($app['phone']??null),'code'=>$code,'status'=>'invited',
   'expires_at'=>post('expires_at')?:date('Y-m-d',strtotime('+14 days')),'created_by'=>uid(),
   'created_at'=>gmdate('Y-m-d H:i:s')]);
  if((int)post('interview_id')) updateRaw('v2_interviews',(int)post('interview_id'),['assessment_invite_id'=>$invId]);
  $_SESSION['assess_link']=assessLink($code); $_SESSION['assess_code']=$code; $_SESSION['assess_name']=$name;
  logActivity('assessment_invite','Assessment invite: '.$name);
  flash('success','Assessment invite ready for '.$name.'. The link/code is shown below — send it to the candidate.');
 }
 if($act==='evaluate'){
  $scores=[max(0,min(10,(int)post('score_communication'))),max(0,min(10,(int)post('score_technical'))),
           max(0,min(10,(int)post('score_experience'))),max(0,min(10,(int)post('score_attitude')))];
  $overall=round(array_sum($scores)/4,2); $rec=post('recommendation','hold');
  $iv=q1("SELECT * FROM v2_interviews WHERE id=?",[(int)post('id')]);
  updateRaw('v2_interviews',(int)post('id'),['score_communication'=>$scores[0],'score_technical'=>$scores[1],
   'score_experience'=>$scores[2],'score_attitude'=>$scores[3],'overall_score'=>$overall,'recommendation'=>$rec,
   'evaluation_notes'=>post('evaluation_notes'),'status'=>'completed','evaluated_by'=>uid(),
   'evaluated_at'=>gmdate('Y-m-d H:i:s')]);
  if($iv&&$iv['application_id']){
    $st=$rec==='hire'?'selected':($rec==='reject'?'rejected':'interview');
    updateRaw($AT,(int)$iv['application_id'],['status'=>$st]);
  }
  flash('success','Evaluation saved. Overall '.$overall.'/10 — recommendation: '.ucfirst($rec).'.');
 }
 if($act==='result'){
  $iv=q1("SELECT * FROM v2_interviews WHERE id=?",[(int)post('id')]); $rec=post('recommendation');
  updateRaw('v2_interviews',(int)post('id'),['recommendation'=>$rec,'status'=>'completed','evaluated_by'=>uid(),'evaluated_at'=>gmdate('Y-m-d H:i:s')]);
  if($iv&&$iv['application_id']) updateRaw($AT,(int)$iv['application_id'],
    ['status'=>$rec==='hire'?'selected':($rec==='reject'?'rejected':'interview')]);
  flash('success','Result saved: '.ucfirst($rec).'.');
 }
 if($act==='convert'){
  $iv=q1("SELECT i.*,j.".pickCol($JT,['title','job_title','name','position'])." job_title,".(hasCol($JT,'department')?'j.department':'NULL')." job_dept FROM v2_interviews i LEFT JOIN `$JT` j ON j.id=i.job_id WHERE i.id=?",[(int)post('id')]);
  if(!$iv) throw new RuntimeException('Interview not found.');
  $email=trim((string)($iv['candidate_email']??''));
  if($email===''||!filter_var($email,FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Candidate email is invalid — enter an email before converting.');
  if(q1("SELECT id FROM users WHERE email=?",[$email])) throw new RuntimeException('An employee with this email already exists.');
  $temp='Emp@'.random_int(1000,9999);
  $newId=insertRaw('users',['company_id'=>$_SESSION['company_id']??1,'name'=>$iv['candidate_name'],'email'=>$email,
    'phone'=>$iv['candidate_phone']??null,'password'=>password_hash($temp,PASSWORD_BCRYPT),'role'=>'employee',
    'department'=>$iv['job_dept']??null,'designation'=>$iv['job_title']??null,'status'=>'active',
    'join_date'=>date('Y-m-d'),'date_of_joining'=>date('Y-m-d'),'created_at'=>gmdate('Y-m-d H:i:s')]);
  if($iv['application_id']) updateRaw($AT,(int)$iv['application_id'],['status'=>'hired','employee_id'=>$newId]);
  updateRaw('v2_interviews',(int)$iv['id'],['recommendation'=>'hire','status'=>'completed']);
  logActivity('candidate_convert','Converted to employee: '.$iv['candidate_name'].' (#'.$newId.')');
  $_SESSION['convert_info']=['name'=>$iv['candidate_name'],'email'=>$email,'temp'=>$temp,'id'=>$newId];
  flash('success','Employee created: '.$iv['candidate_name'].'. Complete the documents via onboarding compliance.');
 }
 if($act==='delete_interview'){ x("DELETE FROM v2_interviews WHERE id=?",[(int)post('id')]); flash('success','Interview deleted.'); }
 }catch(Throwable $e){ flash('error',$e->getMessage()); }
 redirect('interviews.php');}
$interviews=q("SELECT i.*,j.".pickCol($JT,['title','job_title','name','position'])." job_title,inv.code assess_code,inv.status assess_status,inv.percent assess_percent,inv.passed assess_passed
  FROM v2_interviews i LEFT JOIN `$JT` j ON j.id=i.job_id
  LEFT JOIN v2_assessment_invites inv ON inv.id=i.assessment_invite_id ORDER BY i.scheduled_at DESC,i.id DESC LIMIT 50");
$invites=q("SELECT inv.*,a.title assess_title FROM v2_assessment_invites inv JOIN v2_assessments a ON a.id=inv.assessment_id ORDER BY inv.id DESC LIMIT 30");
layout_start('Interviews & Assessment','interviews.php','Interview schedule, candidate test link/code, scorecard, hire/reject, convert to employee');
?>
<?php if(!empty($_SESSION['assess_link'])):?><section class="card" style="border-left:5px solid var(--teal)">
<h2>🔗 Assessment Link Ready — <?=e($_SESSION['assess_name']??'')?></h2>
<p>Send this link or code to the candidate (no login needed):</p>
<p><input readonly value="<?=e($_SESSION['assess_link'])?>" onclick="this.select()" style="width:100%"></p>
<p>Code: <strong style="font-size:20px;letter-spacing:.15em"><?=e($_SESSION['assess_code'])?></strong></p></section>
<?php unset($_SESSION['assess_link'],$_SESSION['assess_code'],$_SESSION['assess_name']); endif;?>
<?php if(!empty($_SESSION['convert_info'])): $ci=$_SESSION['convert_info']; unset($_SESSION['convert_info']);?>
<section class="card" style="border-left:5px solid #16a34a"><h2>🎉 Employee Created — <?=nt($ci['name'])?></h2>
<p>Login email: <strong><?=e($ci['email'])?></strong> · Temporary password: <strong><?=e($ci['temp'])?></strong>
(employee ko bata kar pehle login par change karwao)</p>
<a class="btn btn-primary btn-sm" href="compliance.php">Onboarding Compliance</a>
<a class="btn btn-outline btn-sm" href="employee.php?id=<?=(int)$ci['id']?>">Employee Profile</a></section><?php endif;?>

<section class="grid grid-2">
<div class="card"><div class="section-title"><h2>📅 Schedule Interview</h2></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="schedule"><div class="form-grid">
<div class="field span2"><label>Application (optional)</label><select name="application_id"><option value="">— Manual candidate —</option>
<?php foreach($apps as $a):?><option value="<?=(int)$a['id']?>"><?=e($a['name']??$a['candidate_name']??'Candidate')?> · <?=e($a['job_title']??'')?> (<?=e($a['status'])?>)</option><?php endforeach;?></select></div>
<div class="field"><label>Candidate name</label><input name="candidate_name"></div>
<div class="field"><label>Job</label><select name="job_id"><option value="">Select job</option>
<?php foreach($jobs as $j):?><option value="<?=(int)$j['id']?>"><?=e($j['title'])?></option><?php endforeach;?></select></div>
<div class="field"><label>Email</label><input type="email" name="candidate_email"></div>
<div class="field"><label>Phone</label><input name="candidate_phone"></div>
<div class="field"><label>Date & time</label><input type="datetime-local" name="scheduled_at"></div>
<div class="field"><label>Mode</label><select name="mode"><option value="in_person">In person</option><option value="phone">Phone</option><option value="video">Video call</option></select></div>
<div class="field"><label>Location / meeting link</label><input name="location"></div>
<div class="field"><label>Interviewer name</label><input name="interviewer_name"></div></div>
<button class="btn btn-primary" type="submit">Schedule Interview</button></form></div>

<div class="card"><div class="section-title"><h2>🧪 Candidate Assessment Test</h2></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="add_assessment"><div class="form-grid">
<div class="field"><label>Test title</label><input name="title" required placeholder="ATM Technician Assessment"></div>
<div class="field"><label>Job (optional)</label><select name="job_id"><option value="">Select job</option>
<?php foreach($jobs as $j):?><option value="<?=(int)$j['id']?>"><?=e($j['title'])?></option><?php endforeach;?></select></div>
<div class="field"><label>Pass %</label><input type="number" name="pass_percent" value="60" min="1" max="100"></div>
<div class="field span2"><label>Description</label><textarea name="description"></textarea></div></div>
<button class="btn btn-primary" type="submit">Create Assessment</button></form>
<hr style="border:0;border-top:1px solid var(--border);margin:18px 0">
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="add_aquestion"><div class="form-grid">
<div class="field span2"><label>Assessment</label><select name="assessment_id" required><option value="">Select test</option>
<?php foreach($assessments as $a):?><option value="<?=(int)$a['id']?>"><?=e($a['title'])?> (<?=e($a['qcount'])?> Q)</option><?php endforeach;?></select></div>
<div class="field span2"><label>Question</label><textarea name="question" required></textarea></div>
<div class="field"><label>Option A</label><input name="option_a" required></div>
<div class="field"><label>Option B</label><input name="option_b" required></div>
<div class="field"><label>Option C</label><input name="option_c"></div>
<div class="field"><label>Option D</label><input name="option_d"></div>
<div class="field"><label>Correct</label><select name="correct_option"><option value="a">A</option><option value="b">B</option><option value="c">C</option><option value="d">D</option></select></div>
<div class="field"><label>Marks</label><input type="number" name="marks" value="1" min="1"></div></div>
<button class="btn btn-outline" type="submit">Add Question</button></form>
<hr style="border:0;border-top:1px solid var(--border);margin:18px 0">
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="invite"><div class="form-grid">
<div class="field span2"><label>Send test to candidate — Assessment</label><select name="assessment_id" required><option value="">Select test</option>
<?php foreach($assessments as $a):?><option value="<?=(int)$a['id']?>"><?=e($a['title'])?> (<?=e($a['qcount'])?> Q)</option><?php endforeach;?></select></div>
<div class="field span2"><label>Application (optional)</label><select name="application_id"><option value="">— Manual candidate —</option>
<?php foreach($apps as $a):?><option value="<?=(int)$a['id']?>"><?=e($a['name']??$a['candidate_name']??'Candidate')?> · <?=e($a['job_title']??'')?></option><?php endforeach;?></select></div>
<div class="field"><label>Candidate name</label><input name="candidate_name"></div>
<div class="field"><label>Email</label><input type="email" name="candidate_email"></div>
<div class="field"><label>Phone</label><input name="candidate_phone"></div>
<div class="field"><label>Link expiry</label><input type="date" name="expires_at" value="<?=date('Y-m-d',strtotime('+14 days'))?>"></div></div>
<button class="btn btn-primary" type="submit">Generate Test Link / Code</button></form></div>
</section>

<section class="card"><div class="section-title"><h2>Interviews & Scorecards</h2></div>
<?php if(!$interviews)echo emptyState('No interviews scheduled yet');?>
<?php foreach($interviews as $iv):?><article class="card card-hover" style="margin-bottom:14px">
<div class="flex between"><h3 style="margin:0"><?=nt($iv['candidate_name'])?></h3>
<span><?=statusBadge($iv['status'])?> <?php if($iv['recommendation'])echo badge(ucfirst($iv['recommendation']),$iv['recommendation']==='hire'?'green':($iv['recommendation']==='reject'?'red':'amber'));?></span></div>
<p class="muted small"><?=e($iv['job_title']??'—')?> · <?=e($iv['scheduled_at']?dtFmt(str_replace(' ','T',(string)$iv['scheduled_at'])):'Time not set')?>
· <?=e(ucwords(str_replace('_',' ',(string)$iv['mode'])))?> <?=e($iv['location']??'')?>
<?=!empty($iv['interviewer_name'])?'· Interviewer: '.e($iv['interviewer_name']):''?></p>
<p class="small"><?=e($iv['candidate_email']??'')?> <?=e($iv['candidate_phone']??'')?>
<?php if($iv['assess_code']):?> · Assessment: <?=e($iv['assess_status'])?>
<?= $iv['assess_percent']!==null?' · '.e($iv['assess_percent']).'% '.($iv['assess_passed']?'PASS':'FAIL'):''?> · Code <?=e($iv['assess_code'])?><?php endif;?>
<?php if($iv['overall_score']!==null):?> · <strong>Scorecard <?=e($iv['overall_score'])?>/10</strong><?php endif;?></p>
<?php if($iv['evaluation_notes']):?><p><?=nl2br(e($iv['evaluation_notes']))?></p><?php endif;?>
<details><summary style="cursor:pointer" class="muted">Interviewer Evaluation Scorecard (0–10)</summary>
<form method="post" class="mt"><?=csrfField()?><input type="hidden" name="action" value="evaluate"><input type="hidden" name="id" value="<?=(int)$iv['id']?>">
<div class="form-grid">
<div class="field"><label>Communication</label><input type="number" name="score_communication" min="0" max="10" value="<?=e($iv['score_communication']??5)?>"></div>
<div class="field"><label>Technical</label><input type="number" name="score_technical" min="0" max="10" value="<?=e($iv['score_technical']??5)?>"></div>
<div class="field"><label>Experience</label><input type="number" name="score_experience" min="0" max="10" value="<?=e($iv['score_experience']??5)?>"></div>
<div class="field"><label>Attitude</label><input type="number" name="score_attitude" min="0" max="10" value="<?=e($iv['score_attitude']??5)?>"></div>
<div class="field"><label>Recommendation</label><select name="recommendation">
<option value="hire"<?=$iv['recommendation']==='hire'?' selected':''?>>Hire</option>
<option value="hold"<?=$iv['recommendation']==='hold'?' selected':''?>>Hold</option>
<option value="reject"<?=$iv['recommendation']==='reject'?' selected':''?>>Reject</option></select></div>
<div class="field span2"><label>Notes</label><textarea name="evaluation_notes"><?=e($iv['evaluation_notes']??'')?></textarea></div></div>
<button class="btn btn-primary btn-sm" type="submit">Save Scorecard</button></form></details>
<div class="flex mt">
<form method="post" style="display:inline"><?=csrfField()?><input type="hidden" name="action" value="result"><input type="hidden" name="id" value="<?=(int)$iv['id']?>">
<input type="hidden" name="recommendation" value="hire"><button class="btn btn-primary btn-sm" type="submit">✓ Hire</button></form>
<form method="post" style="display:inline"><?=csrfField()?><input type="hidden" name="action" value="result"><input type="hidden" name="id" value="<?=(int)$iv['id']?>">
<input type="hidden" name="recommendation" value="reject"><button class="btn btn-outline btn-sm" style="color:var(--red)" data-confirm="Reject this candidate?" type="submit">Reject</button></form>
<form method="post" style="display:inline"><?=csrfField()?><input type="hidden" name="action" value="convert"><input type="hidden" name="id" value="<?=(int)$iv['id']?>">
<button class="btn btn-outline btn-sm" data-confirm="Convert the candidate to an employee and start onboarding?" type="submit">Convert to Employee → Onboarding</button></form>
<form method="post" style="display:inline"><?=csrfField()?><input type="hidden" name="action" value="delete_interview"><input type="hidden" name="id" value="<?=(int)$iv['id']?>">
<button class="btn btn-outline btn-sm" style="color:var(--red)" data-confirm="Delete interview?" type="submit">Delete</button></form>
</div></article><?php endforeach;?></section>

<section class="card"><div class="section-title"><h2>Assessment Invites & Results</h2></div>
<div class="table-wrap"><table><thead><tr><th>Candidate</th><th>Test</th><th>Code</th><th>Status</th><th>Score</th><th>Result</th><th>Expiry</th></tr></thead><tbody>
<?php if(!$invites):?><tr><td colspan="7"><?=emptyState('No assessment invites yet')?></td></tr><?php endif;?>
<?php foreach($invites as $inv):?><tr><td><strong><?=nt($inv['candidate_name'])?></strong><br><small class="muted"><?=e($inv['candidate_email']??'')?></small></td>
<td><?=e($inv['assess_title'])?></td><td><code><?=e($inv['code'])?></code></td><td><?=statusBadge($inv['status'])?></td>
<td><?= $inv['percent']!==null?e($inv['score']).'/'.e($inv['total_marks']).' · '.e($inv['percent']).'%':'—'?></td>
<td><?= $inv['passed']===null?'—':badge($inv['passed']?'PASS':'FAIL',$inv['passed']?'green':'red')?></td>
<td><?=dFmt($inv['expires_at'])?></td></tr><?php endforeach;?>
</tbody></table></div></section>
<?php layout_end(); ?>
