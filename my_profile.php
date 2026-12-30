<?php
require_once __DIR__.'/inc/crud.php'; requireLogin();
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 updateRow('users',uid(),['phone'=>post('phone'),'address'=>post('address'),'city'=>post('city'),'country'=>post('country'),'emergency_contact_name'=>post('emergency_contact_name'),'emergency_contact_phone'=>post('emergency_contact_phone'),'marital_status'=>post('marital_status')]);
 if(post('new_password')){
  $u=currentUser();
  if(!password_verify(post('current_password'),$u['password']))flash('error','Current password is incorrect.');
  elseif(strlen(post('new_password'))<8)flash('error','New password must be at least 8 characters.');
  else{x("UPDATE users SET password=? WHERE id=?",[password_hash(post('new_password'),PASSWORD_BCRYPT),uid()]);flash('success','Profile and password updated.');}
 }else flash('success','Profile updated.');
 redirect('my_profile.php');}
$u=currentUser();
layout_start('My Profile','my_profile.php','Update your contact details. Job and document details are managed by HR.');
?>
<section class="card"><div class="flex"><?php if(!empty($u['profile_picture'])):?><img src="<?=e(fileUrl($u['profile_picture']))?>" alt="" style="width:68px;height:68px;border-radius:16px;object-fit:cover"><?php else:?><span class="avatar avatar-fallback" style="width:68px;height:68px;flex-basis:68px;font-size:22px"><?=e(initials($u['name']??null))?></span><?php endif;?>
<div><h2 style="margin:0"><?=nt($u['name']??null)?></h2><p class="muted"><?=e(($u['designation']??null)?:'Employee')?> · <?=e(($u['department']??null)?:'')?> · <?=e($u['email']??null)?></p><?=statusBadge($u['status']??null)?> <a class="btn btn-outline btn-sm" href="profile_photo.php">Update Photo</a> <a class="btn btn-outline btn-sm" href="id_cards.php">My ID Card</a> <a class="btn btn-outline btn-sm" href="scan.php">Scan Documents</a></div></div></section>
<form method="post"><?=csrfField()?><section class="card"><div class="section-title"><h2>Contact Details</h2></div><div class="form-grid">
<?php foreach(['phone'=>'Phone','address'=>'Address','city'=>'City','country'=>'Country','emergency_contact_name'=>'Emergency contact name','emergency_contact_phone'=>'Emergency contact phone','marital_status'=>'Marital status'] as $k=>$label):?>
<div class="field"><label><?=$label?></label><input name="<?=$k?>" value="<?=e($u[$k]??'')?>"></div><?php endforeach;?>
</div></section>
<section class="card"><div class="section-title"><h2>Change Password</h2></div><div class="form-grid">
<div class="field"><label>Current password</label><input type="password" name="current_password" autocomplete="current-password"></div>
<div class="field"><label>New password</label><input type="password" name="new_password" autocomplete="new-password" placeholder="Minimum 8 characters"></div></div>
<button class="btn btn-primary" type="submit">Save Profile</button></section></form>
<?php layout_end(); ?>
