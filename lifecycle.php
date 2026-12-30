<?php
require_once __DIR__.'/inc/hr_history.php'; require_once __DIR__.'/inc/uae.php'; requireStaff(); ensureV2Tables();
$empId=(int)get('employee_id',0);
layout_start('Employee Lifecycle','lifecycle.php','From joining to exit — the full journey in one visual timeline, with dates');
if(!$empId){
 ?>
 <form class="toolbar" method="get"><div class="field search-field"><label>Select employee</label>
 <select name="employee_id" required><?=empOptions()?></select></div>
 <button class="btn btn-primary" type="submit">View Lifecycle</button></form>
 <section class="card"><?=emptyState('Select an employee','Joining, probation, confirmation, increments, transfers, performance, training, assets, documents and exit — all in one timeline.')?></section>
 <?php layout_end(); exit;
}
$u=q1("SELECT u.*,b.name branch_name FROM users u LEFT JOIN branches b ON b.id=u.branch_id WHERE u.id=?",[$empId]);
if(!$u){flash('error','Employee not found.');redirect('lifecycle.php');}
$join=empJoinDate($u); $svc=$join?serviceLength($join):null;
$probEnd=$join?probationEndDate($join,(int)uaeRule('probation_max_months')):null;
$s=salaryStructure($u);
$events=careerTimeline($u);
// Probation + confirmation events
if($join && $probEnd){
  $events[]=['date'=>$join,'kind'=>'probation','title'=>'Probation started','detail'=>'UAE Labour Law: max '.uaeRule('probation_max_months').' months'];
  $events[]=['date'=>$probEnd,'kind'=>'confirmation','title'=>strtotime($probEnd)<=time()?'Confirmed (probation completed)':'Probation ends / confirmation due',
    'detail'=>'Joining '.dFmt($join).' + '.uaeRule('probation_max_months').' months'];
}
// Performance / training / disciplinary / documents events
if(tableExists('performance_reviews')) foreach(q("SELECT * FROM performance_reviews WHERE employee_id=? ORDER BY id DESC",[$empId]) as $r){
  $d=substr((string)rowFirst($r,['review_date','created_at'],''),0,10); if(!$d)continue;
  $events[]=['date'=>$d,'kind'=>'performance','title'=>'Performance review — '.rowFirst($r,['review_period','period'],''),
    'detail'=>'Rating '.rowFirst($r,['rating','score'],'—').(($r['comments']??'')?' · '.$r['comments']:'')];
}
if(tableExists('training_enrollments')){
  try{ foreach(q("SELECT e.*,t.title prog FROM training_enrollments e LEFT JOIN training_programs t ON t.id=e.program_id WHERE e.employee_id=? ORDER BY e.id DESC",[$empId]) as $r){
    $d=substr((string)rowFirst($r,['enrolled_at','created_at','completion_date'],''),0,10); if(!$d)continue;
    $events[]=['date'=>$d,'kind'=>'training','title'=>'Training — '.(($r['prog']??null)?:'Program'),'detail'=>'Status '.($r['status']??'enrolled')];
  } }catch(Throwable $e){}
}
foreach(['disciplinary_actions','employee_fines'] as $tbl){
  if(!tableExists($tbl)) continue;
  $owner=pickCol($tbl,['employee_id','user_id']);
  try{ foreach(q("SELECT * FROM `$tbl` WHERE `$owner`=? ORDER BY id DESC",[$empId]) as $r){
    $d=substr((string)rowFirst($r,['action_date','date','created_at'],''),0,10); if(!$d)continue;
    $events[]=['date'=>$d,'kind'=>'disciplinary','title'=>($tbl==='employee_fines'?'Fine':'Disciplinary').' — '.rowFirst($r,['type','action_type','reason'],''),
      'detail'=>trim((string)rowFirst($r,['description','details','notes'],'').' '.(($r['amount']??null)?money($r['amount']):''))];
  } }catch(Throwable $e){}
}
$docs=q("SELECT d.*,t.name type_name FROM employee_documents d LEFT JOIN document_types t ON t.id=d.document_type_id WHERE d.user_id=? ORDER BY d.expiry_date",[$empId]);
foreach($docs as $d){ if(!empty($d['expiry_date'])) $events[]=['date'=>substr((string)$d['expiry_date'],0,10),'kind'=>'document',
  'title'=>'Document expiry — '.(($d['type_name']??null)?:'Document'),'detail'=>'Expiry date (renewal reminder)']; }
// Exit / clearance
$state=clearanceState($empId); $items=clearanceItems(); $done=0;
foreach($items as $k=>$l){$st=$state[$k]['status']??'pending'; if($st==='done'||$st==='na')$done++;}
$clearPct=$items?round($done/count($items)*100):0;
if(strtolower((string)($u['status']??''))!=='active' || $done>0)
  $events[]=['date'=>date('Y-m-d'),'kind'=>'exit','title'=>'Exit / Clearance — '.$clearPct.'% complete',
    'detail'=>$done.'/'.count($items).' checklist items · EOS final settlement clearance page se'];
usort($events,fn($a,$b)=>strcmp((string)$b['date'],(string)$a['date']));
// Summaries
$attTotal=0;$attPresent=0;
try{$attTotal=(int)qv("SELECT COUNT(*) FROM attendance WHERE `".attOwnerCol()."`=?",[$empId]);
    $attPresent=(int)qv("SELECT COUNT(*) FROM attendance WHERE `".attOwnerCol()."`=? AND LOWER(status) IN ('present','late')",[$empId]);}catch(Throwable $e){}
$leaveTaken=0; try{foreach(q("SELECT * FROM leave_requests WHERE employee_id=? AND LOWER(status)='approved'",[$empId]) as $lr2) $leaveTaken+=leaveRequestDays($lr2);}catch(Throwable $e){}
$icons=['joining'=>'users','probation'=>'clock','confirmation'=>'check','salary'=>'wallet','transfer'=>'shift',
 'asset'=>'box','performance'=>'star','training'=>'book','disciplinary'=>'alert','document'=>'file','exit'=>'logout'];
pageActions('<a class="btn btn-outline" href="employee.php?id='.$empId.'">Profile</a><a class="btn btn-outline" href="salary.php?employee_id='.$empId.'">Salary</a><a class="btn btn-outline" href="clearance.php?employee_id='.$empId.'">Clearance</a><button class="btn btn-primary" type="button" onclick="window.print()">Print Lifecycle Report</button>');
?>
<style>
.timeline{position:relative;margin:6px 0 0 18px;padding-left:34px}
.timeline::before{content:"";position:absolute;left:13px;top:6px;bottom:6px;width:3px;border-radius:99px;background:linear-gradient(180deg,#6366f1,#14b8a6)}
.tl-item{position:relative;padding:0 0 20px}
.tl-dot{position:absolute;left:-34px;top:0;width:29px;height:29px;border-radius:50%;display:grid;place-items:center;color:#fff;background:linear-gradient(135deg,#6366f1,#8b5cf6);box-shadow:0 4px 12px rgba(99,102,241,.35)}
.tl-dot .nav-icon{width:15px;height:15px}
.tl-date{font-size:12px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#6366f1}
@media print{.sidebar,.topbar,.bottom-nav,.page-actions,.footer{display:none!important}.main{margin:0!important}.content{padding:0!important}}
</style>
<section class="card"><div class="flex"><span class="avatar avatar-fallback" style="width:64px;height:64px;flex-basis:64px;font-size:22px"><?=e(initials($u['name']??null))?></span>
<div class="grow"><h2 style="margin:0"><?=nt($u['name']??null)?> — Lifecycle Report</h2>
<p class="muted" style="margin:4px 0"><?=e(($u['designation']??null)?:'—')?> · <?=e(($u['department']??null)?:'—')?> · <?=e(($u['branch_name']??null)?:'—')?></p>
<?=statusBadge($u['status']??null)?> <?=badge('Joined '.dFmt($join))?> <?=$svc?badge('Service '.$svc['years'].'y '.$svc['months'].'m ('.$svc['total_months'].' months)','indigo'):badge('Service — join date not set','amber')?></div></div></section>

<section class="grid grid-4 mb">
<div class="kpi"><div class="kpi-label">Probation Ends</div><div class="kpi-value" style="font-size:19px"><?=dFmt($probEnd)?></div><div class="kpi-sub"><?=$probEnd&&strtotime($probEnd)<=time()?'Confirmed ✓':'In probation'?><?=$svc?' · Service '.$svc['total_months'].' months':''?></div></div>
<div class="kpi"><div class="kpi-label">Current Gross Salary</div><div class="kpi-value" style="font-size:19px"><?=e(money($s['gross']))?></div><div class="kpi-sub">Basic <?=e(money($s['basic']))?> + allowances <?=e(money($s['allowances']))?></div></div>
<div class="kpi"><div class="kpi-label">Attendance / Leave</div><div class="kpi-value" style="font-size:19px"><?=$attPresent?>/<?=$attTotal?> present</div><div class="kpi-sub"><?=e($leaveTaken)?> approved leave days</div></div>
<div class="kpi"><div class="kpi-label">Clearance</div><div class="kpi-value"><?=$clearPct?>%</div><div class="kpi-sub"><?=$done?>/<?=count($items)?> items done</div></div></section>

<section class="grid grid-2">
<div class="card"><div class="section-title"><h2>Documents &amp; Expiry</h2></div><dl class="kv">
<dt>Emirates ID</dt><dd><?=e(($u['emirates_id']??null)?:'Not entered')?></dd>
<dt>Passport</dt><dd><?=dFmt($u['passport_expiry']??null)?> <?=expiryBadge($u['passport_expiry']??null)?></dd>
<dt>Visa</dt><dd><?=dFmt($u['visa_expiry']??null)?> <?=expiryBadge($u['visa_expiry']??null)?></dd>
<dt>Labour card</dt><dd><?=dFmt($u['labour_card_expiry']??null)?> <?=expiryBadge($u['labour_card_expiry']??null)?></dd></dl>
<?php if(!$docs)echo emptyState('No documents uploaded');foreach($docs as $d):?><div class="list-row"><span class="grow"><strong><?=e(($d['type_name']??null)?:'Document')?></strong><br><small class="muted">Expiry <?=dFmt($d['expiry_date']??null)?></small></span><?=expiryBadge($d['expiry_date']??null)?></div><?php endforeach;?></div>
<div class="card"><div class="section-title"><h2>Assets &amp; Exit</h2></div>
<?php $assets=employeeAssets($empId); if(!$assets)echo emptyState('No assets assigned');foreach($assets as $a):$ret=assetIsReturned($a);?>
<div class="list-row"><span class="grow"><strong><?=e(($a['asset_name']??null)?:($a['asset_name2']??'Asset'))?></strong><br><small class="muted">Issued <?=dFmt(assetAssignDate($a))?><?=$ret?' · Returned '.dFmt(assetReturnDate($a)):''?></small></span><?=badge($ret?'Returned':'With employee',$ret?'green':'amber')?></div><?php endforeach;?>
<p class="muted small mt">At exit: <a href="clearance.php?employee_id=<?=$empId?>">Clearance checklist</a> · <a href="eos.php?employee_id=<?=$empId?>">EOS final settlement</a></p></div>
</section>

<section class="card"><div class="section-title"><h2>Lifecycle Timeline</h2></div>
<?php if(!$events)echo emptyState('No lifecycle events yet');?>
<div class="timeline">
<?php foreach($events as $ev):?>
<div class="tl-item"><span class="tl-dot"><?=icon($icons[$ev['kind']]??'calendar')?></span>
<div class="tl-date"><?=dFmt($ev['date'])?></div>
<strong><?=e($ev['title'])?></strong>
<?php if(($ev['detail']??'')!==''):?><div class="muted small"><?=e($ev['detail'])?></div><?php endif;?></div>
<?php endforeach;?></div></section>
<?php layout_end(); ?>
