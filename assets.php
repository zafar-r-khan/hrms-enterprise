<?php
require_once __DIR__.'/inc/hr_history.php'; requireStaff(); ensureV2Tables();
$has=tableExists('company_assets'); $hasAssign=tableExists('asset_assignments');
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck(); if(!isAdmin()){flash('error','Only HR/admin can manage assets.');redirect('assets.php');}
 if(post('action')==='add'&&$has){insertRow('company_assets',['company_id'=>$_SESSION['company_id']??1,'name'=>post('name'),'asset_name'=>post('name'),'category'=>post('category'),'serial_number'=>post('serial_number'),'purchase_date'=>post('purchase_date'),'purchase_cost'=>post('purchase_cost'),'status'=>post('status','available'),'location'=>post('location')]);flash('success','Asset added.');}
 if(post('action')==='assign'&&$hasAssign){insertRaw('asset_assignments',['asset_id'=>post('asset_id'),'employee_id'=>post('employee_id'),'user_id'=>post('employee_id'),'assigned_date'=>post('assigned_date',date('Y-m-d'))?:date('Y-m-d'),'assigned_by'=>uid(),'status'=>'assigned']);if($has)updateRow('company_assets',(int)post('asset_id'),['status'=>'assigned']);flash('success','Asset assigned on '.dFmt(post('assigned_date')).'.');}
 if(post('action')==='return'&&$hasAssign){$aid=(int)post('id');$a=q1("SELECT * FROM asset_assignments WHERE id=?",[$aid]);updateRaw('asset_assignments',$aid,['status'=>'returned','return_date'=>post('return_date',date('Y-m-d'))?:date('Y-m-d'),'returned_date'=>post('return_date',date('Y-m-d'))?:date('Y-m-d'),'condition_notes'=>trim((string)post('condition_notes'))]);if($has&&$a&&!empty($a['asset_id']))updateRow('company_assets',(int)$a['asset_id'],['status'=>'available']);flash('success','Asset returned / clearance updated.');}
 if(post('action')==='delete'&&$has){x("DELETE FROM company_assets WHERE id=?",[(int)post('id')]);flash('success','Asset deleted.');}
 redirect('assets.php');}
$rows=$has?q("SELECT * FROM company_assets ORDER BY id DESC LIMIT 100"):[];
$assign=$hasAssign?q("SELECT a.*,u.name emp,c.name asset_name2 FROM asset_assignments a LEFT JOIN users u ON u.id=a.employee_id LEFT JOIN company_assets c ON c.id=a.asset_id ORDER BY a.id DESC LIMIT 50"):[];
layout_start('Company Assets','assets.php','Laptops, phones, equipment and assignments');
?>
<?php if(isAdmin()):?><section class="grid grid-2"><div class="card"><div class="section-title"><h2>Add Asset</h2></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="add"><div class="form-grid">
<div class="field"><label>Asset name</label><input name="name" required placeholder="Dell Laptop"></div>
<div class="field"><label>Category</label><input name="category" placeholder="IT Equipment"></div>
<div class="field"><label>Serial number</label><input name="serial_number"></div>
<div class="field"><label>Location</label><input name="location" placeholder="Abu Dhabi Office"></div>
<div class="field"><label>Purchase date</label><input type="date" name="purchase_date"></div>
<div class="field"><label>Purchase cost (AED)</label><input type="number" step="0.01" name="purchase_cost"></div></div>
<button class="btn btn-primary" type="submit">Add Asset</button></form></div>
<div class="card"><div class="section-title"><h2>Assign Asset</h2></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="assign"><div class="form-grid">
<div class="field"><label>Asset</label><select name="asset_id" required><option value="">Select asset</option><?php foreach($rows as $r):?><option value="<?=(int)$r['id']?>"><?=e($r['name']??$r['asset_name']??'Asset')?> · <?=e($r['serial_number']??'')?></option><?php endforeach;?></select></div>
<div class="field"><label>Employee</label><select name="employee_id" required><?=empOptions()?></select></div>
<div class="field"><label>Assigned date</label><input type="date" name="assigned_date" value="<?=date('Y-m-d')?>"></div></div>
<button class="btn btn-primary" type="submit">Assign Asset</button></form></div></section><?php endif;?>
<section class="grid grid-3">
<?php if(!$rows)echo '<div class="card">'.emptyState('No assets yet').'</div>';?>
<?php foreach($rows as $r):?><article class="card card-hover"><div class="flex between"><h2><?=nt($r['name']??$r['asset_name']??'Asset')?></h2><?=statusBadge($r['status']??'available')?></div>
<p class="muted"><?=e($r['category']??'')?> · <?=e($r['location']??'')?></p><p class="small">Serial: <?=e($r['serial_number']??'—')?><br>Cost: <?=e(money($r['purchase_cost']??0))?></p>
<?php if(isAdmin()):?><form method="post"><?=csrfField()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><button class="btn btn-outline btn-sm" style="color:var(--red)" data-confirm="Delete this asset?" type="submit">Delete</button></form><?php endif;?></article><?php endforeach;?>
</section>
<section class="card"><div class="section-title"><h2>Assignments</h2></div>
<?php if(!$assign)echo emptyState('No asset assignments');foreach($assign as $a):$ret=assetIsReturned($a);?><div class="list-row"><span class="grow"><strong><?=e($a['asset_name2']?:'Asset')?></strong><br><small class="muted">Assigned to <?=e($a['emp']?:'—')?> · <?=dFmt(assetAssignDate($a))?><?=$ret?' · Returned '.dFmt(assetReturnDate($a)):''?></small></span><?=badge($ret?'Returned':'With employee',$ret?'green':'amber')?>
<?php if(isAdmin()&&!$ret):?><form method="post" class="flex"><?=csrfField()?><input type="hidden" name="action" value="return"><input type="hidden" name="id" value="<?=(int)$a['id']?>"><input type="date" name="return_date" value="<?=date('Y-m-d')?>" style="width:auto"><button class="btn btn-outline btn-sm" type="submit">Mark Returned</button></form><?php endif;?></div><?php endforeach;?></section>
<?php layout_end(); ?>
