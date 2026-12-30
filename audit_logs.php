<?php
require_once __DIR__.'/inc/layout.php'; requireAdmin();
$q=trim((string)get('q')); $action=trim((string)get('action')); $from=trim((string)get('from')); $to=trim((string)get('to')); $module=trim((string)get('module')); $userId=(int)get('user_id',0);
$page=max(1,(int)get('page',1)); $per=50; $off=($page-1)*$per;
// Real activity_logs columns vary (details vs description, etc.) — only
// reference columns that actually exist, otherwise search fatals with
// "Unknown column l.description".
$logCols=columns('activity_logs');
$descCol=null; foreach(['details','description','activity','event','action_details','notes','message'] as $c) if(in_array($c,$logCols,true)){$descCol=$c;break;}
$actCol=null; foreach(['action','activity','event','type'] as $c) if(in_array($c,$logCols,true)){$actCol=$c;break;}
$timeCol=null; foreach(['created_at','timestamp','log_time','date','created'] as $c) if(in_array($c,$logCols,true)){$timeCol=$c;break;}
$userCol=null; foreach(['user_id','employee_id','actor_id','admin_id'] as $c) if(in_array($c,$logCols,true)){$userCol=$c;break;}
$where='1=1'; $p=[];
if($q!==''){
  $ors=[]; $like='%'.$q.'%';
  if($actCol){$ors[]="l.`$actCol` LIKE ?"; $p[]=$like;}
  if($descCol && $descCol!==$actCol){$ors[]="l.`$descCol` LIKE ?"; $p[]=$like;}
  if($userCol){$ors[]='u.name LIKE ?'; $p[]=$like;}
  if($ors) $where.=' AND ('.implode(' OR ',$ors).')';
}
if($action!=='' && $actCol){$where.=" AND l.`$actCol`=?"; $p[]=$action;}
if($timeCol && preg_match('/^\d{4}-\d{2}-\d{2}$/',$from)){$where.=" AND DATE(l.`$timeCol`)>=?"; $p[]=$from;}
if($timeCol && preg_match('/^\d{4}-\d{2}-\d{2}$/',$to)){$where.=" AND DATE(l.`$timeCol`)<=?"; $p[]=$to;}
$modules=['Auth & Security'=>['login','logout','settings','branding','backup'],'Employees'=>['employee','compliance','scan','photo','document'],'Attendance & Leave'=>['attendance','leave','holiday','shift','clock','my_attendance'],'Payroll & Finance'=>['payroll','salary','deduction','payslip','expense','bill','loan','asset','clearance'],'Recruitment & Training'=>['job','recruitment','interview','assessment','candidate','training','exam','certificate'],'Communication'=>['broadcast','announcement','message','grievance','task'],'System'=>['biometric','uae','eos','cron']];
if($module!=='' && $actCol && isset($modules[$module])){ $ors=[]; foreach($modules[$module] as $pre){$ors[]="l.`$actCol` LIKE ?"; $p[]=$pre.'%';} $where.=' AND ('.implode(' OR ',$ors).')'; }
if($userId && $userCol){$where.=" AND l.`$userCol`=?"; $p[]=$userId;}
$join=$userCol?" LEFT JOIN users u ON u.id=l.`$userCol`":'';
$nameSel=$userCol?'u.name':'NULL AS name';
$total=(int)qv("SELECT COUNT(*) FROM activity_logs l$join WHERE $where",$p);
$pages=max(1,(int)ceil($total/$per)); if($page>$pages){$page=$pages;$off=($page-1)*$per;}
$order=$timeCol?"l.`$timeCol` DESC,l.id DESC":'l.id DESC';
$rows=q("SELECT l.*,$nameSel FROM activity_logs l$join WHERE $where ORDER BY $order LIMIT $per OFFSET $off",$p);
$actions=$actCol?q("SELECT DISTINCT `$actCol` AS action FROM activity_logs WHERE `$actCol` IS NOT NULL AND `$actCol`<>'' ORDER BY `$actCol`"):[];
if(get('export')==='csv'){
 header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename=activity-logs-'.date('Ymd-His').'.csv');
 $out=fopen('php://output','w'); fputcsv($out,['Time (Dubai)','User','Action','Description','IP']);
 foreach(q("SELECT l.*,$nameSel FROM activity_logs l$join WHERE $where ORDER BY $order LIMIT 5000",$p) as $r)
  fputcsv($out,[dtFmt(rowFirst($r,['created_at','timestamp','log_time','date','created'])),($r['name']??null)?:'System',rowFirst($r,['action','activity','event','type'],''),rowFirst($r,['details','description','activity','event','notes','message'],''),rowFirst($r,['ip_address','ip'],'')]);
 fclose($out); exit;
}
$usersList=[]; try{$usersList=q("SELECT id,name FROM users ORDER BY name");}catch(Throwable $e){}
$todayCount=0;$weekCount=0; if($timeCol){try{$todayCount=(int)qv("SELECT COUNT(*) FROM activity_logs WHERE DATE(`$timeCol`)=UTC_DATE()");$weekCount=(int)qv("SELECT COUNT(*) FROM activity_logs WHERE `$timeCol`>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 7 DAY)");}catch(Throwable $e){}}
layout_start('Activity Center','audit_logs.php','Admin logs — who did what, when, in which module');
?>
<form class="toolbar" method="get">
<div class="field search-field"><label>Search logs</label><input name="q" value="<?=e($q)?>" placeholder="Action, description or user"></div>
<div class="field narrow"><label>Action</label><select name="action"><option value="">All actions</option><?php foreach($actions as $a):?><option value="<?=e($a['action'])?>" <?=$action===$a['action']?'selected':''?>><?=e(ucwords(str_replace('_',' ',$a['action'])))?></option><?php endforeach;?></select></div>
<div class="field narrow"><label>From</label><input type="date" name="from" value="<?=e($from)?>"></div>
<div class="field narrow"><label>To</label><input type="date" name="to" value="<?=e($to)?>"></div>
<div class="field narrow"><label>Module</label><select name="module"><option value="">All modules</option><?php foreach(array_keys($modules) as $m):?><option value="<?=e($m)?>" <?=$module===$m?'selected':''?>><?=e($m)?></option><?php endforeach;?></select></div>
<div class="field narrow"><label>User</label><select name="user_id"><option value="0">All users</option><?php foreach($usersList as $u):?><option value="<?=(int)$u['id']?>" <?=$userId===(int)$u['id']?'selected':''?>><?=e($u['name'])?></option><?php endforeach;?></select></div>
<button class="btn btn-primary" type="submit">Filter</button><a class="btn btn-outline" href="audit_logs.php">Reset</a><a class="btn btn-outline" href="?<?=e(http_build_query(array_merge($_GET,['export'=>'csv'])))?>">Export CSV</a><button class="btn btn-outline" type="button" onclick="window.print()">Print</button></form>
<section class="grid grid-3"><div class="card"><div class="kpi-label">Today</div><div class="kpi-value"><?=$todayCount?></div><div class="kpi-sub">activity entries</div></div><div class="card"><div class="kpi-label">Last 7 Days</div><div class="kpi-value"><?=$weekCount?></div><div class="kpi-sub">activity entries</div></div><div class="card"><div class="kpi-label">Filtered Total</div><div class="kpi-value"><?=$total?></div><div class="kpi-sub">matching current filters</div></div></section>
<section class="card"><p class="muted small"><?=$total?> log entries · page <?=$page?> of <?=$pages?></p><div class="table-wrap"><table><thead><tr><th>Time</th><th>User</th><th>Action</th><th>Description</th><th>IP</th></tr></thead><tbody>
<?php if(!$rows):?><tr><td colspan="5"><?=emptyState('No activity logs found','Try widening the date range or clearing filters.')?></td></tr><?php endif;?>
<?php foreach($rows as $r):?><tr><td><?=e(dtFmt(rowFirst($r,['created_at','timestamp','log_time','date','created'])))?></td><td><strong><?=e(($r['name']??null)?:'System')?></strong></td><td><?=badge(ucwords(str_replace('_',' ',(string)(rowFirst($r,['action','activity','event','type'],'')?:''))),'indigo')?></td><td><?=e(rowFirst($r,['details','description','activity','event','action_details','notes','message'],'—'))?></td><td><?=e(rowFirst($r,['ip_address','ip'],'—'))?></td></tr><?php endforeach;?>
</tbody></table></div>
<?php if($pages>1):?><nav class="pagination mt" aria-label="Audit log pages"><?php for($i=1;$i<=$pages;$i++):?><a class="btn <?=$i===$page?'btn-primary':'btn-outline'?> btn-sm" href="?<?=e(http_build_query(['q'=>$q,'action'=>$action,'from'=>$from,'to'=>$to,'module'=>$module,'user_id'=>$userId,'page'=>$i]))?>"><?=$i?></a><?php endfor;?></nav><?php endif;?>
</section>
<?php layout_end(); ?>
