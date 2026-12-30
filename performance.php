<?php
require_once __DIR__.'/inc/crud.php'; requireStaff();
$has=tableExists('performance_reviews');
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 if(post('action')==='add'&&$has){insertRow('performance_reviews',['company_id'=>$_SESSION['company_id']??1,'employee_id'=>post('employee_id'),'reviewer_id'=>uid(),'review_period'=>post('review_period'),'period'=>post('review_period'),'rating'=>post('rating'),'score'=>post('rating'),'strengths'=>post('strengths'),'areas_for_improvement'=>post('improvement'),'improvement_areas'=>post('improvement'),'comments'=>post('comments'),'status'=>post('status','completed'),'review_date'=>date('Y-m-d')]);flash('success','Performance review saved.');}
 if(post('action')==='delete'&&$has&&isAdmin()){x("DELETE FROM performance_reviews WHERE id=?",[(int)post('id')]);flash('success','Review deleted.');}
 redirect('performance.php');}
$rows=$has?q("SELECT r.*,u.name emp,rv.name reviewer FROM performance_reviews r LEFT JOIN users u ON u.id=r.employee_id LEFT JOIN users rv ON rv.id=r.reviewer_id ORDER BY r.id DESC LIMIT 100"):[];
layout_start('Performance Reviews','performance.php','Employee performance, ratings and feedback');
?>
<section class="card"><div class="section-title"><h2>New Review</h2></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="add"><div class="form-grid">
<div class="field"><label>Employee</label><select name="employee_id" required><?=empOptions()?></select></div>
<div class="field"><label>Review period</label><input name="review_period" placeholder="Q4 2026" required></div>
<div class="field"><label>Rating (1–5)</label><select name="rating"><?php for($i=5;$i>=1;$i--):?><option value="<?=$i?>"><?=str_repeat('★',$i)?> <?=$i?>/5</option><?php endfor;?></select></div>
<div class="field"><label>Status</label><select name="status"><?=statusSelect(['draft','completed','pending'])?></select></div>
<div class="field"><label>Strengths</label><textarea name="strengths"></textarea></div>
<div class="field"><label>Areas for improvement</label><textarea name="improvement"></textarea></div>
<div class="field span2"><label>Comments</label><textarea name="comments"></textarea></div></div>
<button class="btn btn-primary" type="submit">Save Review</button></form></section>
<section class="grid grid-2">
<?php if(!$rows)echo '<div class="card">'.emptyState('No performance reviews yet').'</div>';?>
<?php foreach($rows as $r):$rating=(int)($r['rating']??$r['score']??0);?><article class="card card-hover"><div class="flex between"><h2><?=e($r['emp']?:'Employee')?></h2><span style="color:#f59e0b;font-size:18px"><?=str_repeat('★',$rating)?><span style="color:#e5e9f2"><?=str_repeat('★',5-$rating)?></span></span></div>
<p class="muted"><?=e($r['review_period']??$r['period']??'')?> · Reviewer <?=e($r['reviewer']?:'—')?> · <?=statusBadge($r['status']??'completed')?></p>
<?php if(!empty($r['strengths'])):?><p><strong>Strengths:</strong> <?=e($r['strengths']??null)?></p><?php endif;?>
<?php if(!empty($r['comments'])):?><p><?=e($r['comments']??null)?></p><?php endif;?>
<?php if(isAdmin()):?><form method="post"><?=csrfField()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><button class="btn btn-outline btn-sm" style="color:var(--red)" data-confirm="Delete this review?" type="submit">Delete</button></form><?php endif;?></article><?php endforeach;?>
</section>
<?php layout_end(); ?>
