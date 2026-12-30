<?php
require_once __DIR__.'/inc/crud.php'; requireStaff(); ensureV2Tables();
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck(); if(!isAdmin()){flash('error','Only HR/admin can manage holidays.');redirect('holidays.php');}
 if(post('action')==='add'){insertRow('v2_holidays',['company_id'=>$_SESSION['company_id']??1,'name'=>post('name'),'holiday_date'=>post('holiday_date'),'type'=>post('type'),'description'=>post('description')]);flash('success','Holiday added.');}
 if(post('action')==='delete'){x("DELETE FROM v2_holidays WHERE id=?",[(int)post('id')]);flash('success','Holiday deleted.');}
 redirect('holidays.php');}
$rows=q("SELECT * FROM v2_holidays ORDER BY holiday_date");
layout_start('Holidays','holidays.php','UAE public holidays and company holidays');
?>
<?php if(isAdmin()):?><section class="card"><div class="section-title"><h2>Add Holiday</h2></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="add"><div class="form-grid-3">
<div class="field"><label>Holiday name</label><input name="name" required placeholder="Eid Al Fitr"></div>
<div class="field"><label>Date</label><input type="date" name="holiday_date" required></div>
<div class="field"><label>Type</label><select name="type"><option>Public</option><option>Company</option><option>Optional</option></select></div>
<div class="field span2"><label>Description</label><input name="description"></div></div>
<button class="btn btn-primary" type="submit">Add Holiday</button></form></section><?php endif;?>
<section class="grid grid-3">
<?php if(!$rows)echo '<div class="card">'.emptyState('No holidays added yet','Add UAE public holidays for leave and attendance planning.').'</div>';?>
<?php foreach($rows as $r):$ht=strtotime((string)($r['holiday_date']??''));?><article class="card card-hover"><div class="flex between"><h2><?=nt($r['name']??null)?></h2><?=badge($r['type'])?></div>
<div class="flex" style="gap:14px;align-items:center;margin:10px 0"><span class="date-circle"><strong><?=$ht?date('j',$ht):'—'?></strong><small><?=$ht?date('M',$ht):''?></small><small><?=$ht?date('Y',$ht):''?></small></span><div><div style="font-size:20px;font-weight:800"><?=dFmt($r['holiday_date']??null)?></div><p class="muted" style="margin:2px 0"><?=e($ht?date('l',$ht):'')?><?=!empty($r['description'])?' · '.e($r['description']):''?></p></div></div>
<?php if(isAdmin()):?><form method="post"><?=csrfField()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><button class="btn btn-outline btn-sm" style="color:var(--red)" data-confirm="Delete this holiday?" type="submit">Delete</button></form><?php endif;?></article><?php endforeach;?>
</section>
<?php layout_end(); ?>
