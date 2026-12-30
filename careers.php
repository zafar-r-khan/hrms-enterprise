<?php
// Public careers page — no login. Shows HR-posted jobs whose visibility is
// 'both'/'external'/'public', status open, deadline not passed. Internal-only
// jobs never appear here. Candidates apply here; applications land in the
// same job_applications table HR reviews in recruitment.php.
require_once __DIR__.'/inc/portal.php'; ensurePortalTables();
$JT=jobTable(); $AT=jobAppTable();
$appJob=pickCol($AT,['job_id','posting_id','job_posting_id']);
$today=date('Y-m-d'); // Asia/Dubai (set in helpers bootstrap)
$dl=jobDeadlineExpr($JT,'j');
$publicWhere=jobOpenWhere($JT,'j')
  .(hasCol($JT,'visibility')?" AND LOWER(COALESCE(j.visibility,'internal')) IN ('both','external','public')":'')
  ." AND ($dl IS NULL OR $dl='0000-00-00' OR $dl>='".$today."')";
$error=''; $appliedJob=0;
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrfCheck();
 if(post('action')==='apply'){
  // Honeypot: bots fill the hidden field, humans never see it.
  if(trim((string)post('website'))!==''){ redirect('careers.php'); }
  // Simple per-session rate limit against spam floods.
  $now=time(); $_SESSION['careers_applies']=array_values(array_filter(
    (array)($_SESSION['careers_applies']??[]),fn($ts)=>$ts>$now-3600));
  $jid=(int)post('job_id');
  $name=trim((string)post('name')); $email=strtolower(trim((string)post('email')));
  $phone=trim((string)post('phone')); $cover=trim((string)post('cover_letter'));
  $job=$jid?q1("SELECT j.*, $dl AS _deadline FROM `$JT` j WHERE j.id=? AND $publicWhere",[$jid]):null;
  if(count($_SESSION['careers_applies'])>=5) $error='Too many applications. Please try again later.';
  elseif(!$job) $error='This job is no longer open.';
  elseif($name===''||mb_strlen($name)>150) $error='Please enter your full name.';
  elseif(!filter_var($email,FILTER_VALIDATE_EMAIL)) $error='Please enter a valid email address.';
  elseif($phone===''||mb_strlen($phone)>50) $error='Please enter your phone number.';
  else{
   $dup=null;
   if(hasCol($AT,'email')&&hasCol($AT,$appJob))
     $dup=q1("SELECT * FROM `$AT` WHERE `$appJob`=? AND LOWER(email)=? ORDER BY id DESC",[$jid,$email]);
   if($dup&&!in_array(appStatusOf($dup),['withdrawn','rejected'],true))
     $error='You have already applied for this job with this email.';
   else{
    $cvPath=null;
    try{
     if(!empty($_FILES['cv'])&&($_FILES['cv']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
      $f=$_FILES['cv'];
      if($f['error']!==UPLOAD_ERR_OK) throw new RuntimeException('CV upload failed. Please try again.');
      if($f['size']>5*1024*1024) throw new RuntimeException('CV must be 5MB or smaller.');
      $mime=mime_content_type($f['tmp_name'])?:'';
      $map=['application/pdf'=>'pdf','application/msword'=>'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document'=>'docx'];
      if(!isset($map[$mime])) throw new RuntimeException('CV must be a PDF, DOC or DOCX file.');
      $dir=uploadDir('cv'); $fname=bin2hex(random_bytes(16)).'.'.$map[$mime];
      if(!move_uploaded_file($f['tmp_name'],$dir.$fname)) throw new RuntimeException('Could not save the CV. Please try again.');
      $cvPath='uploads/cv/'.$fname;
     }
     $src=hasCol($AT,'source')?enumPick($AT,'source',['public','external','website','careers']):null;
     insertRaw($AT,fillRequired($AT,[
       'job_id'=>$jid,'posting_id'=>$jid,'job_posting_id'=>$jid,
       'name'=>$name,'candidate_name'=>$name,'full_name'=>$name,
       'email'=>$email,'phone'=>$phone,'mobile'=>$phone,
       'cover_letter'=>$cover,'message'=>$cover,
       'resume_path'=>$cvPath,'cv_path'=>$cvPath,'resume'=>$cvPath,'cv'=>$cvPath,
       'source'=>$src,...appStatusData($AT,'pending'),
       'applied_at'=>gmdate('Y-m-d H:i:s'),'created_at'=>gmdate('Y-m-d H:i:s')]));
     $_SESSION['careers_applies'][]=$now;
     logActivity('job_apply_public','Public application: '.jobTitle($job));
     redirect('careers.php?job='.$jid.'&applied=1');
    }catch(Throwable $ex){ $error=$ex->getMessage(); }
   }
  }
  $appliedJob=$jid;
 }
}
$search=trim((string)get('q')); $deptFilter=trim((string)get('department'));
$where=$publicWhere; $params=[];
if($search!==''){
  $cols=array_values(array_filter(['title','job_title','name','position','department','location','description'],
    fn($c)=>hasCol($JT,$c)));
  if($cols){ $where.=' AND ('.implode(' OR ',array_map(fn($c)=>"j.`$c` LIKE ?",$cols)).')';
    foreach($cols as $c) $params[]='%'.$search.'%'; }
}
if($deptFilter!==''&&hasCol($JT,'department')){ $where.=' AND j.department=?'; $params[]=$deptFilter; }
$jobs=q("SELECT j.*, $dl AS _deadline FROM `$JT` j WHERE $where ORDER BY j.id DESC LIMIT 100",$params);
$depts=hasCol($JT,'department')
  ? q("SELECT DISTINCT j.department d FROM `$JT` j WHERE $publicWhere AND j.department IS NOT NULL AND j.department<>'' ORDER BY j.department") : [];
$selId=(int)get('job'); if($appliedJob) $selId=$appliedJob;
$selected=null; foreach($jobs as $j) if((int)$j['id']===$selId) $selected=$j;
if($selId&&!$selected&&$search===''&&$deptFilter==='')
  $selected=q1("SELECT j.*, $dl AS _deadline FROM `$JT` j WHERE j.id=? AND $publicWhere",[$selId]);
$b=brand();
function careerMeta(array $j): string {
  $bits=array_filter([rowFirst($j,['department','dept']),$j['location']??null,
    rowFirst($j,['employment_type','type'],'Full-time'),
    !empty($j['openings'])?(int)$j['openings'].' '.t('opening(s)'):null,
    !empty($j['salary_range'])?$j['salary_range']:null]);
  return implode(' · ',array_map(fn($x)=>e($x),$bits));
}
?><!doctype html><html lang="<?=lang()?>" dir="<?=isRtl()?'rtl':'ltr'?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<?=brandHead(t('Careers'))?>
<link rel="stylesheet" href="assets/style.css?v=<?=@filemtime(__DIR__.'/assets/style.css')?:1?>"><?=brandCssVars()?></head>
<body><main class="content" style="max-width:980px;margin:0 auto;padding:28px 18px">
<section class="card" style="text-align:center"><?=brandMark('brand-mark hero-logo')?>
<h1 style="margin:12px 0 4px"><?=nt($b['company_name'])?></h1>
<p class="muted"><?=e(t('Careers — open positions posted by HR. Apply online, no account needed.'))?></p>
<p><?=langToggleHtml()?></p>
<p><a class="btn btn-outline btn-sm" href="<?=isLoggedIn()?'dashboard.php':'index.php'?>"><?=e(t(isLoggedIn()?'Go to Dashboard':'Employee Sign In'))?></a></p></section>

<?php if(get('applied')):?><div class="alert alert-success" role="status"><?=e(t('Application submitted. HR will review it and contact you if shortlisted.'))?></div><?php endif;?>
<?php if($error):?><div class="alert alert-error" role="alert"><?=e(t($error))?></div><?php endif;?>

<form method="get" class="card"><div class="form-grid">
<div class="field"><label><?=e(t('Search jobs'))?></label><input name="q" value="<?=e($search)?>" placeholder="<?=e(t('Title, department or location'))?>"></div>
<?php if($depts):?><div class="field"><label><?=e(t('Department'))?></label><select name="department">
<option value=""><?=e(t('All departments'))?></option>
<?php foreach($depts as $d):?><option class="no-translate" translate="no" value="<?=e($d['d'])?>"<?=$deptFilter===$d['d']?' selected':''?>><?=e($d['d'])?></option><?php endforeach;?>
</select></div><?php endif;?>
</div><button class="btn btn-primary" type="submit"><?=e(t('Search'))?></button>
<?php if($search!==''||$deptFilter!==''):?> <a class="btn btn-outline" href="careers.php"><?=e(t('Clear'))?></a><?php endif;?>
</form>

<?php if($selected): $j=$selected;?>
<section class="card" id="apply"><div class="flex between"><h2><?=e(jobTitle($j))?></h2><?=statusBadge($j['status']??'open')?></div>
<p class="muted"><?=careerMeta($j)?><?=jobDeadline($j)?' · '.e(t('Apply by')).' '.e(dFmt(jobDeadline($j))):''?></p>
<?php if(!empty($j['description'])):?><h3><?=e(t('Job Description'))?></h3><p><?=nl2br(e($j['description']))?></p><?php endif;?>
<?php if(!empty($j['requirements'])):?><h3><?=e(t('Requirements'))?></h3><p><?=nl2br(e($j['requirements']))?></p><?php endif;?>
<h3><?=e(t('Apply for this job'))?></h3>
<form method="post" enctype="multipart/form-data"><?=csrfField()?>
<input type="hidden" name="action" value="apply"><input type="hidden" name="job_id" value="<?=(int)$j['id']?>">
<input type="text" name="website" value="" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;opacity:0">
<div class="form-grid">
<div class="field"><label><?=e(t('Full name'))?> *</label><input name="name" required maxlength="150" autocomplete="name" value="<?=e(post('name'))?>"></div>
<div class="field"><label><?=e(t('Email address'))?> *</label><input type="email" name="email" required autocomplete="email" value="<?=e(post('email'))?>"></div>
<div class="field"><label><?=e(t('Phone'))?> *</label><input name="phone" required maxlength="50" autocomplete="tel" value="<?=e(post('phone'))?>"></div>
<div class="field"><label><?=e(t('CV / Resume (PDF, DOC or DOCX, max 5MB)'))?></label><input type="file" name="cv" accept=".pdf,.doc,.docx"></div>
<div class="field span2"><label><?=e(t('Cover letter'))?> (<?=e(t('optional'))?>)</label><textarea name="cover_letter" placeholder="<?=e(t('Write about your experience and interest...'))?>"><?=e(post('cover_letter'))?></textarea></div>
</div><button class="btn btn-primary" type="submit"><?=e(t('Submit Application'))?></button>
<a class="btn btn-outline" href="careers.php"><?=e(t('All jobs'))?></a></form></section>
<?php endif;?>

<section class="grid grid-2">
<?php if(!$jobs)echo '<div class="card">'.emptyState('No open positions right now','Please check back later — new jobs posted by HR will appear here.').'</div>';?>
<?php foreach($jobs as $j):?><article class="card card-hover">
<div class="flex between"><h2><?=e(jobTitle($j))?></h2><?=statusBadge($j['status']??'open')?></div>
<p class="muted"><?=careerMeta($j)?></p>
<p><?=e(mb_substr((string)($j['description']??''),0,220))?></p>
<p class="small muted"><?=jobDeadline($j)?e(t('Apply by')).' '.e(dFmt(jobDeadline($j))):''?></p>
<a class="btn btn-primary" href="careers.php?job=<?=(int)$j['id']?>#apply"><?=e(t('View & Apply'))?></a>
</article><?php endforeach;?>
</section>
<p class="muted" style="text-align:center"><?=nt($b['company_name'])?> · <?=e(t('Careers'))?></p>
</main><div id="toasts"></div>
<script>window.__i18n=<?=json_encode(jsI18n())?>;</script><script src="assets/app.js?v=<?=@filemtime(__DIR__.'/assets/app.js')?:1?>"></script></body></html>
