<?php
require_once __DIR__.'/inc/crud.php'; requireStaff(); ensureV2Tables();
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 if(post('action')==='status'){updateRow('v2_grievances',(int)post('id'),['status'=>post('status'),'resolution'=>post('resolution'),'assigned_to'=>uid()]);flash('success','Request updated.');logActivity('grievance_update','Request #'.post('id').' '.post('status'));}
 redirect('grievances.php');}
$status=get('status','all');$where='1=1';$p=[];if($status!=='all'){$where='g.status=?';$p[]=$status;}
$rows=q("SELECT g.*,u.name,u.department FROM v2_grievances g JOIN users u ON u.id=g.user_id WHERE $where ORDER BY g.created_at DESC LIMIT 100",$p);
layout_start('Grievances & Requests','grievances.php','Employee requests, grievances and HR resolution tracking');
?>
<nav class="tabs"><?php foreach(['all','open','in_progress','resolved','closed','rejected'] as $s):?><a class="tab <?=$status===$s?'active':''?>" href="?status=<?=$s?>"><?=ucwords(str_replace('_',' ',$s))?></a><?php endforeach;?></nav>
<section class="grid grid-2">
<?php if(!$rows)echo '<div class="card">'.emptyState('No requests here').'</div>';?>
<?php foreach($rows as $r):?><article class="card card-hover"><div class="flex between"><h2><?=e($r['subject']??null)?></h2><?=badge(ucfirst($r['priority']),$r['priority']==='urgent'?'red':($r['priority']==='high'?'amber':'indigo'))?></div>
<p class="muted small"><?=nt($r['name']??null)?> · <?=e($r['department']??null)?> · <?=e($r['category']??null)?> · <?=dFmt($r['created_at']??null)?></p>
<p><?=nl2br(e($r['description']?:''))?></p><p><?=statusBadge($r['status']??null)?></p>
<?php if($r['resolution']):?><p class="small"><strong>Resolution:</strong> <?=e($r['resolution']??null)?></p><?php endif;?>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?=(int)$r['id']?>">
<div class="field"><label>Resolution / reply</label><textarea name="resolution"><?=e($r['resolution']??'')?></textarea></div>
<div class="flex"><select name="status" style="width:auto"><?=statusSelect(['open','in_progress','resolved','closed','rejected'],$r['status'])?></select>
<button class="btn btn-primary btn-sm" type="submit">Update Request</button></div></form></article><?php endforeach;?>
</section>
<?php layout_end(); ?>
