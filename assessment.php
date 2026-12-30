<?php
// Guest candidate assessment — access only with the invite code/link from HR.
require_once __DIR__.'/inc/portal.php'; ensurePortalTables();
$code=strtoupper(trim((string)(get('code')?:post('code'))));
$invite=$code?q1("SELECT inv.*,a.title assess_title,a.description assess_desc,a.pass_percent,a.status assess_status
  FROM v2_assessment_invites inv JOIN v2_assessments a ON a.id=inv.assessment_id WHERE inv.code=?",[$code]):null;
$error=''; $result=null;
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 if(post('action')==='submit'&&$invite){
  if($invite['status']==='submitted') $error='This test has already been submitted.';
  elseif($invite['expires_at']&&$invite['expires_at']<date('Y-m-d')) $error='This test link has expired. Ask HR for a new link.';
  elseif($invite['assess_status']!=='open') $error='This test is not open yet.';
  else{
   $qs=q("SELECT * FROM v2_assessment_questions WHERE assessment_id=? ORDER BY id",[(int)$invite['assessment_id']]);
   if(!$qs) $error='The test has no questions. Please tell HR.';
   else{
    $answers=(array)($_POST['answers']??[]); $score=0;$total=0;$saved=[];
    foreach($qs as $qq){ $total+=(int)$qq['marks']; $given=strtolower((string)($answers[$qq['id']]??''));
      $saved[(string)$qq['id']]=$given; if($given===strtolower((string)$qq['correct_option'])) $score+=(int)$qq['marks']; }
    $pct=$total?round($score/$total*100,2):0; $passed=$pct>=(int)$invite['pass_percent']?1:0;
    updateRaw('v2_assessment_invites',(int)$invite['id'],['status'=>'submitted','score'=>$score,
      'total_marks'=>$total,'percent'=>$pct,'passed'=>$passed,'answers'=>json_encode($saved),
      'submitted_at'=>gmdate('Y-m-d H:i:s')]);
    $result=['score'=>$score,'total'=>$total,'percent'=>$pct,'passed'=>$passed];
    $invite=q1("SELECT inv.*,a.title assess_title,a.pass_percent FROM v2_assessment_invites inv
      JOIN v2_assessments a ON a.id=inv.assessment_id WHERE inv.id=?",[(int)$invite['id']]);
   }
  }
 }
}
$b=brand();
?><!doctype html><html lang="<?=lang()?>" dir="<?=isRtl()?'rtl':'ltr'?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<?=brandHead(t('Candidate Assessment'))?>
<link rel="stylesheet" href="assets/style.css?v=<?=@filemtime(__DIR__.'/assets/style.css')?:1?>"><?=brandCssVars()?></head>
<body><main class="content" style="max-width:820px;margin:0 auto;padding:28px 18px">
<section class="card" style="text-align:center"><?=brandMark('brand-mark hero-logo')?>
<h1 style="margin:12px 0 4px"><?=nt($b['company_name'])?></h1>
<p class="muted"><?=e(t('Candidate Assessment Test'))?></p><p><?=langToggleHtml()?></p></section>
<?php if($result||($invite&&$invite['status']==='submitted')): $r=$result?:['score'=>$invite['score'],'total'=>$invite['total_marks'],'percent'=>$invite['percent'],'passed'=>$invite['passed']];?>
<section class="card" style="text-align:center;border-left:5px solid <?=$r['passed']?'#16a34a':'#dc2626'?>">
<h2><?= $r['passed']?'🎉 '.e(t('Passed')):e(t('Result')).': '.e(t('FAIL'))?></h2>
<p style="font-size:22px"><strong><?=e($r['score'])?> / <?=e($r['total'])?> <?=e(t('marks'))?> · <?=e($r['percent'])?>%</strong></p>
<p class="muted"><?=e(t('Thank you'))?> <?=nt($invite['candidate_name'])?>. <?=e(t('HR has received your result and will contact you.'))?></p></section>
<?php elseif(!$invite):?>
<section class="card"><h2><?=e(t('Enter Assessment Code'))?></h2>
<p class="muted"><?=e(t('Enter the code/link HR sent you here.'))?></p>
<?php if($code):?><p style="color:var(--red)"><?=e(t('The code is wrong or the link has expired. Please check again.'))?></p><?php endif;?>
<form method="get"><div class="field"><label><?=e(t('Assessment code'))?></label>
<input name="code" required style="text-transform:uppercase;letter-spacing:.15em" placeholder="ABC1234567"></div>
<button class="btn btn-primary" type="submit"><?=e(t('Start Test'))?></button></form></section>
<?php else: $qs=q("SELECT id,question,option_a,option_b,option_c,option_d,marks FROM v2_assessment_questions WHERE assessment_id=? ORDER BY id",[(int)$invite['assessment_id']]);?>
<section class="card"><h2><?=e($invite['assess_title'])?></h2>
<p class="muted"><?=e(t('Candidate'))?>: <strong><?=nt($invite['candidate_name'])?></strong> · <?=e(t('Pass'))?> <?=e($invite['pass_percent'])?>% ·
<?=count($qs)?> <?=e(t('questions'))?><?= $invite['expires_at']?' · '.t('Valid till').' '.dFmt($invite['expires_at']):''?></p>
<p><?=e($invite['assess_desc']??'')?></p>
<?php if($error):?><p style="color:var(--red)"><?=e(t($error))?></p><?php endif;?>
<?php if(!$qs): echo emptyState('No questions yet','Tell HR that the test has no questions.'); else:?>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="submit"><input type="hidden" name="code" value="<?=e($code)?>">
<?php foreach($qs as $i=>$qq):?><div class="card" style="margin-bottom:12px"><strong>Q<?=$i+1?>. <?=e($qq['question'])?></strong>
<span class="muted small">(<?=e($qq['marks'])?> mark<?= $qq['marks']>1?'s':''?>)</span>
<?php foreach(['a','b','c','d'] as $opt): $val=$qq['option_'.$opt]??null; if($val===null||$val==='')continue;?>
<label style="display:block;padding:9px 11px;border:1px solid var(--border);border-radius:10px;margin-top:8px;cursor:pointer">
<input type="radio" name="answers[<?=(int)$qq['id']?>]" value="<?=$opt?>" required style="width:auto"> <strong><?=strtoupper($opt)?>.</strong> <?=e($val)?></label>
<?php endforeach;?></div><?php endforeach;?>
<button class="btn btn-primary" type="submit" data-confirm="<?=e(t('Submit test? Answers cannot be changed afterwards.'))?>"><?=e(t('Submit Test'))?></button>
</form><?php endif;?></section><?php endif;?>
</main><div id="toasts"></div>
<div id="confirmModal" class="modal hidden"><div class="modal-card"><div class="modal-icon">!</div>
<h3 id="confirmTitle"><?=e(t('Are you sure?'))?></h3><p id="confirmMsg"></p><div class="modal-actions">
<button type="button" class="btn btn-outline" id="confirmCancel"><?=e(t('Cancel'))?></button>
<button type="button" class="btn btn-danger" id="confirmOk"><?=e(t('Yes, continue'))?></button></div></div></div>
<script>window.__i18n=<?=json_encode(jsI18n())?>;</script><script src="assets/app.js?v=<?=@filemtime(__DIR__.'/assets/app.js')?:1?>"></script></body></html>
