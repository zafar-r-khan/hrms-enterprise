<?php
require_once __DIR__.'/inc/portal.php'; requireLogin(); ensurePortalTables();
$aid=(int)get('attempt');
$a=q1("SELECT at.*,e.title exam_title,e.pass_percent,u.name emp_name,u.department,u.designation,u.employee_id emp_code
  FROM v2_exam_attempts at JOIN v2_exams e ON e.id=at.exam_id JOIN users u ON u.id=at.employee_id WHERE at.id=?",[$aid]);
if(!$a||!$a['passed']||(!isStaff()&&(int)$a['employee_id']!==uid())){ flash('error','Certificate not available.'); redirect('training_exams.php'); }
$b=brand(); $certNo=$a['certificate_no']?:certificateNo($aid);
$date=dFmt(substr((string)($a['attempted_at']??$a['created_at']),0,10));
layout_start('Certificate','training_exams.php','Training completion certificate');
pageActions('<button type="button" class="btn btn-primary" onclick="window.print()">Print / Save PDF</button>');
?>
<style>
.cert{max-width:920px;margin:10px auto;background:#fff;border:3px solid <?=$b['primary']?>;border-radius:22px;
 padding:44px 52px;text-align:center;box-shadow:var(--shadow-lg);position:relative;overflow:hidden}
.cert:before{content:"";position:absolute;inset:10px;border:1.5px solid <?=$b['accent']?>;border-radius:16px;pointer-events:none}
.cert .brand-mark{width:76px;height:76px;flex-basis:76px;font-size:26px;border-radius:20px;margin:0 auto}
.cert h2{font-size:15px;letter-spacing:.28em;text-transform:uppercase;color:<?=$b['primary']?>;margin:20px 0 4px}
.cert h3{font-size:34px;margin:6px 0;color:var(--navy)}
.cert .name{font-size:30px;font-weight:900;color:<?=$b['sidebar']?>;border-bottom:2px solid <?=$b['accent']?>;display:inline-block;padding:2px 34px 8px;margin:14px 0}
.cert p{color:#475569;line-height:1.7}
.cert .meta{display:flex;justify-content:space-between;gap:20px;margin-top:36px;text-align:left;font-size:13px;color:#475569}
.cert .meta b{color:var(--navy)}
@media print{.cert{box-shadow:none;break-inside:avoid}}
</style>
<section class="cert">
 <?=brandMark()?>
 <h2><?=nt($b['company_name'])?></h2>
 <h3>Certificate of Achievement</h3>
 <p>This is to certify that</p>
 <div class="name"><?=nt($a['emp_name'])?></div>
 <p><?=e(($a['designation']?:'Employee').($a['department']?' · '.$a['department'].' Department':''))?><br>
 has successfully completed the training examination</p>
 <p style="font-size:21px"><strong><?=e($a['exam_title'])?></strong></p>
 <p>with a score of <strong><?=e(rtrim(rtrim((string)$a['score'],'0'),'.'))?> / <?=e(rtrim(rtrim((string)$a['total_marks'],'0'),'.'))?> marks (<?=e($a['percent'])?>%)</strong></p>
 <div class="meta">
  <span>Certificate No.<br><b><?=e($certNo)?></b></span>
  <span>Date<br><b><?=e($date)?></b></span>
  <span>Employee ID<br><b><?=e($a['emp_code']?:'EMP-'.str_pad((string)$a['employee_id'],4,'0',STR_PAD_LEFT))?></b></span>
  <span>Issued by<br><b><?=nt($b['company_name'])?> HR</b></span>
 </div>
</section>
<?php layout_end(); ?>
