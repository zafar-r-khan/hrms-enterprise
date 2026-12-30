<?php
require_once __DIR__.'/inc/crud.php'; require_once __DIR__.'/inc/mohre.php'; requireStaff(); ensureMohreTables();
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck(); $act=post('action');
 if($act==='add'){
  insertDynamic('v2_safety_incidents',['company_id'=>$_SESSION['company_id']??1,
   'employee_id'=>post('employee_id')?(int)post('employee_id'):null,'incident_date'=>post('incident_date')?:date('Y-m-d'),
   'location'=>post('location'),'incident_type'=>post('incident_type','injury'),'severity'=>post('severity','minor'),
   'description'=>post('description'),'root_cause'=>post('root_cause'),'corrective_action'=>post('corrective_action'),
   'medical_treatment'=>post('medical_treatment'),'lost_days'=>(float)post('lost_days'),'reported_by'=>uid(),'status'=>'open']);
  flash('success','Safety incident recorded.'); logActivity('safety_add','H&S incident recorded');
 } elseif($act==='status'){
  $st=post('status'); updateDynamic('v2_safety_incidents',(int)post('id'),
   ['status'=>$st,'corrective_action'=>post('corrective_action'),'closed_at'=>$st==='closed'?date('Y-m-d H:i:s'):null]);
  flash('success','Incident updated.'); logActivity('safety_update','Incident #'.post('id').' '.$st);
 } elseif($act==='delete'){ x("DELETE FROM v2_safety_incidents WHERE id=?",[(int)post('id')]); flash('success','Incident deleted.'); }
 redirect('safety.php');}
$status=get('status','all'); $where='1=1'; $p=[]; if($status!=='all'){$where='s.status=?';$p[]=$status;}
$rows=q("SELECT s.*,u.name FROM v2_safety_incidents s LEFT JOIN users u ON u.id=s.employee_id WHERE $where ORDER BY s.incident_date DESC LIMIT 100",$p);
$open=(int)qv("SELECT COUNT(*) FROM v2_safety_incidents WHERE status<>'closed'");
$lost=(float)qv("SELECT COALESCE(SUM(lost_days),0) FROM v2_safety_incidents");
layout_start('Health & Safety Register','safety.php','Incident, injury and near-miss register with corrective action tracking');
?>
<section class="grid grid-4 mb">
<div class="kpi"><div class="kpi-label">Open Incidents</div><div class="kpi-value"><?=$open?></div></div>
<div class="kpi"><div class="kpi-label">Total Records</div><div class="kpi-value"><?=count($rows)?></div></div>
<div class="kpi"><div class="kpi-label">Lost Days</div><div class="kpi-value"><?=rtrim(rtrim(number_format($lost,1),'0'),'.')?></div></div>
<div class="kpi"><div class="kpi-label">Closed</div><div class="kpi-value"><?=(int)qv("SELECT COUNT(*) FROM v2_safety_incidents WHERE status='closed'")?></div></div></section>
<nav class="tabs"><?php foreach(['all','open','investigating','closed'] as $s):?><a class="tab <?=$status===$s?'active':''?>" href="?status=<?=$s?>"><?=ucwords($s)?></a><?php endforeach;?></nav>
<section class="card"><div class="section-title"><h2>Record Incident</h2></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="add"><div class="form-grid">
<div class="field"><label>Employee (if any)</label><select name="employee_id"><?=empOptions()?></select></div>
<div class="field"><label>Incident Date</label><input type="date" name="incident_date" value="<?=date('Y-m-d')?>" required></div>
<div class="field"><label>Incident Type</label><select name="incident_type"><?php foreach(['injury','near_miss','illness','property_damage','fire','other'] as $t):?><option value="<?=$t?>"><?=ucwords(str_replace('_',' ',$t))?></option><?php endforeach;?></select></div>
<div class="field"><label>Severity</label><select name="severity"><?php foreach(['minor','moderate','serious','critical'] as $t):?><option value="<?=$t?>"><?=ucwords($t)?></option><?php endforeach;?></select></div>
<div class="field"><label>Location</label><input name="location" placeholder="Branch / department / site"></div>
<div class="field"><label>Lost Days</label><input type="number" step="0.5" min="0" name="lost_days" value="0"></div>
<div class="field span2"><label>Description</label><textarea name="description" required></textarea></div>
<div class="field span2"><label>Root Cause</label><textarea name="root_cause"></textarea></div>
<div class="field"><label>Corrective Action</label><input name="corrective_action"></div>
<div class="field"><label>Medical Treatment</label><input name="medical_treatment" placeholder="First aid / clinic / hospital"></div>
</div><button class="btn btn-primary" type="submit">Record Incident</button></form></section>
<section class="grid grid-2">
<?php if(!$rows)echo '<div class="card">'.emptyState('No incidents recorded','Good — keep reporting near misses too.').'</div>';?>
<?php foreach($rows as $r):?><article class="card card-hover"><div class="flex between"><h2><?=e(ucwords(str_replace('_',' ',$r['incident_type'])))?></h2><?=badge(ucwords($r['severity']),in_array($r['severity'],['serious','critical'])?'red':($r['severity']==='moderate'?'amber':'indigo'))?></div>
<p class="muted small"><?=dFmt($r['incident_date'])?> · <?=e($r['location']?:'—')?><?php if($r['name']):?> · <?=nt($r['name'])?><?php endif;?> · <?=statusBadge($r['status'])?></p>
<p><?=nl2br(e($r['description']))?></p>
<?php if($r['root_cause']):?><p class="small"><strong>Root Cause:</strong> <?=e($r['root_cause'])?></p><?php endif;?>
<?php if($r['medical_treatment']):?><p class="small"><strong>Medical Treatment:</strong> <?=e($r['medical_treatment'])?> · Lost Days: <?=e($r['lost_days'])?></p><?php endif;?>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?=(int)$r['id']?>">
<div class="field"><label>Corrective Action</label><input name="corrective_action" value="<?=e($r['corrective_action']?:'')?>"></div>
<div class="flex"><select name="status" style="width:auto"><?=statusSelect(['open','investigating','closed'],$r['status'])?></select>
<button class="btn btn-primary btn-sm" type="submit">Update</button></div></form>
<form method="post" class="mt"><?=csrfField()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$r['id']?>">
<button class="btn btn-outline btn-sm" style="color:var(--red)" data-confirm="Delete this incident?" type="submit">Delete</button></form>
</article><?php endforeach;?></section>
<?php layout_end(); ?>
