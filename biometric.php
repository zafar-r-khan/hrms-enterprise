<?php
require_once __DIR__.'/inc/crud.php'; requireAdmin(); ensureV2Tables(); // creates biometric_devices/punches if missing
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 if(post('action')==='add_device'){
  $devName=trim((string)post('device_name')); $devIp=trim((string)post('ip_address'));
  $devPort=(int)post('port',4370)?:4370; $devType=trim((string)post('device_type','ZKTeco'))?:'ZKTeco';
  $serial=trim((string)post('serial_number')); $loc=trim((string)post('location'));
  if($devName===''){ flash('error','Device name is required.'); redirect('biometric.php'); }
  // Enum-safe status/type values for whatever this schema actually accepts.
  $status=enumPick('biometric_devices','status',['active','Active','online','enabled','1']);
  $typeVal=enumPick('biometric_devices','device_type',[$devType,'zkteco','ZKTeco','biometric']);
  $typeVal2=enumPick('biometric_devices','type',[$devType,'zkteco','ZKTeco','biometric']);
  $full=['company_id'=>$_SESSION['company_id']??1,'branch_id'=>$_SESSION['branch_id']??1,
   'device_name'=>$devName,'name'=>$devName,'ip_address'=>$devIp,'ip'=>$devIp,'device_ip'=>$devIp,
   'port'=>$devPort,'device_port'=>$devPort,'device_type'=>$typeVal,'type'=>$typeVal2,
   'serial_number'=>$serial,'serial_no'=>$serial,'device_sn'=>$serial,'sn'=>$serial,'location'=>$loc,
   'status'=>$status,'is_active'=>1,'active'=>1];
  $hints=['company_id'=>$_SESSION['company_id']??1,'branch_id'=>$_SESSION['branch_id']??1,
   'device_name'=>$devName,'name'=>$devName,'ip_address'=>$devIp?:'0.0.0.0','ip'=>$devIp?:'0.0.0.0',
   'port'=>$devPort,'status'=>$status,'device_type'=>$typeVal,'type'=>$typeVal2];
  // Progressively fewer fields: full -> no status/type -> name/ip/port only
  // -> name only -> name only + required-column fill. insertRaw keeps both
  // name aliases (no de-duplication dropping the real one).
  $noEnum=$full; unset($noEnum['status'],$noEnum['device_type'],$noEnum['type']);
  $attempts=[
    $full,
    $noEnum,
    ['device_name'=>$devName,'name'=>$devName,'ip_address'=>$devIp,'ip'=>$devIp,'port'=>$devPort,'company_id'=>$_SESSION['company_id']??1],
    ['device_name'=>$devName,'name'=>$devName],
    fillRequired('biometric_devices',['device_name'=>$devName,'name'=>$devName],$hints),
    fillRequired('biometric_devices',[],$hints),
  ];
  [$newId,$err]=insertProgressive('biometric_devices',$attempts);
  $saved=$newId?q1("SELECT * FROM biometric_devices WHERE id=?",[$newId]):null;
  if(!$saved){ $nc=pickCol('biometric_devices',['device_name','name']);
    try{ $saved=q1("SELECT * FROM biometric_devices WHERE `$nc`=? ORDER BY id DESC LIMIT 1",[$devName]); }catch(Throwable $e){} }
  if($saved){ logActivity('biometric_device_add','Device added: '.$devName); flash('success','Device "'.$devName.'" added and listed below.'); }
  else flash('error','Device could not be saved'.($err?': '.$err:' (no row was created)').'.');
 }
 if(post('action')==='delete_device'){x("DELETE FROM biometric_devices WHERE id=?",[(int)post('id')]);flash('success','Device removed.');}
 redirect('biometric.php');}
$devices=tableExists('biometric_devices')?q("SELECT * FROM biometric_devices ORDER BY id"):[];
$mapping=(tableExists('biometric_punches')&&hasCol('users','biometric_pin'))?q("SELECT u.id,u.name,u.department,u.biometric_pin,(SELECT COUNT(*) FROM biometric_punches p WHERE p.pin=u.biometric_pin) punches,(SELECT MAX(punch_time) FROM biometric_punches p WHERE p.pin=u.biometric_pin) last_punch FROM users u WHERE u.role='employee' AND u.biometric_pin IS NOT NULL AND u.biometric_pin<>'' ORDER BY u.name LIMIT 100"):[];
$unmapped=tableExists('biometric_punches')?q("SELECT p.pin,COUNT(*) c,MAX(p.punch_time) last_punch FROM biometric_punches p LEFT JOIN users u ON u.biometric_pin=p.pin WHERE u.id IS NULL GROUP BY p.pin ORDER BY last_punch DESC LIMIT 20"):[];
$punches=tableExists('biometric_punches')?q("SELECT p.*,u.name FROM biometric_punches p LEFT JOIN users u ON u.biometric_pin=p.pin ORDER BY p.punch_time DESC LIMIT 20"):[];
layout_start('Biometric Devices','biometric.php','ZKTeco attendance integration, ready to connect');
?>
<section class="card"><div class="section-title"><h2>Connect ZKTeco Device</h2></div>
<div class="grid grid-2"><div><h3>Option 1 · ADMS / Cloud Push</h3><p class="muted">In the device menu, set the ADMS server address to:</p>
<dl class="kv"><dt>Server</dt><dd>your-hrms-domain.example</dd><dt>Path</dt><dd>/iclock/cdata.php</dd><dt>Port</dt><dd>443 (HTTPS) if supported, otherwise 80 (HTTP)</dd></dl>
<p class="muted small">Punches will push automatically to the portal. Employee PIN on the device must match Biometric PIN in the employee profile.</p></div>
<div><h3>Option 2 · Office LAN Bridge</h3><p class="muted">If the device only works on the office network (port 4370 protocol), a small bridge/agent on the same network polls the device and posts punches to the same endpoint. Hosting cannot reach private office IP addresses directly.</p>
<p><?=badge('Standard device port: 4370','indigo')?></p></div></div></section>
<section class="grid grid-2"><?php foreach($devices as $d):?><article class="card card-hover"><div class="flex between"><h2><?=e(rowFirst($d,['device_name','name'],'Device'))?></h2><?=statusBadge(rowFirst($d,['status'],'unknown'))?></div>
<?php $dPort=(int)rowFirst($d,['port','device_port'],0);?><dl class="kv"><dt>IP address</dt><dd><?=e(rowFirst($d,['ip_address','ip','device_ip'],'—'))?></dd><dt>Port</dt><dd><?=e($dPort?:'—')?> <?php if($dPort&&$dPort!==4370)echo badge('Non-standard port','amber');?></dd>
<dt>Type</dt><dd><?=e(rowFirst($d,['device_type','type'],'ZKTeco'))?></dd><dt>Serial</dt><dd><?=e(rowFirst($d,['serial_number','device_sn','sn'],'—'))?></dd><dt>Last sync</dt><dd><?=e(rowFirst($d,['last_sync','last_synced_at','last_seen'])?:'Never synced')?></dd></dl>
<form method="post" class="mt"><?=csrfField()?><input type="hidden" name="action" value="delete_device"><input type="hidden" name="id" value="<?=(int)$d['id']?>"><button class="btn btn-outline btn-sm" style="color:var(--red)" data-confirm="Remove this device?" type="submit">Remove</button></form></article><?php endforeach;?>
<?php if(!$devices)echo '<div class="card">'.emptyState('No devices registered').'</div>';?></section>
<section class="card"><div class="section-title"><h2>Add Device</h2></div><form method="post"><?=csrfField()?><input type="hidden" name="action" value="add_device"><div class="form-grid-3">
<div class="field"><label>Device name</label><input name="device_name" required placeholder="Main Office Entrance"></div>
<div class="field"><label>IP address</label><input name="ip_address" placeholder="192.168.1.201"></div>
<div class="field"><label>Port</label><input type="number" name="port" value="4370"></div>
<div class="field"><label>Device type</label><input name="device_type" value="ZKTeco"></div>
<div class="field"><label>Serial number</label><input name="serial_number" placeholder="Device serial (ADMS)"></div>
<div class="field"><label>Location</label><input name="location" placeholder="Main office"></div></div>
<button class="btn btn-primary" type="submit">Add Device</button></form></section>
<section class="grid grid-2"><div class="card"><div class="section-title"><h2>PIN Mapping</h2></div>
<?php if(!$mapping)echo emptyState('No biometric PINs set','Set Biometric PIN in employee profiles to map device punches.');?>
<?php foreach($mapping as $m):?><div class="list-row"><span class="grow"><strong><?=nt($m['name']??null)?></strong><br><small class="muted"><?=e($m['department']??null)?> · PIN <?=e($m['biometric_pin']??null)?></small></span><span class="small muted"><?=e($m['punches']??null)?> punches<br><?=e($m['last_punch']?:'Never')?></span></div><?php endforeach;?>
<?php if($unmapped):?><h3 class="mt">Unmapped PINs</h3><?php foreach($unmapped as $u2):?><div class="list-row"><span class="grow">PIN <?=e($u2['pin']??null)?></span><?=badge($u2['c'].' punches','amber')?></div><?php endforeach;endif;?></div>
<div class="card"><div class="section-title"><h2>Recent Punches</h2></div>
<?php if(!$punches)echo emptyState('No punches received yet');?>
<?php foreach($punches as $p):?><div class="list-row"><span class="grow"><strong><?=nt($p['name']?:'PIN '.$p['pin'])?></strong><br><small class="muted"><?=e($p['device_sn']??null)?></small></span><span><?=e($p['punch_time']??null)?></span></div><?php endforeach;?></div></section>
<?php layout_end(); ?>
