<?php
require_once __DIR__.'/inc/compliance.php'; requireLogin(); ensureComplianceTables();
$targetId=isStaff()?(int)(post('employee_id')?:get('id')?:uid()):uid();
$emp=q1("SELECT u.*,b.name branch_name FROM users u LEFT JOIN branches b ON b.id=u.branch_id WHERE u.id=?",[$targetId]);
if(!$emp){ flash('error','Employee not found.'); redirect(isStaff()?'employees.php':'my_profile.php'); }
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 try{
  $path=null;
  if(post('cropped')) $path=saveDataUrlImage((string)post('cropped'),'profiles');
  if(!$path) $path=saveUpload('photo','profiles',['jpg','jpeg','png','webp'],5);
  if(!$path) throw new RuntimeException('Please take / choose a photo first.');
  setProfilePhoto($targetId,$path);
  logActivity('photo_update','Profile photo updated for employee #'.$targetId);
  flash('success','Profile photo updated for '.($emp['name']??'employee').'. ID card par bhi yahi photo aayegi.');
 }catch(Throwable $e){ flash('error',$e->getMessage()); }
 redirect('profile_photo.php'.(isStaff()?'?id='.$targetId:''));
}
layout_start('Profile Photo','profile_photo.php','Upload / camera photo with square crop preview — used on ID card and profile');
?>
<section class="card"><div class="flex">
<?php if(!empty($emp['profile_picture'])):?><img src="<?=e(fileUrl($emp['profile_picture']))?>" alt="" style="width:84px;height:84px;border-radius:16px;object-fit:cover">
<?php else:?><span class="avatar avatar-fallback" style="width:84px;height:84px;flex-basis:84px;font-size:28px"><?=e(initials($emp['name']??null))?></span><?php endif;?>
<div><h2 style="margin:0"><?=nt($emp['name']??null)?></h2>
<p class="muted"><?=e(employeeCode($emp))?> · <?=e(($emp['designation']??null)?:'Employee')?> · <?=e(($emp['department']??null)?:'—')?></p>
<a class="btn btn-outline btn-sm" href="id_cards.php?id=<?=(int)$emp['id']?>">View ID Card</a></div></div></section>

<section class="card"><div class="section-title"><h2><?=isStaff()&&$targetId!==uid()?'Update Employee Photo':'Update My Photo'?></h2></div>
<form method="post" enctype="multipart/form-data" id="photoForm"><?=csrfField()?>
<input type="hidden" name="employee_id" value="<?=(int)$targetId?>">
<input type="hidden" name="cropped" id="croppedInput">
<div class="form-grid">
<div class="field"><label>Take photo / choose image</label>
<input type="file" name="photo" id="photoInput" accept="image/*" capture="user">
<small class="muted">The front camera will open on mobile. JPG/PNG/WebP, max 5MB.</small></div>
<div class="field"><label>Zoom (crop adjust)</label>
<input type="range" id="zoom" min="1" max="3" step="0.01" value="1">
<small class="muted">Drag the photo to set its position, then press Save.</small></div>
</div>
<div style="display:flex;gap:20px;flex-wrap:wrap;align-items:flex-start;margin:10px 0 16px">
<canvas id="cropCanvas" width="320" height="320" style="width:280px;height:280px;border-radius:16px;border:1px dashed var(--border-strong);background:#eef0fa;cursor:move;touch-action:none"></canvas>
<div><div class="muted" style="margin-bottom:8px">Preview (ID card size)</div>
<canvas id="previewCanvas" width="192" height="232" style="width:96px;height:116px;border-radius:12px;border:1px solid var(--border);background:#eef0fa"></canvas></div>
</div>
<button class="btn btn-primary" type="submit">Save Photo</button>
<a class="btn btn-outline" href="<?=isStaff()?'employee.php?id='.(int)$targetId:'my_profile.php'?>">Cancel</a>
</form></section>
<script>
(function(){
 var input=document.getElementById('photoInput'),zoom=document.getElementById('zoom'),
     cv=document.getElementById('cropCanvas'),ctx=cv.getContext('2d'),
     pv=document.getElementById('previewCanvas'),pctx=pv.getContext('2d'),
     img=new Image(),loaded=false,ox=0,oy=0,drag=null;
 function draw(){
   ctx.fillStyle='#eef0fa';ctx.fillRect(0,0,320,320);
   pctx.fillStyle='#eef0fa';pctx.fillRect(0,0,192,232);
   if(!loaded){ctx.fillStyle='#667085';ctx.font='15px sans-serif';ctx.textAlign='center';ctx.fillText('Choose a photo',160,165);return;}
   var base=Math.max(320/img.width,320/img.height)*parseFloat(zoom.value),
       w=img.width*base,h=img.height*base,
       x=(320-w)/2+ox,y=(320-h)/2+oy;
   ctx.drawImage(img,x,y,w,h);
   pctx.drawImage(cv,0,0,320,320,0,0,192,232);
 }
 input.addEventListener('change',function(){
   var f=this.files[0]; if(!f)return;
   img.onload=function(){loaded=true;ox=0;oy=0;zoom.value=1;draw();};
   img.src=URL.createObjectURL(f);
 });
 zoom.addEventListener('input',draw);
 function pos(e){var r=cv.getBoundingClientRect(),t=e.touches?e.touches[0]:e;
   return {x:(t.clientX-r.left)*320/r.width,y:(t.clientY-r.top)*320/r.height};}
 cv.addEventListener('pointerdown',function(e){drag=pos(e);cv.setPointerCapture(e.pointerId);});
 cv.addEventListener('pointermove',function(e){if(!drag)return;var p=pos(e);ox+=p.x-drag.x;oy+=p.y-drag.y;drag=p;draw();});
 cv.addEventListener('pointerup',function(){drag=null;});
 document.getElementById('photoForm').addEventListener('submit',function(){
   if(loaded) document.getElementById('croppedInput').value=cv.toDataURL('image/jpeg',0.9);
 });
 draw();
})();
</script>
<?php layout_end(); ?>
