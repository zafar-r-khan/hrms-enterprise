<?php
require_once __DIR__.'/inc/hr_history.php'; requireStaff(); ensureV2Tables();
$empId=(int)get('employee_id',0);
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 if(!isAdmin()){flash('error','Only HR/admin can update clearance.');redirect('clearance.php?employee_id='.$empId);}
 $target=(int)post('employee_id',$empId);
 try{
  if(post('action')==='return_asset'){
   $aid=(int)post('assignment_id'); $a=q1("SELECT * FROM asset_assignments WHERE id=?",[$aid]);
   if(!$a) throw new RuntimeException('Assignment not found.');
   updateRaw('asset_assignments',$aid,['status'=>'returned','return_date'=>post('return_date',date('Y-m-d'))?:date('Y-m-d'),
     'returned_date'=>post('return_date',date('Y-m-d'))?:date('Y-m-d'),'condition_notes'=>trim((string)post('condition_notes')),'notes'=>trim((string)post('condition_notes'))]);
   if(tableExists('company_assets') && !empty($a['asset_id'])) updateRaw('company_assets',(int)$a['asset_id'],['status'=>'available']);
   logActivity('asset_return','Asset assignment #'.$aid.' returned by employee #'.$target);
   flash('success','Asset marked returned. Clearance updated.');
  }
  if(post('action')==='checklist'){
   foreach(clearanceItems() as $key=>$label){
     $st=post('item_'.$key,'pending'); if(!in_array($st,['pending','done','na'],true)) $st='pending';
     x("INSERT INTO v2_clearance (company_id,employee_id,item_key,status,note,done_by,done_at) VALUES (?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE status=VALUES(status),note=VALUES(note),done_by=VALUES(done_by),done_at=VALUES(done_at)",
       [$_SESSION['company_id']??1,$target,$key,$st,trim((string)post('note_'.$key)),uid(),$st==='done'?gmdate('Y-m-d H:i:s'):null]);
   }
   logActivity('clearance_update','Clearance checklist updated for employee #'.$target);
   flash('success','Clearance checklist saved.');
  }
 }catch(Throwable $e){flash('error',$e->getMessage());}
 redirect('clearance.php?employee_id='.$target);
}
layout_start('Exit Clearance','clearance.php','Asset return, clearance checklist and final settlement — everything clear at employee exit');
if(!$empId){
 $rows=q("SELECT id,name,department,designation,status FROM users WHERE role='employee' ORDER BY status='active' DESC,name LIMIT 300");
 ?>
 <form class="toolbar" method="get"><div class="field search-field"><label>Select employee for clearance</label>
 <select name="employee_id" required><option value="">Select employee</option>
 <?php foreach($rows as $r):?><option value="<?=(int)$r['id']?>"><?=e($r['name']??null)?> · <?=e(($r['designation']??null)?:'—')?> · <?=e(($r['department']??null)?:'—')?> (<?=e($r['status']??null)?>)</option><?php endforeach;?></select></div>
 <button class="btn btn-primary" type="submit">Open Clearance</button></form>
 <section class="card"><?=emptyState('Select an employee','Assets, return status, clearance checklist and EOS final settlement will appear here.')?></section>
 <?php layout_end(); exit;
}
$u=q1("SELECT u.*,b.name branch_name FROM users u LEFT JOIN branches b ON b.id=u.branch_id WHERE u.id=?",[$empId]);
if(!$u){flash('error','Employee not found.');redirect('clearance.php');}
$assets=employeeAssets($empId); $state=clearanceState($empId); $items=clearanceItems();
$done=0; foreach($items as $k=>$l){$st=$state[$k]['status']??'pending'; if($st==='done'||$st==='na')$done++;}
$pct=$items?round($done/count($items)*100):0;
$pendingAssets=array_filter($assets,fn($a)=>!assetIsReturned($a));
$loanBal=loanBalance($empId);
pageActions('<a class="btn btn-outline" href="employee.php?id='.$empId.'">Profile</a><a class="btn btn-outline" href="lifecycle.php?employee_id='.$empId.'">Lifecycle</a><a class="btn btn-primary" href="eos.php?employee_id='.$empId.'">EOS Final Settlement</a>');
?>
<section class="card"><div class="flex"><span class="avatar avatar-fallback" style="width:56px;height:56px;flex-basis:56px;font-size:20px"><?=e(initials($u['name']??null))?></span>
<div class="grow"><h2 style="margin:0"><?=nt($u['name']??null)?></h2><p class="muted" style="margin:4px 0"><?=e(($u['designation']??null)?:'—')?> · <?=e(($u['department']??null)?:'—')?> · <?=e(($u['branch_name']??null)?:'—')?> · Joined <?=dFmt(empJoinDate($u))?></p><?=statusBadge($u['status']??null)?></div>
<div style="text-align:right"><div class="muted small">Clearance progress</div><strong style="font-size:24px"><?=$pct?>%</strong><br><small class="muted"><?=$done?>/<?=count($items)?> items · <?=count($pendingAssets)?> assets pending</small></div></div>
<div class="bar-track" style="margin-top:14px"><div class="bar-fill" style="width:<?=$pct?>%"></div></div></section>

<section class="card"><div class="section-title"><h2>Assets Given to Employee</h2></div>
<?php if(!$assets)echo emptyState('No assets assigned to this employee');foreach($assets as $a): $ret=assetIsReturned($a);?>
<div class="list-row"><span class="grow"><strong><?=e(($a['asset_name']??null)?:($a['asset_name2']??'Asset'))?></strong>
<?=badge($ret?'Returned':'With employee',$ret?'green':'amber')?><br>
<small class="muted">Serial <?=e(($a['serial_number']??null)?:'—')?> · Issued <?=dFmt(assetAssignDate($a))?><?=$ret?' · Returned '.dFmt(assetReturnDate($a)):''?><?=($a['condition_notes']??'')?' · '.e($a['condition_notes']):''?></small></span>
<?php if(isAdmin()&&!$ret):?><form method="post" class="flex"><?=csrfField()?><input type="hidden" name="action" value="return_asset"><input type="hidden" name="employee_id" value="<?=$empId?>"><input type="hidden" name="assignment_id" value="<?=(int)$a['id']?>">
<input type="date" name="return_date" value="<?=date('Y-m-d')?>" style="width:auto"><input name="condition_notes" placeholder="Condition" style="width:130px">
<button class="btn btn-primary btn-sm" type="submit">Mark Returned</button></form><?php endif;?></div><?php endforeach;?></section>

<section class="grid grid-2">
<div class="card"><div class="section-title"><h2>Clearance Checklist</h2></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="checklist"><input type="hidden" name="employee_id" value="<?=$empId?>">
<?php foreach($items as $key=>$label): $st=$state[$key]['status']??'pending'; $note=$state[$key]['note']??'';?>
<div class="list-row"><span class="grow"><strong><?=e($label)?></strong>
<?php if(!empty($state[$key]['done_at'])):?><br><small class="muted">Done <?=e(dtFmt($state[$key]['done_at']))?></small><?php endif;?></span>
<select name="item_<?=e($key)?>" style="width:auto" <?=isAdmin()?'':'disabled'?>>
<option value="pending" <?=$st==='pending'?'selected':''?>>Pending</option>
<option value="done" <?=$st==='done'?'selected':''?>>Done ✓</option>
<option value="na" <?=$st==='na'?'selected':''?>>N/A</option></select>
<input name="note_<?=e($key)?>" value="<?=e($note)?>" placeholder="Note" style="width:130px" <?=isAdmin()?'':'disabled'?>></div><?php endforeach;?>
<?php if(isAdmin()):?><button class="btn btn-primary mt" type="submit">Save Clearance Checklist</button><?php endif;?></form></div>

<div class="card"><div class="section-title"><h2>Final Settlement Summary</h2></div><dl class="kv">
<dt>Outstanding loan balance</dt><dd><?=e(money($loanBal))?></dd>
<dt>Pending deductions</dt><dd><?=e(money((float)qv("SELECT COALESCE(SUM(amount),0) FROM v2_deductions WHERE employee_id=? AND status IN ('pending','approved')",[$empId])))?></dd>
<dt>Assets pending return</dt><dd><?=count($pendingAssets)?></dd>
<dt>Clearance</dt><dd><?=$pct?>% complete</dd></dl>
<p class="muted small">Final calculation with EOS gratuity, unused leave, notice pay and deductions:</p>
<a class="btn btn-primary" href="eos.php?employee_id=<?=$empId?>">Calculate EOS / Final Settlement</a>
<button class="btn btn-outline" type="button" onclick="window.print()">Print Clearance</button></div>
</section>
<?php layout_end(); ?>
