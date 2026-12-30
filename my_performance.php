<?php
require_once __DIR__.'/inc/crud.php'; requireLogin();
$rows=tableExists('performance_reviews')?q("SELECT r.*,rv.name reviewer FROM performance_reviews r LEFT JOIN users rv ON rv.id=r.reviewer_id WHERE r.employee_id=? ORDER BY r.id DESC",[uid()]):[];
layout_start('My Performance','my_performance.php','Your performance reviews and feedback');
?>
<section class="grid grid-2">
<?php if(!$rows)echo '<div class="card">'.emptyState('No performance reviews yet').'</div>';?>
<?php foreach($rows as $r):$rating=(int)($r['rating']??$r['score']??0);?><article class="card card-hover">
<div class="flex between"><h2><?=e($r['review_period']??$r['period']??'Review')?></h2><span style="color:#f59e0b;font-size:19px"><?=str_repeat('★',$rating)?><span style="color:#e5e9f2"><?=str_repeat('★',5-$rating)?></span></span></div>
<p class="muted small">Reviewer <?=e($r['reviewer']?:'—')?> · <?=statusBadge($r['status']??'completed')?></p>
<?php if(!empty($r['strengths'])):?><p><strong>Strengths:</strong> <?=e($r['strengths']??null)?></p><?php endif;?>
<?php if(!empty($r['areas_for_improvement']??$r['improvement_areas']??null)):?><p><strong>Improve:</strong> <?=e($r['areas_for_improvement']??$r['improvement_areas'])?></p><?php endif;?>
<?php if(!empty($r['comments'])):?><p><?=e($r['comments']??null)?></p><?php endif;?></article><?php endforeach;?>
</section>
<?php layout_end(); ?>
