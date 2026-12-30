<?php
require_once __DIR__.'/inc/crud.php'; require_once __DIR__.'/inc/mohre.php'; requireStaff(); ensureMohreTables();
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 if(isAdmin()&&post('action')==='target'){ setSetting('emiratisation_target_pct',(string)max(0,(float)post('target_pct')));
  flash('success','Emiratisation target saved.'); logActivity('emiratisation_target','Target '.post('target_pct').'%'); }
 redirect('emiratisation.php');}
$hasNat=hasCol('users','nationality');
$emps=q("SELECT id,name,department,designation".($hasNat?",nationality":"")." FROM users WHERE role='employee' AND status='active' ORDER BY name");
$total=count($emps); $uae=0;$missing=0;$byNat=[];$byDept=[];
foreach($emps as $e2){ $nat=trim((string)($e2['nationality']??''));
 // Legacy default 'Other' (225 live records) is NOT a nationality — count as missing.
 if($nat===''||in_array(strtolower($nat),['other','unknown','not recorded','n/a','na','-','none'],true)){$missing++;$nat='Not recorded';}
 if(isUaeNational($nat))$uae++;
 $byNat[$nat]=($byNat[$nat]??0)+1;
 $dept=$e2['department']?:'—'; $byDept[$dept]??=['total'=>0,'uae'=>0]; $byDept[$dept]['total']++;
 if(isUaeNational($nat))$byDept[$dept]['uae']++;
}
arsort($byNat); $pct=$total?round($uae/$total*100,2):0;
$target=(float)(getSetting('emiratisation_target_pct')?:2);
$needed=max(0,(int)ceil($total*$target/100)-$uae);
if(get('export')==='csv'){
 header('Content-Type: text/csv'); header('Content-Disposition: attachment; filename="emiratisation.csv"');
 $out=fopen('php://output','w'); fputcsv($out,['Nationality','Employees','Share %']);
 foreach($byNat as $nat=>$c) fputcsv($out,[$nat,$c,$total?round($c/$total*100,2):0]);
 fputcsv($out,[]); fputcsv($out,['UAE nationals',$uae,$pct]); fputcsv($out,['Target %',$target]); fputcsv($out,['Additional UAE nationals needed',$needed]);
 fclose($out); exit;
}
layout_start('Emiratisation / Nafis Report','emiratisation.php','UAE national headcount, quota target and nationality breakdown for MoHRE / Nafis');
?>
<section class="grid grid-4 mb">
<div class="kpi"><div class="kpi-label">Total Employees</div><div class="kpi-value"><?=$total?></div></div>
<div class="kpi"><div class="kpi-label">UAE Nationals</div><div class="kpi-value"><?=$uae?></div></div>
<div class="kpi"><div class="kpi-label">Emiratisation %</div><div class="kpi-value"><?=$pct?>%</div></div>
<div class="kpi"><div class="kpi-label">Nationality Missing</div><div class="kpi-value"><?=$missing?></div></div></section>
<section class="card"><div class="section-title"><h2>Quota Target</h2><a class="btn btn-outline btn-sm" href="?export=csv">Export CSV</a></div>
<p>Current <strong><?=$pct?>%</strong> vs target <strong><?=$target?>%</strong> —
<?php if($needed>0):?><?=badge($needed.' more UAE national(s) needed','amber')?><?php else:?><?=badge('Target met','green')?><?php endif;?></p>
<p class="muted small">MoHRE Emiratisation quotas apply by company size/sector and skilled-role counts (commonly 2% annual growth for companies with 50+ employees in targeted activities). Confirm your exact quota and Nafis obligations with MoHRE; populate nationality for all employees first — <?=$missing?> records are missing it.</p>
<?php if(isAdmin()):?><form method="post" class="flex"><?=csrfField()?><input type="hidden" name="action" value="target">
<div class="field narrow"><label>Target %</label><input type="number" step="0.1" min="0" max="100" name="target_pct" value="<?=e($target)?>"></div>
<button class="btn btn-primary" type="submit">Save Target</button></form><?php endif;?></section>
<section class="grid grid-2">
<div class="card"><div class="section-title"><h2>By Nationality</h2></div>
<?php foreach($byNat as $nat=>$c):?><div class="list-row"><span class="grow"><strong><?=nt($nat)?></strong></span><?=badge($c.' · '.($total?round($c/$total*100,1):0).'%',isUaeNational($nat)?'green':'indigo')?></div><?php endforeach;?>
<?php if(!$byNat)echo emptyState('No employees');?></div>
<div class="card"><div class="section-title"><h2>By Department</h2></div>
<?php foreach($byDept as $dept=>$d):?><div class="list-row"><span class="grow"><strong><?=nt($dept)?></strong><br><small class="muted"><?=$d['uae']?> UAE nationals of <?=$d['total']?></small></span><?=badge(($d['total']?round($d['uae']/$d['total']*100,1):0).'%',$d['uae']?'green':'grey')?></div><?php endforeach;?></div>
</section>
<?php layout_end(); ?>
