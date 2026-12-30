<?php
require_once __DIR__.'/inc/crud.php'; requireStaff();
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck(); if(!isAdmin()){flash('error','Only HR/admin can change departments.');redirect('departments.php');}
 $act=post('action');
 if($act==='save'){ $id=(int)post('id'); $name=trim(post('name')); if(!$name) flash('error','Department name is required.');
  elseif($id){$old=q1("SELECT name FROM departments WHERE id=?",[$id]); updateRow('departments',$id,['name'=>$name,'description'=>post('description')]); if($old&&$old['name']!==$name)x("UPDATE users SET department=? WHERE department=?",[$name,$old['name']]); flash('success','Department updated.');}
  else{insertRow('departments',['company_id'=>$_SESSION['company_id']??1,'name'=>$name,'description'=>post('description')]); flash('success','Department added.');}}
 if($act==='delete'){ $id=(int)post('id'); $d=q1("SELECT name FROM departments WHERE id=?",[$id]); $c=$d?(int)qv("SELECT COUNT(*) FROM users WHERE department=?",[$d['name']]):0;
  if($c) flash('error',"Cannot delete: $c employees are assigned to this department."); else{x("DELETE FROM departments WHERE id=?",[$id]); flash('success','Department deleted.');}}
 redirect('departments.php');}
$rows=q("SELECT d.*,(SELECT COUNT(*) FROM users u WHERE u.department=d.name AND u.role='employee' AND u.status='active') emp FROM departments d ORDER BY d.name");
$edit=get('edit')?q1("SELECT * FROM departments WHERE id=?",[(int)get('edit')]):null;
layout_start('Departments','departments.php',count($rows).' departments');
?>
<section class="grid grid-3"><?php foreach($rows as $d):?><article class="card card-hover"><h2><?=nt($d['name']??null)?></h2><p class="muted"><?=e(($d['description']??null)?:'No description')?></p><div class="kpi-value" style="font-size:26px"><?=e($d['emp']??null)?></div><p class="muted small">Active employees</p>
<?php if(isAdmin()):?><div class="flex"><a class="btn btn-outline btn-sm" href="?edit=<?=(int)$d['id']?>">Edit</a><form method="post"><?=csrfField()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$d['id']?>"><button class="btn btn-outline btn-sm" style="color:var(--red)" data-confirm="Delete this department?" type="submit">Delete</button></form></div><?php endif;?></article><?php endforeach;?></section>
<?php if(isAdmin()):?><section class="card"><div class="section-title"><h2><?=$edit?'Edit Department':'Add Department'?></h2></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=e($edit['id']??'')?>">
<div class="form-grid"><div class="field"><label>Name *</label><input name="name" required value="<?=nt($edit['name']??'')?>"></div>
<div class="field"><label>Description</label><input name="description" value="<?=e($edit['description']??'')?>"></div></div>
<button class="btn btn-primary" type="submit"><?=$edit?'Save Changes':'Add Department'?></button></form></section><?php endif;?>
<?php layout_end(); ?>
