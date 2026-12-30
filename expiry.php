<?php
require_once __DIR__.'/inc/layout.php'; requireStaff();
$users=q("SELECT id,name,department,passport_no,passport_expiry,visa_no,visa_expiry,labour_card_no,labour_card_expiry FROM users WHERE role='employee' AND status='active' AND (passport_expiry IS NOT NULL OR visa_expiry IS NOT NULL OR labour_card_expiry IS NOT NULL) ORDER BY name");
$items=[];
foreach($users as $u){foreach([['Passport',$u['passport_no'],$u['passport_expiry']],['Visa',$u['visa_no'],$u['visa_expiry']],['Labour Card',$u['labour_card_no'],$u['labour_card_expiry']]] as [$label,$no,$exp]){
 if($exp)$items[]=['name'=>$u['name'],'dept'=>$u['department'],'doc'=>$label,'no'=>$no,'expiry'=>$exp,'id'=>$u['id']];}}
$docs=q("SELECT d.*,u.name,u.department,t.name type_name FROM employee_documents d JOIN users u ON u.id=d.user_id LEFT JOIN document_types t ON t.id=d.document_type_id WHERE d.expiry_date IS NOT NULL ORDER BY d.expiry_date");
foreach($docs as $d)$items[]=['name'=>$d['name'],'dept'=>$d['department'],'doc'=>($d['type_name']??null)?:'Document','no'=>'','expiry'=>$d['expiry_date'],'id'=>$d['user_id']];
usort($items,fn($a,$b)=>strcmp($a['expiry'],$b['expiry']));
$bucket=function($days)use($items){return array_filter($items,function($i)use($days){$d=(strtotime($i['expiry'])-strtotime(date('Y-m-d')))/86400;return $days<0?$d<0:($d>=0&&$d<=$days);});};
layout_start('Document Expiry Alerts','expiry.php','Passport, visa, labour card and uploaded document expiries');
?>
<section class="grid grid-4 mb">
<div class="kpi"><div class="kpi-label">Expired</div><div class="kpi-value"><?=count($bucket(-1))?></div></div>
<div class="kpi"><div class="kpi-label">Within 30 days</div><div class="kpi-value"><?=count($bucket(30))?></div></div>
<div class="kpi"><div class="kpi-label">Within 60 days</div><div class="kpi-value"><?=count($bucket(60))?></div></div>
<div class="kpi"><div class="kpi-label">Within 90 days</div><div class="kpi-value"><?=count($bucket(90))?></div></div></section>
<section class="card"><div class="table-wrap"><table><thead><tr><th>Employee</th><th>Document</th><th>Number</th><th>Expiry</th><th>Status</th><th></th></tr></thead><tbody>
<?php if(!$items):?><tr><td colspan="6"><?=emptyState('No expiry dates entered','Add passport, visa and labour card expiry dates in employee profiles.')?></td></tr><?php endif;?>
<?php foreach($items as $i):?><tr><td><strong><?=nt($i['name']??null)?></strong><br><small class="muted"><?=e($i['dept']??null)?></small></td><td><?=e($i['doc']??null)?></td><td><?=e($i['no']?:'—')?></td><td><?=dFmt($i['expiry']??null)?></td><td><?=expiryBadge($i['expiry']??null)?></td><td class="right"><a class="btn btn-outline btn-sm" href="employee.php?id=<?=(int)$i['id']?>">View</a></td></tr><?php endforeach;?>
</tbody></table></div></section>
<?php layout_end(); ?>
