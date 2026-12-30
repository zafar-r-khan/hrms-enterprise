<?php
require_once __DIR__.'/inc/compliance.php'; requireStaff(); ensureComplianceTables();
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 if(post('action')==='mark'){
  $emp=(int)post('employee_id'); $key=(string)post('item_key'); $st=(string)post('status');
  if($emp&&isset(complianceItems()[$key])&&in_array($st,['done','pending','na'],true)){
   $data=['company_id'=>$_SESSION['company_id']??1,'employee_id'=>$emp,'item_key'=>$key,'status'=>$st,
          'note'=>post('note')?:null,'verified_by'=>uid(),'verified_at'=>$st==='pending'?null:gmdate('Y-m-d H:i:s')];
   try{
     x("INSERT INTO v2_onboarding (company_id,employee_id,item_key,status,note,verified_by,verified_at) VALUES (?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE status=VALUES(status),note=VALUES(note),verified_by=VALUES(verified_by),verified_at=VALUES(verified_at)",
       [$data['company_id'],$emp,$key,$st,$data['note'],uid(),$data['verified_at']]);
     flash('success','Compliance item updated.');
     logActivity('compliance_mark',ucfirst($key).' = '.$st.' for employee #'.$emp);
   }catch(Throwable $e){ flash('error','Could not update: '.$e->getMessage()); }
  }
  redirect('compliance.php?id='.$emp);
 }
 redirect('compliance.php');
}
$docs=docsByEmployee(); $manual=manualCompliance();
$emps=q("SELECT u.*,b.name branch_name FROM users u LEFT JOIN branches b ON b.id=u.branch_id WHERE u.role='employee' AND u.status='active' ORDER BY u.name");
$rows=[];
foreach($emps as $u){ $c=complianceFor($u,$docs[(int)$u['id']]??[],$manual[(int)$u['id']]??[]); $rows[]=['u'=>$u,'c'=>$c]; }
// Missing-documents report (CSV)
if(get('export')==='missing'){
 header('Content-Type: text/csv; charset=utf-8');
 header('Content-Disposition: attachment; filename="missing-documents-'.date('Ymd').'.csv"');
 $out=fopen('php://output','w');
 fputcsv($out,['Employee ID','Name','Department','Branch','Compliance %','Missing items']);
 foreach($rows as $r) if($r['c']['missing'])
   fputcsv($out,[employeeCode($r['u']),$r['u']['name']??'',$r['u']['department']??'',$r['u']['branch_name']??'',$r['c']['percent'],implode('; ',$r['c']['missing'])]);
 fclose($out); exit;
}
$detailId=(int)get('id');
$detail=null; foreach($rows as $r) if((int)$r['u']['id']===$detailId) $detail=$r;
$avg=$rows?round(array_sum(array_column(array_column($rows,'c'),'percent'))/count($rows)):0;
$full=count(array_filter($rows,fn($r)=>$r['c']['percent']>=100));
$incomplete=count($rows)-$full;
layout_start('Registration & Compliance','compliance.php','UAE onboarding checklist — passport, visa, Emirates ID, labour card, photo, IBAN, signed contract');
pageActions('<a class="btn btn-outline" href="scan.php">Scan Document</a><a class="btn btn-primary" href="compliance.php?export=missing">Missing Docs Report (CSV)</a>');
?>
<section class="grid grid-3 mb">
<div class="kpi"><div class="kpi-label">Average compliance</div><div class="kpi-value"><?=$avg?>%</div><div class="kpi-sub"><?=count($rows)?> active employees</div></div>
<div class="kpi"><div class="kpi-label">Fully compliant</div><div class="kpi-value"><?=$full?></div><div class="kpi-sub good">All UAE items complete</div></div>
<div class="kpi"><div class="kpi-label">Incomplete</div><div class="kpi-value"><?=$incomplete?></div><div class="kpi-sub warn">Missing documents / details</div></div>
</section>
<?php if($detail): $u=$detail['u']; $c=$detail['c']; ?>
<section class="card"><div class="section-title"><h2><?=nt($u['name']??null)?> — Onboarding Checklist</h2><?=complianceBadge($c['percent'])?></div>
<p class="muted"><?=e(employeeCode($u))?> · <?=e(($u['designation']??null)?:'Employee')?> · <?=e(($u['department']??null)?:'—')?> · <?=e(($u['branch_name']??null)?:'—')?> · <?=$c['done']?> of <?=$c['total']?> items complete</p>
<?=complianceBar($c['percent'])?>
<div class="table-wrap mt"><table><thead><tr><th>Required item</th><th>Status</th><th>Source / Expiry</th><th class="right">HR verification</th></tr></thead><tbody>
<?php foreach($c['items'] as $key=>$it):?>
<tr><td><strong><?=e($it['label'])?></strong><br><small class="muted"><?=e($it['hint'])?></small></td>
<td><?=$it['na']?badge('Not applicable','grey'):($it['done']?badge('Complete','green'):badge('Missing','red'))?></td>
<td><?=e($it['source']?:'—')?><?php if($it['expiry']):?><br><small class="muted">Expiry <?=dFmt($it['expiry'])?></small> <?=expiryBadge($it['expiry'])?><?php endif;?></td>
<td class="right"><form method="post" class="flex" style="justify-content:flex-end;gap:6px"><?=csrfField()?>
<input type="hidden" name="action" value="mark"><input type="hidden" name="employee_id" value="<?=(int)$u['id']?>"><input type="hidden" name="item_key" value="<?=e($key)?>">
<select name="status" style="width:auto">
<option value="done"<?=($it['manual']['status']??'')==='done'?' selected':''?>>Verified / Done</option>
<option value="pending"<?=empty($it['manual'])||($it['manual']['status']??'')==='pending'?' selected':''?>>Pending</option>
<option value="na"<?=($it['manual']['status']??'')==='na'?' selected':''?>>Not applicable</option></select>
<input name="note" placeholder="Note" value="<?=e($it['manual']['note']??'')?>" style="width:130px">
<button class="btn btn-outline btn-sm" type="submit">Save</button></form></td></tr>
<?php endforeach;?></tbody></table></div>
<p class="mt flex" style="gap:8px;flex-wrap:wrap">
<a class="btn btn-outline btn-sm" href="scan.php?employee_id=<?=(int)$u['id']?>">Scan / Upload Document</a>
<a class="btn btn-outline btn-sm" href="profile_photo.php?id=<?=(int)$u['id']?>">Update Photo</a>
<a class="btn btn-outline btn-sm" href="id_cards.php?id=<?=(int)$u['id']?>">ID Card</a>
<a class="btn btn-outline btn-sm" href="employee_edit.php?id=<?=(int)$u['id']?>">Edit UAE Details</a>
<a class="btn btn-outline btn-sm" href="compliance.php">← All employees</a></p></section>
<?php endif;?>
<?php
$search=strtolower(trim((string)get('q'))); $filter=(string)get('filter','all');
$shown=array_filter($rows,function($r) use ($search,$filter){
 if($filter==='incomplete'&&$r['c']['percent']>=100) return false;
 if($filter==='complete'&&$r['c']['percent']<100) return false;
 if($search!==''&&!str_contains(strtolower(($r['u']['name']??'').' '.($r['u']['department']??'').' '.employeeCode($r['u'])),$search)) return false;
 return true;
});
?>
<section class="card"><form method="get" class="flex" style="gap:8px;flex-wrap:wrap">
<input name="q" placeholder="Search name, ID, department" value="<?=e(get('q'))?>" style="flex:1;min-width:200px">
<select name="filter" style="width:auto"><option value="all"<?=$filter==='all'?' selected':''?>>All employees</option>
<option value="incomplete"<?=$filter==='incomplete'?' selected':''?>>Incomplete only</option>
<option value="complete"<?=$filter==='complete'?' selected':''?>>Complete only</option></select>
<button class="btn btn-primary" type="submit">Filter</button>
<a class="btn btn-outline" href="compliance.php">Reset</a></form>
<div class="table-wrap mt"><table><thead><tr><th>Employee</th><th>Department / Branch</th><th>Compliance</th><th>Missing items</th><th class="right">Action</th></tr></thead><tbody>
<?php if(!$shown):?><tr><td colspan="5"><?=emptyState('No employees match')?></td></tr><?php endif;?>
<?php foreach($shown as $r): $u=$r['u']; $c=$r['c'];?>
<tr><td><div class="flex"><?=avatar($u)?><span><strong><?=nt($u['name']??null)?></strong><br><small class="muted"><?=e(employeeCode($u))?></small></span></div></td>
<td><?=e(($u['department']??null)?:'—')?><br><small class="muted"><?=e(($u['branch_name']??null)?:'—')?></small></td>
<td><?=complianceBar($c['percent'])?><small class="muted"><?=$c['percent']?>% · <?=$c['done']?>/<?=$c['total']?></small></td>
<td><?php if($c['missing']){ foreach($c['missing'] as $m) echo badge($m,'amber').' '; } else { echo badge('Complete','green'); } ?></td>
<td class="right" style="white-space:nowrap"><a class="btn btn-outline btn-sm" href="compliance.php?id=<?=(int)$u['id']?>">Checklist</a>
<a class="btn btn-outline btn-sm" href="scan.php?employee_id=<?=(int)$u['id']?>">Scan</a></td></tr>
<?php endforeach;?></tbody></table></div></section>
<?php layout_end(); ?>
