<?php
require_once __DIR__.'/inc/portal.php'; requireLogin(); ensurePortalTables();
$depts=q("SELECT name FROM departments ORDER BY name");
$programs=tableExists('training_programs')?q("SELECT * FROM training_programs ORDER BY id DESC LIMIT 50"):[];
$progTitle=function($id)use($programs){foreach($programs as $p)if((int)$p['id']===(int)$id)return $p['title']??$p['name']??'Training';return 'General';};

if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck(); $act=post('action');
 try{
 if($act==='add_material'&&isAdmin()){
  $type=post('material_type','file'); $file=null;$url=trim((string)post('url'));
  if($type==='file'){ $up=saveMaterialUpload('material_file'); if(!$up) throw new RuntimeException('Select a file (PDF/video/office).'); $file=$up; }
  if(($type==='link'||$type==='video')&&!filter_var($url,FILTER_VALIDATE_URL)) throw new RuntimeException('Valid URL daalo.');
  insertRaw('v2_training_materials',['company_id'=>$_SESSION['company_id']??1,'program_id'=>(int)post('program_id')?:null,
   'title'=>post('title'),'description'=>post('description'),'material_type'=>$type,
   'file_path'=>$file['path']??null,'file_name'=>$file['name']??null,'url'=>$url?:null,
   'audience'=>post('audience','all'),'department'=>post('audience')==='department'?post('department'):null,
   'uploaded_by'=>uid(),'created_at'=>gmdate('Y-m-d H:i:s')]);
  flash('success','Training material shared.');
 }
 if($act==='delete_material'&&isAdmin()){
  $m=q1("SELECT * FROM v2_training_materials WHERE id=?",[(int)post('id')]);
  if($m&&!empty($m['file_path'])){ $abs=webRootDir().'/'.ltrim(str_replace('..','',(string)$m['file_path']),'/'); if(is_file($abs)) @unlink($abs); }
  x("DELETE FROM v2_training_materials WHERE id=?",[(int)post('id')]); flash('success','Material deleted.');
 }
 if($act==='add_exam'&&isAdmin()){
  insertRaw('v2_exams',['company_id'=>$_SESSION['company_id']??1,'program_id'=>(int)post('program_id')?:null,
   'title'=>post('title'),'description'=>post('description'),'pass_percent'=>max(1,min(100,(int)post('pass_percent',60))),
   'duration_mins'=>max(1,(int)post('duration_mins',30)),'audience'=>post('audience','all'),
   'department'=>post('audience')==='department'?post('department'):null,'status'=>'open','created_by'=>uid(),
   'created_at'=>gmdate('Y-m-d H:i:s')]);
  flash('success','Exam created. Now add questions.');
 }
 if($act==='add_question'&&isAdmin()){
  insertRaw('v2_exam_questions',['exam_id'=>(int)post('exam_id'),'question'=>post('question'),
   'option_a'=>post('option_a'),'option_b'=>post('option_b'),'option_c'=>post('option_c')?:null,
   'option_d'=>post('option_d')?:null,'correct_option'=>strtolower((string)post('correct_option','a')),
   'marks'=>max(1,(int)post('marks',1)),'created_at'=>gmdate('Y-m-d H:i:s')]);
  flash('success','Question added.');
 }
 if($act==='delete_question'&&isAdmin()){ x("DELETE FROM v2_exam_questions WHERE id=?",[(int)post('id')]); flash('success','Question deleted.'); }
 if($act==='exam_status'&&isAdmin()){ updateRaw('v2_exams',(int)post('id'),['status'=>post('status')]); flash('success','Exam status updated.'); }
 if($act==='delete_exam'&&isAdmin()){
  $eid=(int)post('id');
  if((int)qv("SELECT COUNT(*) FROM v2_exam_attempts WHERE exam_id=?",[$eid])>0) flash('error','Attempts exist — the exam cannot be deleted, close it instead.');
  else{ x("DELETE FROM v2_exam_questions WHERE exam_id=?",[$eid]); x("DELETE FROM v2_exams WHERE id=?",[$eid]); flash('success','Exam deleted.'); }
 }
 if($act==='mark_attendance'&&isStaff()){
  $pid=(int)post('program_id'); $date=post('session_date',date('Y-m-d')); $present=array_map('intval',(array)($_POST['present']??[]));
  $list=array_map('intval',(array)($_POST['employees']??[])); $n=0;
  foreach($list as $emp){
   x("INSERT INTO v2_training_attendance (program_id,employee_id,session_date,status,marked_by,created_at)
      VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status),marked_by=VALUES(marked_by)",
     [$pid,$emp,$date,in_array($emp,$present,true)?'present':'absent',uid(),gmdate('Y-m-d H:i:s')]); $n++;
  }
  flash('success',"Training attendance saved for $n employee(s) on ".dFmt($date).".");
 }
 if($act==='checkin'){
  $pid=(int)post('program_id');
  x("INSERT INTO v2_training_attendance (program_id,employee_id,session_date,status,marked_by,created_at)
     VALUES (?,?,?,'present',?,?) ON DUPLICATE KEY UPDATE status='present'",
    [$pid,uid(),date('Y-m-d'),uid(),gmdate('Y-m-d H:i:s')]);
  flash('success','Training attendance marked present for today.');
 }
 if($act==='submit_exam'){
  $eid=(int)post('exam_id');
  $exam=q1("SELECT * FROM v2_exams WHERE id=? AND status='open'",[$eid]);
  if(!$exam||!portalCanSee($exam)) throw new RuntimeException('Exam is not available.');
  $qs=q("SELECT * FROM v2_exam_questions WHERE exam_id=? ORDER BY id",[$eid]);
  if(!$qs) throw new RuntimeException('This exam has no questions.');
  $answers=(array)($_POST['answers']??[]); $score=0;$total=0;$saved=[];
  foreach($qs as $qq){ $total+=(int)$qq['marks']; $given=strtolower((string)($answers[$qq['id']]??''));
    $saved[(string)$qq['id']]=$given; if($given===strtolower((string)$qq['correct_option'])) $score+=(int)$qq['marks']; }
  $pct=$total?round($score/$total*100,2):0; $passed=$pct>=(int)$exam['pass_percent']?1:0;
  $aid=insertRaw('v2_exam_attempts',['exam_id'=>$eid,'employee_id'=>uid(),'score'=>$score,'total_marks'=>$total,
    'percent'=>$pct,'passed'=>$passed,'answers'=>json_encode($saved),'attempted_at'=>gmdate('Y-m-d H:i:s'),
    'created_at'=>gmdate('Y-m-d H:i:s')]);
  if($passed) updateRaw('v2_exam_attempts',$aid,['certificate_no'=>certificateNo($aid)]);
  logActivity('exam_attempt','Exam '.($exam['title']??$eid).' score '.$score.'/'.$total.' ('.$pct.'%) '.($passed?'PASS':'FAIL'));
  redirect('training_exams.php?result='.$aid);
 }
 }catch(Throwable $e){ flash('error',$e->getMessage()); }
 redirect('training_exams.php'.(post('exam_id')?'?exam='.(int)post('exam_id'):''));
}

$materials=q("SELECT m.*,u.name uploader FROM v2_training_materials m LEFT JOIN users u ON u.id=m.uploaded_by
  WHERE ".portalAudienceWhere('m.')." ORDER BY m.id DESC LIMIT 50");
$exams=q("SELECT e.*,(SELECT COUNT(*) FROM v2_exam_questions qq WHERE qq.exam_id=e.id) qcount,
  (SELECT COUNT(*) FROM v2_exam_attempts a WHERE a.exam_id=e.id) attempts,
  (SELECT MAX(percent) FROM v2_exam_attempts a WHERE a.exam_id=e.id AND a.employee_id=?) my_best
  FROM v2_exams e WHERE ".portalAudienceWhere('e.')." ORDER BY e.id DESC LIMIT 50",[uid()]);
$myAttempts=q("SELECT a.*,e.title exam_title,e.pass_percent FROM v2_exam_attempts a JOIN v2_exams e ON e.id=a.exam_id
  WHERE a.employee_id=? ORDER BY a.id DESC LIMIT 20",[uid()]);
$takeExam=null;$takeQs=[];
if((int)get('take')){ $takeExam=q1("SELECT * FROM v2_exams WHERE id=? AND status='open'",[(int)get('take')]);
  if($takeExam&&portalCanSee($takeExam)) $takeQs=q("SELECT id,question,option_a,option_b,option_c,option_d,marks FROM v2_exam_questions WHERE exam_id=? ORDER BY id",[(int)$takeExam['id']]);
  else $takeExam=null; }
$result=null;
if((int)get('result')) $result=q1("SELECT a.*,e.title exam_title,e.pass_percent FROM v2_exam_attempts a JOIN v2_exams e ON e.id=a.exam_id WHERE a.id=? AND a.employee_id=?",[(int)get('result'),uid()]);
$attProgram=(int)get('program_id',($programs[0]['id']??0)); $attDate=get('session_date',date('Y-m-d'));
$attRows=[];$attMarked=[];
if(isStaff()){
  $enrolled=q("SELECT u.id,u.name,u.department FROM training_enrollments en JOIN users u ON u.id=en.employee_id WHERE en.program_id=? AND u.status='active' ORDER BY u.name",[$attProgram]);
  $attRows=$enrolled?:q("SELECT id,name,department FROM users WHERE role='employee' AND status='active' ORDER BY name LIMIT 300");
  foreach(q("SELECT employee_id,status FROM v2_training_attendance WHERE program_id=? AND session_date=?",[$attProgram,$attDate]) as $r) $attMarked[(int)$r['employee_id']]=$r['status'];
}
$attSummary=q("SELECT a.*,u.name emp FROM v2_training_attendance a JOIN users u ON u.id=a.employee_id ORDER BY a.session_date DESC,a.id DESC LIMIT 30");
layout_start('Training & Exams','training_exams.php','Training material, attendance, online exam, marks and certificate');
?>
<section class="card" id="training-attendance" style="border:2px solid var(--indigo)">
<div class="section-title"><h2>✅ Training Attendance — Mark Attendance</h2><?=badge('Attendance','green')?></div>
<p class="muted">Select a program (or General), select a date, tick present employees and save. Employees can also mark their own attendance for today.</p>
<form method="post" class="flex" style="flex-wrap:wrap;gap:8px"><?=csrfField()?>
<input type="hidden" name="action" value="checkin">
<select name="program_id" style="width:auto"><option value="0">General Training</option>
<?php foreach($programs as $p):?><option value="<?=(int)$p['id']?>"><?=e($p['title']??$p['name']??'Training')?></option><?php endforeach;?></select>
<button class="btn btn-primary" type="submit">Mark My Attendance (Today)</button></form>
<?php if(isStaff()):?>
<hr style="border:0;border-top:1px solid var(--border);margin:18px 0">
<form method="get" class="flex" style="flex-wrap:wrap;gap:8px">
<select name="program_id" style="width:auto"><option value="0"<?=$attProgram===0?' selected':''?>>General Training</option>
<?php foreach($programs as $p):?><option value="<?=(int)$p['id']?>"<?=$attProgram===(int)$p['id']?' selected':''?>><?=e($p['title']??$p['name']??'Training')?></option><?php endforeach;?></select>
<input type="date" name="session_date" value="<?=e($attDate)?>" style="width:auto">
<button class="btn btn-outline" type="submit">Load Attendance</button></form>
<form method="post" class="mt"><?=csrfField()?><input type="hidden" name="action" value="mark_attendance">
<input type="hidden" name="program_id" value="<?=$attProgram?>"><input type="hidden" name="session_date" value="<?=e($attDate)?>">
<div style="max-height:320px;overflow:auto;border:1px solid var(--border);border-radius:12px;padding:10px">
<?php if(!$attRows):?><p class="muted">No employees found.</p><?php endif;?>
<?php foreach($attRows as $r):?><label style="display:flex;gap:10px;align-items:center;padding:7px 6px;border-bottom:1px solid #eef1f8;cursor:pointer">
<input type="checkbox" name="present[]" value="<?=(int)$r['id']?>" style="width:auto" <?=($attMarked[(int)$r['id']]??'')==='present'?'checked':''?>>
<input type="hidden" name="employees[]" value="<?=(int)$r['id']?>">
<span class="grow"><strong><?=nt($r['name'])?></strong> <small class="muted"><?=e($r['department']??'')?></small></span>
<?=isset($attMarked[(int)$r['id']])?statusBadge($attMarked[(int)$r['id']]):badge('Not marked','grey')?></label><?php endforeach;?></div>
<button class="btn btn-primary mt" type="submit">Save Training Attendance</button></form>
<?php endif;?></section>
<?php if($result):?><section class="card" style="border-left:5px solid <?=$result['passed']?'#16a34a':'#dc2626'?>">
<h2><?= $result['passed']?'🎉 PASS':'Result: FAIL'?> — <?=e($result['exam_title'])?></h2>
<p style="font-size:20px"><strong><?=e(rtrim(rtrim((string)$result['score'],'0'),'.'))?> / <?=e(rtrim(rtrim((string)$result['total_marks'],'0'),'.'))?> marks · <?=e($result['percent'])?>%</strong>
<span class="muted">(pass <?=e($result['pass_percent'])?>%)</span></p>
<?php if($result['passed']):?><a class="btn btn-primary" href="certificate.php?attempt=<?=(int)$result['id']?>" target="_blank">🏆 Download / Print Certificate</a><?php endif;?>
<a class="btn btn-outline" href="training_exams.php">Back to Training</a></section><?php endif;?>

<?php if($takeExam):?><section class="card"><div class="section-title"><h2>📝 <?=e($takeExam['title'])?></h2>
<?=badge('Pass '.$takeExam['pass_percent'].'%','indigo')?> <?=badge($takeExam['duration_mins'].' mins','grey')?></div>
<p class="muted"><?=e($takeExam['description']??'')?> Select one correct answer for each question; marks are calculated automatically on submit.</p>
<?php if(!$takeQs): echo emptyState('No questions yet','The exam will start once HR adds questions.'); else:?>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="submit_exam"><input type="hidden" name="exam_id" value="<?=(int)$takeExam['id']?>">
<?php foreach($takeQs as $i=>$qq):?><div class="card" style="margin-bottom:12px"><strong>Q<?=$i+1?>. <?=e($qq['question'])?></strong>
<span class="muted small">(<?=e($qq['marks'])?> mark<?= $qq['marks']>1?'s':''?>)</span>
<?php foreach(['a','b','c','d'] as $opt): $val=$qq['option_'.$opt]??null; if($val===null||$val==='')continue;?>
<label style="display:block;padding:8px 10px;border:1px solid var(--border);border-radius:10px;margin-top:8px;cursor:pointer">
<input type="radio" name="answers[<?=(int)$qq['id']?>]" value="<?=$opt?>" required style="width:auto"> <strong><?=strtoupper($opt)?>.</strong> <?=e($val)?></label>
<?php endforeach;?></div><?php endforeach;?>
<button class="btn btn-primary" type="submit" data-confirm="Submit exam? Answers cannot be changed after submission.">Submit Exam</button>
<a class="btn btn-outline" href="training_exams.php">Cancel</a></form><?php endif;?></section><?php endif;?>

<section class="card"><div class="section-title"><h2>📚 Training Material</h2></div>
<?php if(isAdmin()):?><form method="post" enctype="multipart/form-data"><?=csrfField()?><input type="hidden" name="action" value="add_material">
<div class="form-grid">
<div class="field"><label>Title</label><input name="title" required placeholder="ATM Safety Training PDF"></div>
<div class="field"><label>Type</label><select name="material_type"><option value="file">File upload (PDF/video/office)</option><option value="video">Video link (YouTube/Vimeo)</option><option value="link">Web link</option></select></div>
<div class="field"><label>File</label><input type="file" name="material_file" accept=".pdf,.mp4,.webm,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.zip,.jpg,.png,.txt"></div>
<div class="field"><label>URL (for link/video)</label><input name="url" type="url" placeholder="https://youtube.com/watch?v=..."></div>
<div class="field"><label>Training program (optional)</label><select name="program_id"><option value="">General</option>
<?php foreach($programs as $p):?><option value="<?=(int)$p['id']?>"><?=e($p['title']??$p['name']??'Training')?></option><?php endforeach;?></select></div>
<div class="field"><label>Share with</label><select name="audience"><option value="all">All employees</option><option value="department">Specific department</option></select></div>
<div class="field"><label>Department</label><select name="department"><option value="">Select</option>
<?php foreach($depts as $d):?><option class="no-translate" translate="no"><?=e($d['name']??null)?></option><?php endforeach;?></select></div>
<div class="field span2"><label>Description</label><textarea name="description"></textarea></div></div>
<button class="btn btn-primary" type="submit">Share Material</button></form><hr style="border:0;border-top:1px solid var(--border);margin:20px 0"><?php endif;?>
<section class="grid grid-2">
<?php if(!$materials)echo '<div>'.emptyState('No training material yet').'</div>';?>
<?php foreach($materials as $m): $embed=($m['material_type']==='video'&&$m['url'])?videoEmbedUrl($m['url']):null;?>
<article class="card card-hover" style="margin:0"><div class="flex between"><h3 style="margin:0"><?=e($m['title'])?></h3>
<?=badge($m['audience']==='department'?($m['department']?:'Department'):'All staff','indigo')?></div>
<p class="muted small"><?=e($progTitle($m['program_id']))?> · <?=e($m['uploader']?:'HR')?> · <?=e(dtFmt($m['created_at']))?></p>
<p><?=e($m['description']??'')?></p>
<?php if($embed):?><div style="aspect-ratio:16/9"><iframe src="<?=e($embed)?>" style="width:100%;height:100%;border:0;border-radius:12px" allowfullscreen loading="lazy"></iframe></div>
<?php elseif($m['material_type']==='video'&&preg_match('/\.(mp4|webm)$/i',(string)$m['file_path'])):?>
<video controls style="width:100%;border-radius:12px" src="material_download.php?id=<?=(int)$m['id']?>&inline=1"></video><?php endif;?>
<div class="flex mt">
<?php if($m['file_path']):?><a class="btn btn-primary btn-sm" href="material_download.php?id=<?=(int)$m['id']?>">⬇ Download</a>
<a class="btn btn-outline btn-sm" target="_blank" href="material_download.php?id=<?=(int)$m['id']?>&inline=1">View</a><?php endif;?>
<?php if($m['url']):?><a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="<?=e($m['url'])?>">Open Link</a><?php endif;?>
<?php if(isAdmin()):?><form method="post" style="display:inline"><?=csrfField()?><input type="hidden" name="action" value="delete_material"><input type="hidden" name="id" value="<?=(int)$m['id']?>">
<button class="btn btn-outline btn-sm" style="color:var(--red)" data-confirm="Delete this material?" type="submit">Delete</button></form><?php endif;?>
</div></article><?php endforeach;?></section></section>

<section class="card"><div class="section-title"><h2>✅ Training Attendance</h2></div>
<?php if($programs):?><form method="post" class="flex" style="flex-wrap:wrap;gap:8px"><?=csrfField()?>
<input type="hidden" name="action" value="checkin">
<select name="program_id" style="width:auto" required><?php foreach($programs as $p):?><option value="<?=(int)$p['id']?>"><?=e($p['title']??$p['name']??'Training')?></option><?php endforeach;?></select>
<button class="btn btn-primary btn-sm" type="submit">Mark My Attendance (Today)</button></form>
<?php else:?><p class="muted">First create a program from the Training page.</p><?php endif;?>
<?php if(isStaff()&&$programs):?><hr style="border:0;border-top:1px solid var(--border);margin:18px 0">
<form method="get" class="flex" style="flex-wrap:wrap;gap:8px">
<select name="program_id" style="width:auto"><?php foreach($programs as $p):?><option value="<?=(int)$p['id']?>"<?=$attProgram===(int)$p['id']?' selected':''?>><?=e($p['title']??$p['name']??'Training')?></option><?php endforeach;?></select>
<input type="date" name="session_date" value="<?=e($attDate)?>" style="width:auto">
<button class="btn btn-outline btn-sm" type="submit">Load</button></form>
<form method="post" class="mt"><?=csrfField()?><input type="hidden" name="action" value="mark_attendance">
<input type="hidden" name="program_id" value="<?=$attProgram?>"><input type="hidden" name="session_date" value="<?=e($attDate)?>">
<div style="max-height:320px;overflow:auto;border:1px solid var(--border);border-radius:12px;padding:10px">
<?php foreach($attRows as $r):?><label style="display:flex;gap:10px;align-items:center;padding:7px 6px;border-bottom:1px solid #eef1f8;cursor:pointer">
<input type="checkbox" name="present[]" value="<?=(int)$r['id']?>" style="width:auto" <?=($attMarked[(int)$r['id']]??'')==='present'?'checked':''?>>
<input type="hidden" name="employees[]" value="<?=(int)$r['id']?>">
<span class="grow"><strong><?=nt($r['name'])?></strong> <small class="muted"><?=e($r['department']??'')?></small></span>
<?=isset($attMarked[(int)$r['id']])?statusBadge($attMarked[(int)$r['id']]):badge('Not marked','grey')?></label><?php endforeach;?></div>
<button class="btn btn-primary mt" type="submit">Save Attendance</button></form><?php endif;?>
<?php if($attSummary):?><div class="mt"><?php foreach(array_slice($attSummary,0,10) as $a):?>
<div class="list-row"><span class="grow"><strong><?=e($a['emp'])?></strong> <small class="muted"><?=e($progTitle($a['program_id']))?> · <?=dFmt($a['session_date'])?></small></span><?=statusBadge($a['status'])?></div>
<?php endforeach;?></div><?php endif;?></section>

<section class="card"><div class="section-title"><h2>📝 Online Exams</h2></div>
<?php if(isAdmin()):?><div class="grid grid-2">
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="add_exam"><div class="form-grid">
<div class="field span2"><label>Exam title</label><input name="title" required placeholder="ATM Operations Test"></div>
<div class="field"><label>Program (optional)</label><select name="program_id"><option value="">General</option>
<?php foreach($programs as $p):?><option value="<?=(int)$p['id']?>"><?=e($p['title']??$p['name']??'Training')?></option><?php endforeach;?></select></div>
<div class="field"><label>Pass %</label><input type="number" name="pass_percent" value="60" min="1" max="100"></div>
<div class="field"><label>Duration (mins)</label><input type="number" name="duration_mins" value="30" min="1"></div>
<div class="field"><label>For</label><select name="audience"><option value="all">All employees</option><option value="department">Specific department</option></select></div>
<div class="field"><label>Department</label><select name="department"><option value="">Select</option>
<?php foreach($depts as $d):?><option class="no-translate" translate="no"><?=e($d['name']??null)?></option><?php endforeach;?></select></div>
<div class="field span2"><label>Description</label><textarea name="description"></textarea></div></div>
<button class="btn btn-primary" type="submit">Create Exam</button></form>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="add_question"><div class="form-grid">
<div class="field span2"><label>Exam</label><select name="exam_id" required><option value="">Select exam</option>
<?php foreach($exams as $ex):?><option value="<?=(int)$ex['id']?>"><?=e($ex['title'])?> (<?=e($ex['qcount'])?> Q)</option><?php endforeach;?></select></div>
<div class="field span2"><label>Question</label><textarea name="question" required></textarea></div>
<div class="field"><label>Option A</label><input name="option_a" required></div>
<div class="field"><label>Option B</label><input name="option_b" required></div>
<div class="field"><label>Option C</label><input name="option_c"></div>
<div class="field"><label>Option D</label><input name="option_d"></div>
<div class="field"><label>Correct answer</label><select name="correct_option"><option value="a">A</option><option value="b">B</option><option value="c">C</option><option value="d">D</option></select></div>
<div class="field"><label>Marks</label><input type="number" name="marks" value="1" min="1"></div></div>
<button class="btn btn-primary" type="submit">Add Question</button></form></div>
<hr style="border:0;border-top:1px solid var(--border);margin:20px 0"><?php endif;?>
<section class="grid grid-2">
<?php if(!$exams)echo '<div>'.emptyState('No exams yet').'</div>';?>
<?php foreach($exams as $ex):?><article class="card card-hover" style="margin:0">
<div class="flex between"><h3 style="margin:0"><?=e($ex['title'])?></h3><?=statusBadge($ex['status'])?></div>
<p class="muted small"><?=e($progTitle($ex['program_id']))?> · <?=e($ex['qcount'])?> questions · Pass <?=e($ex['pass_percent'])?>% · <?=e($ex['duration_mins'])?> mins
· <?=e($ex['audience']==='department'?($ex['department']?:'Department'):'All staff')?></p>
<p><?=e($ex['description']??'')?></p>
<?php if($ex['my_best']!==null):?><p>My best: <strong><?=e($ex['my_best'])?>%</strong></p><?php endif;?>
<div class="flex">
<?php if($ex['status']==='open'&&$ex['qcount']>0):?><a class="btn btn-primary btn-sm" href="training_exams.php?take=<?=(int)$ex['id']?>">Start Exam</a><?php endif;?>
<?php if(isAdmin()):?><form method="post" style="display:inline"><?=csrfField()?><input type="hidden" name="action" value="exam_status"><input type="hidden" name="id" value="<?=(int)$ex['id']?>">
<input type="hidden" name="status" value="<?=$ex['status']==='open'?'closed':'open'?>">
<button class="btn btn-outline btn-sm" type="submit"><?=$ex['status']==='open'?'Close':'Reopen'?></button></form>
<form method="post" style="display:inline"><?=csrfField()?><input type="hidden" name="action" value="delete_exam"><input type="hidden" name="id" value="<?=(int)$ex['id']?>">
<button class="btn btn-outline btn-sm" style="color:var(--red)" data-confirm="Delete this exam?" type="submit">Delete</button></form><?php endif;?>
</div>
<?php if(isAdmin()): $qs=q("SELECT * FROM v2_exam_questions WHERE exam_id=? ORDER BY id",[(int)$ex['id']]); if($qs):?>
<details class="mt"><summary class="muted" style="cursor:pointer">Questions (<?=count($qs)?>)</summary>
<?php foreach($qs as $i=>$qq):?><div class="list-row"><span class="grow"><strong>Q<?=$i+1?>.</strong> <?=e($qq['question'])?>
<br><small class="muted">Correct: <?=strtoupper(e($qq['correct_option']))?> · <?=e($qq['marks'])?> mark(s)</small></span>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="delete_question"><input type="hidden" name="id" value="<?=(int)$qq['id']?>">
<button class="btn btn-outline btn-sm" style="color:var(--red)" data-confirm="Delete question?" type="submit">Delete</button></form></div><?php endforeach;?></details>
<?php endif; endif;?></article><?php endforeach;?></section></section>

<section class="card"><div class="section-title"><h2>🏆 My Results & Certificates</h2></div>
<?php if(!$myAttempts)echo emptyState('No exam attempts yet','Take an exam and your marks and certificate will appear here.');?>
<?php foreach($myAttempts as $a):?><div class="list-row"><span class="grow"><strong><?=e($a['exam_title'])?></strong>
<br><small class="muted"><?=e($a['score'])?>/<?=e($a['total_marks'])?> marks · <?=e($a['percent'])?>% · <?=e(dtFmt($a['attempted_at']??$a['created_at']))?>
<?=!empty($a['certificate_no'])?' · '.e($a['certificate_no']):''?></small></span>
<?=badge($a['passed']?'PASS':'FAIL',$a['passed']?'green':'red')?>
<?php if($a['passed']):?><a class="btn btn-primary btn-sm" target="_blank" href="certificate.php?attempt=<?=(int)$a['id']?>">Certificate</a><?php endif;?>
</div><?php endforeach;?></section>
<?php layout_end(); ?>
