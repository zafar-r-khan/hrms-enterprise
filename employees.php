<?php
require_once __DIR__.'/inc/layout.php'; requireStaff();
$search=trim(get('q')); $dept=get('dept'); $branch=get('branch'); $status=get('status','active'); $page=max(1,(int)get('page',1)); $per=50; $off=($page-1)*$per;
$where=["role='employee'"]; $p=[];
if($status!=='all'){$where[]='status=?';$p[]=$status;}
if($dept!==''){$where[]='department=?';$p[]=$dept;}
if($branch!==''){$where[]='branch_id=?';$p[]=(int)$branch;}
if($search!==''){$sc=array_values(array_filter(['name','email','employee_id','phone'],fn($c)=>hasCol('users',$c)));$where[]='('.implode(' OR ',array_map(fn($c)=>"$c LIKE ?",$sc)).')';$like='%'.$search.'%';foreach($sc as $c)$p[]=$like;}
$ws=implode(' AND ',$where);
$total=(int)qv("SELECT COUNT(*) FROM users WHERE $ws",$p);
$rows=q("SELECT u.*,b.name branch_name FROM users u LEFT JOIN branches b ON b.id=u.branch_id WHERE ".str_replace(['status=','department=','branch_id=','name LIKE','email LIKE','employee_id LIKE','phone LIKE'],['u.status=','u.department=','u.branch_id=','u.name LIKE','u.email LIKE','u.employee_id LIKE','u.phone LIKE'],$ws)." ORDER BY u.name LIMIT $per OFFSET $off",$p);
$depts=q("SELECT name FROM departments ORDER BY name"); $branches=q("SELECT id,name FROM branches ORDER BY name");
layout_start('Employees','employees.php',$total.' employees found');
pageActions(isAdmin()?'<a class="btn btn-primary" href="employee_edit.php">+ Add Employee</a>':'');
?>
<form class="toolbar" method="get">
 <div class="field search-field"><label>Search</label><input name="q" value="<?=e($search)?>" placeholder="Name, ID, email or phone"></div>
 <div class="field narrow"><label>Department</label><select name="dept"><option value="">All departments</option><?php foreach($depts as $d):?><option class="no-translate" translate="no" <?=($dept===$d['name'])?'selected':''?>><?=e($d['name']??null)?></option><?php endforeach;?></select></div>
 <div class="field narrow"><label>Branch</label><select name="branch"><option value="">All branches</option><?php foreach($branches as $b):?><option value="<?=(int)$b['id']?>" <?=((string)$branch===(string)$b['id'])?'selected':''?>><?=e($b['name']??null)?></option><?php endforeach;?></select></div>
 <div class="field narrow"><label>Status</label><select name="status"><?php foreach(['active','inactive','all'] as $s):?><option value="<?=$s?>" <?=($status===$s)?'selected':''?>><?=ucfirst($s)?></option><?php endforeach;?></select></div>
 <button class="btn btn-primary" type="submit">Filter</button><a class="btn btn-outline" href="employees.php">Reset</a>
</form>
<div class="flex between mb" style="padding:0 2px"><span class="muted small"><strong style="color:var(--text)"><?=$total?></strong> <?=e(t(($total===1?'employee':'employees').' found'))?><?=$search?' '.e(t('for')).' “'.e($search).'”':''?></span><span class="muted small">Page <?=$page?> of <?=max(1,(int)ceil($total/$per))?></span></div>
<section class="card" style="padding:0;overflow:hidden"><div class="table-wrap table-scroll" style="border:0;border-radius:0"><table>
<thead><tr><th>Employee</th><th>Department</th><th>Branch</th><th>Designation</th><th>Phone</th><th>Status</th><th class="right">Actions</th></tr></thead><tbody>
<?php if(!$rows):?><tr><td colspan="7"><?=emptyState('No employees found','Try a different search or filter.')?></td></tr><?php endif;?>
<?php foreach($rows as $u):?><tr>
<td><span class="cell-user"><?=avatar($u)?><span><strong><?=nt($u['name']??null)?></strong><small><?=e(($u['employee_id']??null)?:($u['email']??''))?></small></span></span></td>
<td><?php if(!empty($u['department'])):?><span class="dept-pill"><?=e($u['department'])?></span><?php else:?>—<?php endif;?></td><td><?=e(($u['branch_name']??null)?:'—')?></td><td><?=e(($u['designation']??null)?:'—')?></td><td><?=e(($u['phone']??null)?:'—')?></td><td><?=statusBadge($u['status']??null)?></td>
<td class="right"><a class="btn btn-outline btn-sm" href="employee.php?id=<?=(int)$u['id']?>">View</a><?php if(isAdmin()):?> <a class="btn btn-outline btn-sm" href="employee_edit.php?id=<?=(int)$u['id']?>">Edit</a><?php endif;?></td></tr><?php endforeach;?>
</tbody></table></div></section>
<?php $pages=max(1,(int)ceil($total/$per)); if($pages>1):?><nav class="pagination" aria-label="Employees pages"><?php for($i=1;$i<=$pages;$i++):?><a class="btn <?=$i===$page?'btn-primary':'btn-outline'?> btn-sm" href="?<?=e(http_build_query(['q'=>$search,'dept'=>$dept,'branch'=>$branch,'status'=>$status,'page'=>$i]))?>"><?=$i?></a><?php endfor;?></nav><?php endif;?>
<?php layout_end(); ?>
