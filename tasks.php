<?php
require_once __DIR__.'/inc/crud.php'; requireStaff(); ensureV2Tables();
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 if(post('action')==='add'){insertRow('v2_tasks',['company_id'=>$_SESSION['company_id']??1,'title'=>post('title'),'description'=>post('description'),'assigned_to'=>post('assigned_to'),'assigned_by'=>uid(),'priority'=>post('priority'),'status'=>'pending','due_date'=>post('due_date')]);flash('success','Task assigned.');}
 if(post('action')==='status'){updateRow('v2_tasks',(int)post('id'),['status'=>post('status')]);flash('success','Task status updated.');}
 if(post('action')==='delete'&&isAdmin()){x("DELETE FROM v2_tasks WHERE id=?",[(int)post('id')]);flash('success','Task deleted.');}
 redirect('tasks.php');}
$status=get('status','all');$where='1=1';$p=[];if($status!=='all'){$where='t.status=?';$p[]=$status;}
$rows=q("SELECT t.*,u.name assignee,b.name assigner FROM v2_tasks t JOIN users u ON u.id=t.assigned_to LEFT JOIN users b ON b.id=t.assigned_by WHERE $where ORDER BY t.due_date,t.id DESC LIMIT 100",$p);
layout_start('Tasks & Work Assignments','tasks.php','Assign work and track completion');
?>
<nav class="tabs"><?php foreach(['all','pending','in_progress','completed'] as $s):?><a class="tab <?=$status===$s?'active':''?>" href="?status=<?=$s?>"><?=ucwords(str_replace('_',' ',$s))?></a><?php endforeach;?></nav>
<section class="card"><div class="section-title"><h2>Assign Task</h2></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="add"><div class="form-grid">
<div class="field"><label>Task title</label><input name="title" required></div>
<div class="field"><label>Assign to</label><select name="assigned_to" required><?=empOptions()?></select></div>
<div class="field"><label>Priority</label><select name="priority"><?=statusSelect(['low','medium','high','urgent'],'medium')?></select></div>
<div class="field"><label>Due date</label><input type="date" name="due_date"></div>
<div class="field span2"><label>Description</label><textarea name="description"></textarea></div></div>
<button class="btn btn-primary" type="submit">Assign Task</button></form></section>
<section class="grid grid-2">
<?php if(!$rows)echo '<div class="card">'.emptyState('No tasks here').'</div>';?>
<?php foreach($rows as $t):?><article class="card card-hover"><div class="flex between"><h2><?=e($t['title']??null)?></h2><?=badge(ucfirst($t['priority']),$t['priority']==='urgent'?'red':($t['priority']==='high'?'amber':'indigo'))?></div>
<p class="muted"><?=e($t['description']?:'')?></p><p class="small">Assigned to <strong><?=e($t['assignee']??null)?></strong> · Due <?=dFmt($t['due_date']??null)?> · <?=statusBadge($t['status']??null)?></p>
<form method="post" class="flex"><?=csrfField()?><input type="hidden" name="id" value="<?=(int)$t['id']?>">
<select name="status" style="width:auto"><?=statusSelect(['pending','in_progress','completed','cancelled'],$t['status'])?></select>
<button class="btn btn-outline btn-sm" name="action" value="status" type="submit">Update</button>
<?php if(isAdmin()):?><button class="btn btn-outline btn-sm" style="color:var(--red)" name="action" value="delete" data-confirm="Delete this task?" type="submit">Delete</button><?php endif;?></form></article><?php endforeach;?>
</section>
<?php layout_end(); ?>
