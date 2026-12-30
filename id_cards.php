<?php
require_once __DIR__.'/inc/compliance.php'; requireLogin(); ensureComplianceTables();
$staff=isStaff();
$ids=[];
if($staff){
  if(!empty($_GET['ids'])) $ids=array_filter(array_map('intval',explode(',',(string)$_GET['ids'])));
  elseif((int)get('id')) $ids=[(int)get('id')];
}else $ids=[uid()];
$where="u.role='employee' AND u.status='active'"; $p=[];
if($ids){ $where='u.id IN ('.implode(',',array_fill(0,count($ids),'?')).')'; $p=$ids; }
else{
  if(get('q')){ $nameCol=pickCol('users',['name','full_name','employee_name','first_name']); $where.=" AND (u.`$nameCol` LIKE ? OR u.department LIKE ? OR u.employee_id LIKE ?)"; $like='%'.get('q').'%'; $p=[$like,$like,$like]; }
  if(get('department')){ $where.=" AND u.department=?"; $p[]=get('department'); }
  if(get('branch_id')){ $where.=" AND u.branch_id=?"; $p[]=(int)get('branch_id'); }
}
$emps=q("SELECT u.*,b.name branch_name FROM users u LEFT JOIN branches b ON b.id=u.branch_id WHERE $where ORDER BY (u.name IS NULL OR TRIM(u.name)='') ASC, u.name LIMIT 200",$p);
if(!$staff && $emps && (int)$emps[0]['id']!==uid()) $emps=[];
$depts=q("SELECT DISTINCT department FROM users WHERE role='employee' AND department IS NOT NULL AND department<>'' ORDER BY department");
$branches=q("SELECT * FROM branches ORDER BY name");
$b=brand();
layout_start('Employee ID Cards','id_cards.php','Printable ID cards with photo, branding and employee code — single or bulk print');
pageActions('<button type="button" class="btn btn-primary" onclick="window.print()">Print ID Cards</button>');
?>
<style>
.id-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(330px,1fr));gap:18px}
.id-card{width:330px;max-width:100%;border-radius:18px;overflow:hidden;background:#fff;border:1px solid var(--border);box-shadow:var(--shadow-lg);margin:0 auto}
.id-head{background:linear-gradient(120deg,<?=$b['sidebar']?>,<?=$b['primary']?> 130%);color:#fff;padding:14px 18px;display:flex;align-items:center;gap:12px}
.id-head img{width:44px;height:44px;object-fit:contain;background:#fff;border-radius:10px;padding:3px}
.id-head .mark{width:44px;height:44px;border-radius:10px;background:rgba(255,255,255,.16);display:flex;align-items:center;justify-content:center;font-weight:850}
.id-head strong{display:block;font-size:15px;line-height:1.2}.id-head small{opacity:.8;font-size:11px;letter-spacing:.05em;text-transform:uppercase}
.id-body{display:flex;gap:16px;padding:18px}
.id-photo{width:96px;height:116px;flex:0 0 96px;border-radius:12px;object-fit:cover;background:#eef0fa}
.id-photo-fallback{width:96px;height:116px;flex:0 0 96px;border-radius:12px;background:linear-gradient(135deg,<?=$b['primary']?>,<?=$b['accent']?>);color:#fff;display:flex;align-items:center;justify-content:center;font-size:34px;font-weight:850}
.id-name{font-size:18px;font-weight:850;line-height:1.2;color:var(--navy)}
.id-role{color:<?=$b['primary']?>;font-weight:750;font-size:13px;margin:2px 0 10px}
.id-meta{font-size:12.5px;color:#475569;line-height:1.65}.id-meta b{color:var(--navy)}
.id-foot{display:flex;align-items:center;gap:14px;border-top:1px dashed var(--border-strong);padding:12px 18px}
.id-foot small{color:var(--muted);font-size:11px;line-height:1.5}
@media print{.id-grid{grid-template-columns:1fr 1fr}.id-card{box-shadow:none;break-inside:avoid;page-break-inside:avoid}.no-print{display:none!important}}
</style>
<?php if($staff):?>
<section class="card no-print"><form method="get" class="flex" style="gap:8px;flex-wrap:wrap">
<input name="q" placeholder="Search name / ID / department" value="<?=e(get('q'))?>" style="flex:1;min-width:190px">
<select name="department" style="width:auto"><option value="">All departments</option>
<?php foreach($depts as $d):?><option value="<?=e($d['department'])?>"<?=get('department')===$d['department']?' selected':''?>><?=e($d['department'])?></option><?php endforeach;?></select>
<select name="branch_id" style="width:auto"><option value="">All branches</option>
<?php foreach($branches as $br):?><option value="<?=(int)$br['id']?>"<?=(int)get('branch_id')===(int)$br['id']?' selected':''?>><?=e($br['name']??null)?></option><?php endforeach;?></select>
<button class="btn btn-primary" type="submit">Filter</button><a class="btn btn-outline" href="id_cards.php">Reset</a></form>
<p class="muted mt"><?=count($emps)?> card(s) shown. Bulk print: apply a filter and press <strong>Print ID Cards</strong>, or click an employee name for a single card.
<?php if($emps):?> Selected: <?php foreach(array_slice($emps,0,12) as $e2):?><a href="id_cards.php?id=<?=(int)$e2['id']?>"><?=e(trim((string)($e2['name']??''))?:('Employee '.employeeCode($e2)))?></a> · <?php endforeach;?><?php endif;?></p></section>
<?php endif;?>
<?php if(!$emps):?><section class="card"><?=emptyState('No employees found','Change the filter and try again.')?></section><?php endif;?>
<div class="id-grid">
<?php foreach($emps as $u): $code=employeeCode($u); $displayName=trim((string)rowFirst($u,['name','full_name','employee_name'],'') ) ?: trim((string)(($u['first_name']??'').' '.($u['last_name']??''))) ?: ('Employee '.$code); $u['name']=$displayName; ?>
<article class="id-card">
  <div class="id-head">
    <?php if($b['logo_url']!==''):?><img src="<?=e($b['logo_url'])?>" alt="logo"><?php else:?><span class="mark"><?=e($b['initials'])?></span><?php endif;?>
    <span><strong><?=nt($b['company_name'])?></strong><small><?=e($b['tagline'])?></small></span>
  </div>
  <div class="id-body">
    <?php if(!empty($u['profile_picture'])):?><img class="id-photo" src="<?=e(fileUrl($u['profile_picture']))?>" alt="<?=nt($u['name']??null)?>">
    <?php else:?><span class="id-photo-fallback"><?=e(initials($u['name']??null))?></span><?php endif;?>
    <div><div class="id-name"><?=nt($u['name']??null)?></div>
    <div class="id-role"><?=e(($u['designation']??null)?:'Employee')?></div>
    <div class="id-meta">
      ID: <b><?=e($code)?></b><br>
      Department: <b><?=e(($u['department']??null)?:'—')?></b><br>
      Branch: <b><?=e(($u['branch_name']??null)?:'—')?></b><br>
      <?php if(!empty($u['phone'])):?>Phone: <b><?=e($u['phone'])?></b><br><?php endif;?>
      <?php if(!empty($u['emirates_id'])):?>Emirates ID: <b><?=e($u['emirates_id'])?></b><?php endif;?>
    </div></div>
  </div>
  <div class="id-foot"><?=qrSvg((string)$b['company_name'].'|'.(string)$code.'|'.(string)($u['name']??''),76)?>
    <small><strong style="color:var(--navy)"><?=e($code)?></strong><br>Employee Identity Card<br>Valid while employed · <?=nt($b['company_name'])?><br>If found, please return to HR.</small>
  </div>
</article>
<?php endforeach;?>
</div>
<?php layout_end(); ?>
