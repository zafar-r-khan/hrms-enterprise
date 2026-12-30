<?php
require_once __DIR__.'/inc/crud.php'; requireStaff();
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck(); if(!isAdmin()){flash('error','Only HR/admin can change branches.');redirect('branches.php');}
 $act=post('action');
 if($act==='save'){ $id=(int)post('id'); if(!trim(post('name')))flash('error','Branch name is required.');
  else{$vals=['name'=>post('name'),'address'=>post('address'),'city'=>post('city'),'country'=>post('country'),'phone'=>post('phone'),'email'=>post('email'),'manager_name'=>post('manager_name'),'status'=>post('status','active')];
  if($id){updateRow('branches',$id,$vals);flash('success','Branch updated.');}
  else{insertRow('branches',['company_id'=>$_SESSION['company_id']??1]+$vals);flash('success','Branch added.');}}}
 if($act==='delete'){ $id=(int)post('id'); $c=(int)qv("SELECT COUNT(*) FROM users WHERE branch_id=?",[$id]);
  if($c)flash('error',"Cannot delete: $c users are assigned to this branch."); else{x("DELETE FROM branches WHERE id=?",[$id]);flash('success','Branch deleted.');}}
 redirect('branches.php');}
$rows=q("SELECT b.*,(SELECT COUNT(*) FROM users u WHERE u.branch_id=b.id AND u.role='employee' AND u.status='active') emp FROM branches b ORDER BY b.name");
$edit=get('edit')?q1("SELECT * FROM branches WHERE id=?",[(int)get('edit')]):null;
layout_start('Branches','branches.php',count($rows).' branches');
?>
<section class="grid grid-2"><?php foreach($rows as $b):?><article class="card card-hover"><div class="flex between"><h2><?=nt($b['name']??null)?></h2><?=statusBadge($b['status']??'active')?></div>
<p class="muted"><?=e(trim(($b['address']??'').' '.($b['city']??'').' '.($b['country']??''))?:'No address')?></p>
<div class="kpi-value" style="font-size:26px"><?=e($b['emp']??null)?></div><p class="muted small">Active employees · Manager <?=e(($b['manager_name']??null)?:'—')?></p>
<?php if(isAdmin()):?><div class="flex"><a class="btn btn-outline btn-sm" href="?edit=<?=(int)$b['id']?>">Edit</a><form method="post"><?=csrfField()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$b['id']?>"><button class="btn btn-outline btn-sm" style="color:var(--red)" data-confirm="Delete this branch?" type="submit">Delete</button></form></div><?php endif;?></article><?php endforeach;?></section>
<?php if(isAdmin()):?><section class="card"><div class="section-title"><h2><?=$edit?'Edit Branch':'Add Branch'?></h2></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=e($edit['id']??'')?>"><div class="form-grid">
<?php foreach(['name'=>'Name *','address'=>'Address','city'=>'City','country'=>'Country','phone'=>'Phone','email'=>'Email','manager_name'=>'Manager name'] as $k=>$label):?>
<div class="field"><label><?=$label?></label><input name="<?=$k?>" value="<?=e($edit[$k]??'')?>" <?=$k==='name'?'required':''?>></div><?php endforeach;?>
<div class="field"><label>Status</label><select name="status"><?php foreach(['active','inactive'] as $s):?><option <?=($edit['status']??'active')===$s?'selected':''?>><?=$s?></option><?php endforeach;?></select></div>
</div><button class="btn btn-primary" type="submit"><?=$edit?'Save Changes':'Add Branch'?></button></form></section><?php endif;?>
<?php layout_end(); ?>
