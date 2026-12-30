<?php
require_once __DIR__.'/inc/portal.php'; requireLogin(); ensurePortalTables();
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 if(post('action')==='send'){insertRow('internal_messages',['sender_id'=>uid(),'recipient_id'=>(int)post('receiver_id'),'receiver_id'=>(int)post('receiver_id'),'subject'=>post('subject'),'message'=>post('message'),'body'=>post('message'),'is_read'=>0,'created_at'=>gmdate('Y-m-d H:i:s')]);flash('success','Message sent.');}
 redirect('messages.php');}
if(get('read')) x("UPDATE internal_messages SET is_read=1 WHERE id=? AND recipient_id=?",[(int)get('read'),uid()]);
$inbox=q("SELECT m.*,u.name sender FROM internal_messages m JOIN users u ON u.id=m.sender_id WHERE m.recipient_id=? ORDER BY m.created_at DESC LIMIT 50",[uid()]);
$sent=q("SELECT m.*,u.name receiver FROM internal_messages m JOIN users u ON u.id=m.recipient_id WHERE m.sender_id=? ORDER BY m.created_at DESC LIMIT 20",[uid()]);
$users=q("SELECT id,name,department FROM users WHERE status='active' AND id<>? ORDER BY name",[uid()]);
$chatWith=(int)get('with'); $thread=[]; $chatUser=null;
if($chatWith){ $chatUser=q1("SELECT id,name,department,designation FROM users WHERE id=?",[$chatWith]);
  x("UPDATE internal_messages SET is_read=1 WHERE sender_id=? AND recipient_id=?",[$chatWith,uid()]);
  $thread=q("SELECT m.*,u.name sender FROM internal_messages m JOIN users u ON u.id=m.sender_id
    WHERE (m.sender_id=? AND m.recipient_id=?) OR (m.sender_id=? AND m.recipient_id=?)
    ORDER BY m.created_at,m.id LIMIT 100",[uid(),$chatWith,$chatWith,uid()]); }
layout_start('Messages','messages.php','Employee chat / messages — click a name to open chat');
?>
<?php if($chatUser):?><section class="card"><div class="section-title"><h2>💬 Chat — <?=nt($chatUser['name'])?></h2>
<a class="section-link" href="messages.php">← All messages</a></div>
<div style="max-height:460px;overflow:auto;padding:6px">
<?php if(!$thread)echo emptyState('No messages yet','Send the first message.');foreach($thread as $m): $mine=(int)$m['sender_id']===uid();?>
<div style="display:flex;justify-content:<?=$mine?'flex-end':'flex-start'?>;margin:8px 0">
<div style="max-width:75%;padding:10px 14px;border-radius:16px;<?=$mine?'background:var(--grad);color:#fff':'background:#eef0fa'?>">
<?php if(!empty($m['subject'])):?><strong><?=e($m['subject'])?></strong><br><?php endif;?>
<?=nl2br(e($m['message']??$m['body']??''))?>
<br><small style="opacity:.75"><?=e($mine?'You':$m['sender'])?> · <?=e(dtFmt($m['created_at']))?></small></div></div>
<?php endforeach;?></div>
<form method="post" class="flex mt" style="gap:8px"><?=csrfField()?><input type="hidden" name="action" value="send">
<input type="hidden" name="receiver_id" value="<?=(int)$chatUser['id']?>">
<input type="hidden" name="subject" value="Chat">
<input name="message" required placeholder="Write a message..." style="flex:1">
<button class="btn btn-primary" type="submit">Send</button></form></section><?php endif;?>
<section class="card"><div class="section-title"><h2>Compose Message</h2></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="send"><div class="form-grid">
<div class="field"><label>To</label><select name="receiver_id" required><option value="">Select person</option><?php foreach($users as $u):?><option value="<?=(int)$u['id']?>"><?=e($u['name']??null)?> · <?=e($u['department']??'')?></option><?php endforeach;?></select></div>
<div class="field"><label>Subject</label><input name="subject" required></div>
<div class="field span2"><label>Message</label><textarea name="message" required></textarea></div></div>
<button class="btn btn-primary" type="submit">Send Message</button></form></section>
<section class="grid grid-2"><div class="card"><div class="section-title"><h2>Inbox</h2></div>
<?php if(!$inbox)echo emptyState('Inbox is empty');foreach($inbox as $m):?><article class="list-row" style="align-items:flex-start"><span class="avatar avatar-fallback"><?=e(initials($m['sender']??null))?></span>
<span class="grow"><a href="messages.php?with=<?=(int)$m['sender_id']?>"><strong><?=e($m['subject']??null)?></strong></a> <?php if(!$m['is_read'])echo badge('New','indigo');?><br><small class="muted"><?=e($m['sender']??null)?> · <?=e(dtFmt($m['created_at']??null))?></small><p><?=nl2br(e($m['message']??null))?></p></span>
<?php if(!$m['is_read']):?><a class="btn btn-outline btn-sm" href="?read=<?=(int)$m['id']?>">Mark read</a><?php endif;?></article><?php endforeach;?></div>
<div class="card"><div class="section-title"><h2>Sent</h2></div>
<?php if(!$sent)echo emptyState('No sent messages');foreach($sent as $m):?><div class="list-row"><span class="grow"><strong><?=e($m['subject']??null)?></strong><br><small class="muted">To <?=e($m['receiver']??null)?> · <?=e(dtFmt($m['created_at']??null))?></small></span><?=badge($m['is_read']?'Read':'Unread',$m['is_read']?'green':'grey')?></div><?php endforeach;?></div></section>
<?php layout_end(); ?>
