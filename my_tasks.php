<?php
require_once __DIR__.'/inc/crud.php'; requireLogin(); ensureV2Tables();
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 $t=q1("SELECT id FROM v2_tasks WHERE id=? AND assigned_to=?",[(int)post('id'),uid()]);
 if($t){updateRow('v2_tasks',(int)post('id'),['status'=>post('status')]);flash('success','Task updated.');}
 redirect('my_tasks.php');}
$rows=q("SELECT t.*,b.name assigner FROM v2_tasks t LEFT JOIN users b ON b.id=t.assigned_by WHERE t.assigned_to=? ORDER BY t.status='completed',t.due_date",[uid()]);
layout_start('My Tasks','my_tasks.php','Work assigned to you');
?>
<section class="grid grid-2">
<?php if(!$rows)echo '<div class="card">'.emptyState('No tasks assigned','Enjoy the clear desk.').'</div>';?>
<?php foreach($rows as $t):?><article class="card card-hover"><div class="flex between"><h2><?=e($t['title']??null)?></h2><?=badge(ucfirst($t['priority']),$t['priority']==='urgent'?'red':($t['priority']==='high'?'amber':'indigo'))?></div>
<p class="muted"><?=e($t['description']?:'')?></p><p class="small">Due <?=dFmt($t['due_date']??null)?> · Assigned by <?=e($t['assigner']?:'HR')?> · <?=statusBadge($t['status']??null)?></p>
<form method="post" class="flex"><?=csrfField()?><input type="hidden" name="id" value="<?=(int)$t['id']?>">
<select name="status" style="width:auto"><?=statusSelect(['pending','in_progress','completed'],$t['status'])?></select>
<button class="btn btn-primary btn-sm" type="submit">Update</button></form></article><?php endforeach;?>
</section>
<?php layout_end(); ?>
