<?php
require_once __DIR__.'/inc/crud.php'; requireLogin();
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck(); if(!isAdmin()){flash('error','Only HR/admin can publish announcements.');redirect('announcements.php');}
 if(post('action')==='create'){insertRow('announcements',['company_id'=>$_SESSION['company_id']??1,'title'=>post('title'),'content'=>post('content'),'priority'=>post('priority','normal'),'target_audience'=>post('target_audience','all'),'created_by'=>uid(),'expires_at'=>post('expires_at')?:null,'is_active'=>1]);flash('success','Announcement published.');}
 if(post('action')==='delete'){x("DELETE FROM announcements WHERE id=?",[(int)post('id')]);flash('success','Announcement deleted.');}
 redirect('announcements.php');}
$rows=q("SELECT a.*,u.name author FROM announcements a LEFT JOIN users u ON u.id=a.created_by ".(hasCol('announcements','is_active')?"WHERE a.is_active=1 AND (a.expires_at IS NULL OR a.expires_at>=CURDATE()) ":'')."ORDER BY a.created_at DESC LIMIT 50");
layout_start('Announcements','announcements.php','Company news and notices');
?>
<?php if(isAdmin()):?><section class="card"><div class="section-title"><h2>Publish Announcement</h2></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="create"><div class="form-grid">
<div class="field"><label>Title</label><input name="title" required></div>
<div class="field"><label>Priority</label><select name="priority"><?php foreach(['normal','high','urgent'] as $p):?><option><?=$p?></option><?php endforeach;?></select></div>
<div class="field"><label>Audience</label><select name="target_audience"><?php foreach(['all','employees','managers','hr'] as $a):?><option><?=$a?></option><?php endforeach;?></select></div>
<div class="field"><label>Expires</label><input type="date" name="expires_at"></div>
<div class="field span2"><label>Message</label><textarea name="content" required></textarea></div></div>
<button class="btn btn-primary" type="submit">Publish</button></form></section><?php endif;?>
<section class="grid grid-2">
<?php if(!$rows)echo '<div class="card">'.emptyState('No announcements yet').'</div>';?>
<?php foreach($rows as $a):?><article class="card card-hover"><div class="flex between"><h2><?=e($a['title']??null)?></h2><?=badge(ucfirst((string)($a['priority']??'normal')),($a['priority']??'')==='urgent'?'red':(($a['priority']??'')==='high'?'amber':'indigo'))?></div>
<p><?=nl2br(e($a['content']??null))?></p><p class="muted small"><?=e(($a['author']??null)?:'HR')?> · <?=dFmt($a['created_at']??null)?> · <?=e(ucfirst((string)($a['target_audience']??'all')))?></p>
<?php if(isAdmin()):?><form method="post"><?=csrfField()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$a['id']?>"><button class="btn btn-outline btn-sm" style="color:var(--red)" data-confirm="Delete this announcement?" type="submit">Delete</button></form><?php endif;?></article><?php endforeach;?>
</section>
<?php layout_end(); ?>
