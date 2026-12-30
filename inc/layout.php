<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';
function icon(string $n): string {
 $p=[
 'dashboard'=>'M4 4h7v7H4zM13 4h7v4h-7zM13 10h7v10h-7zM4 13h7v7H4z',
 'users'=>'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM22 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8',
 'building'=>'M4 21V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16M2 21h20M9 7h2m-2 4h2m-2 4h2m4-8h2m-2 4h2m-2 4h2',
 'clock'=>'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20zM12 6v6l4 2',
 'calendar'=>'M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zM3 10h18M8 2v4m8-4v4',
 'file'=>'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M9 13h6M9 17h6',
 'alert'=>'M12 9v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z',
 'wallet'=>'M21 12V7H5a2 2 0 0 1 0-4h14v4M3 5v14a2 2 0 0 0 2 2h16v-5M21 12h-5a2 2 0 0 0 0 4h5z',
 'chart'=>'M3 3v18h18M8 17V9m5 8V5m5 12v-6',
 'finger'=>'M12 11a3 3 0 0 1 3 3c0 2.5-.5 4.5-1 6M9 14c0 3-.3 5-1 7M5.5 10a7 7 0 0 1 13 0c0 4-.5 7-1.5 10M12 8a6 6 0 0 1 6 6',
 'mega'=>'m3 11 18-5v12L3 14v-3zM11.6 16.8a3 3 0 1 1-5.8-1.6',
 'mail'=>'M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zM22 6l-10 7L2 6',
 'settings'=>'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19 12a7 7 0 0 0-.1-1.2l2-1.6-2-3.4-2.4 1a7 7 0 0 0-2-1.2L14 3h-4l-.5 2.6a7 7 0 0 0-2 1.2l-2.4-1-2 3.4 2 1.6A7 7 0 0 0 5 12c0 .4 0 .8.1 1.2l-2 1.6 2 3.4 2.4-1a7 7 0 0 0 2 1.2L10 21h4l.5-2.6a7 7 0 0 0 2-1.2l2.4 1 2-3.4-2-1.6c.1-.4.1-.8.1-1.2z',
 'sun'=>'M12 17a5 5 0 1 0 0-10 5 5 0 0 0 0 10zM12 2v2m0 16v2M4.9 4.9l1.4 1.4m11.4 11.4 1.4 1.4M2 12h2m16 0h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4',
 'shift'=>'M17 2.1 21 6l-3.9 3.9M3 12a9 9 0 0 1 15.5-6.4L21 8M7 21.9 3 18l3.9-3.9M21 12a9 9 0 0 1-15.5 6.4L3 16',
 'star'=>'m12 2 3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1z',
 'brief'=>'M2 7h20v13H2zM16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2M2 13h20',
 'task'=>'M9 6h11M9 12h11M9 18h11M4 5l1 1 2-2M4 11l1 1 2-2M4 17l1 1 2-2',
 'receipt'=>'M5 2h14v20l-2-1.5L15 22l-2-1.5L11 22l-2-1.5L7 22l-2-1.5zM9 7h6M9 11h6',
 'loan'=>'M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6',
 'box'=>'M21 8 12 3 3 8v8l9 5 9-5zM3 8l9 5 9-5M12 13v8',
 'book'=>'M4 19.5A2.5 2.5 0 0 1 6.5 17H20V2H6.5A2.5 2.5 0 0 0 4 4.5zM4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5',
 'logout'=>'M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9',
 'home'=>'m3 10 9-7 9 7v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z',
 'shield'=>'M12 22s8-3.6 8-10V5l-8-3-8 3v7c0 6.4 8 10 8 10zM9 11.5l2 2 4-4.5',
 'plus'=>'M12 5v14M5 12h14',
 'check'=>'M20 6 9 17l-5-5',
 'send'=>'m22 2-7 20-4-9-9-4zM22 2 11 13',
 'scan'=>'M3 7V5a2 2 0 0 1 2-2h2M17 3h2a2 2 0 0 1 2 2v2M21 17v2a2 2 0 0 1-2 2h-2M7 21H5a2 2 0 0 1-2-2v-2M3 12h18',
 'idcard'=>'M2 6a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2zM7 10a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM4.5 16c.6-1.4 1.5-2 2.5-2s1.9.6 2.5 2M14 9h5M14 13h5',
 'camera'=>'M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2zM12 17a4 4 0 1 0 0-8 4 4 0 0 0 0 8z',
 ];
 $d=$p[$n]??$p['dashboard'];
 return '<svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'.$d.'"/></svg>';
}
function navGroups(): array {
 if(isStaff()){
  $g=[
   'Main'=>[['dashboard','Dashboard','dashboard.php']],
   'HR'=>[['users','Employees','employees.php'],['building','Departments','departments.php'],['building','Branches','branches.php'],['clock','Attendance','attendance.php'],['calendar','Leave','leave.php'],['sun','Holidays','holidays.php'],['shift','Shifts','shifts.php'],['shield','UAE Labour Law','uae_rules.php'],['loan','EOS Calculator','eos.php'],['users','Employee Lifecycle','lifecycle.php'],['check','Exit Clearance','clearance.php'],['shield','Registration & Compliance','compliance.php'],['scan','Scan Documents','scan.php'],['idcard','ID Cards','id_cards.php']],
   'People'=>[['star','Performance','performance.php'],['brief','Recruitment','recruitment.php'],['brief','Job Portal','job_portal.php'],['calendar','Interviews & Assessment','interviews.php'],['task','Tasks','tasks.php'],['book','Training','training.php'],['book','Training & Exams','training_exams.php']],
   'Documents'=>[['file','Documents','documents.php'],['scan','Scan Documents','scan.php'],['shield','Compliance','compliance.php'],['alert','Expiry Alerts','expiry.php']],
   'Finance'=>[['wallet','Salary & Increments','salary.php'],['wallet','Payroll','payroll.php'],['receipt','Bill Claims','expenses.php'],['loan','Loans','loans.php'],['box','Assets','assets.php'],['chart','Reports Hub','reports.php']],
   'Communication'=>[['mega','Announcements','announcements.php'],['mega','Broadcast','broadcast.php'],['mail','Messages','messages.php'],['alert','Grievances & Requests','grievances.php'],['shield','Disciplinary Register','disciplinary.php'],['shield','Health & Safety','safety.php'],['wallet','Final Dues Tracker','final_dues.php'],['chart','Emiratisation / Nafis','emiratisation.php'],['shield','Privacy & PDPL','privacy.php']],
   'System'=>[['finger','Biometric','biometric.php']],
  ];
  if(isAdmin()){ $g['System'][]=['settings','Settings','settings.php']; $g['System'][]=['file','Activity Center','audit_logs.php']; $g['System'][]=['file','Backup','backup.php']; }
  $g['My Workspace']=[['home','My Dashboard','my.php'],['calendar','My Leave','my_leave.php'],['task','My Tasks','my_tasks.php'],['brief','Job Portal','job_portal.php'],['book','Training & Exams','training_exams.php'],['mega','Broadcast','broadcast.php'],['receipt','My Bill Claims','my_expenses.php'],['scan','Scan Documents','scan.php'],['idcard','My ID Card','id_cards.php'],['camera','My Photo','profile_photo.php']];
  return $g;
 }
 return [
  'My Workspace'=>[['home','My Dashboard','my.php'],['clock','Clock In / Out','my_attendance.php'],['calendar','My Leave','my_leave.php'],['task','My Tasks','my_tasks.php'],['star','My Performance','my_performance.php'],['alert','My Requests','my_grievances.php']],
  'My Records'=>[['wallet','My Payslips','my_payslips.php'],['receipt','My Bill Claims','my_expenses.php'],['file','My Documents','my_documents.php'],['scan','Scan Documents','scan.php'],['idcard','My ID Card','id_cards.php'],['camera','My Photo','profile_photo.php'],['users','My Profile','my_profile.php']],
  'Company'=>[['brief','Job Portal','job_portal.php'],['book','Training & Exams','training_exams.php'],['mega','Broadcast','broadcast.php'],['mega','Announcements','announcements.php'],['mail','Messages','messages.php'],['alert','My Warnings','disciplinary.php'],['shield','Privacy & PDPL','privacy.php'],['shield','UAE Labour Law','uae_rules.php'],['loan','EOS Calculator','eos.php']],
 ];
}
function bottomNavItems(): array {
 if(isStaff()) return [['dashboard','Home','dashboard.php'],['users','People','employees.php'],['clock','Attend','attendance.php'],['calendar','Leave','leave.php'],['home','My Space','my.php']];
 return [['home','Home','my.php'],['clock','Clock','my_attendance.php'],['calendar','Leave','my_leave.php'],['wallet','Payslips','my_payslips.php'],['users','Profile','my_profile.php']];
}
function layout_start(string $title,string $active='',string $subtitle='',bool $titleIsUserData=false): void {
 requireLogin();
 if(isRtl()) ob_start('translateHtml'); // Arabic: translate page body text nodes
 if(!$titleIsUserData) if(!$titleIsUserData) $title=translateText($title); $subtitle=translateText($subtitle);
 $titleHtml=$titleIsUserData?nt($title):e($title);
 $titleHtml=$titleIsUserData?nt($title):e($title);
 $flashes=$_SESSION['flash']??[]; unset($_SESSION['flash']);
 foreach($flashes as &$f) $f['msg']=translateText((string)($f['msg']??'')); unset($f);
 $name=displayName();
 echo '<!doctype html><html lang="'.lang().'" dir="'.(isRtl()?'rtl':'ltr').'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
 echo brandHead($title);
 $cssV=@filemtime(__DIR__.'/../assets/style.css')?:1; echo '<link rel="stylesheet" href="assets/style.css?v='.$cssV.'">'.brandCssVars().'</head><body>';
 echo '<div id="progress"></div><div class="shell">';
 echo '<aside class="sidebar" id="sidebar">'.brandBlock(homeForRole());
 echo '<div class="nav-search"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg><input type="search" id="navSearch" placeholder="'.e(t('Search menu...')).'" aria-label="'.e(t('Search menu...')).'" autocomplete="off"></div>';
 echo '<nav id="sideNav" aria-label="'.e(t('Menu')).'">';
 $groups=navGroups(); $activeGroup=null;
 foreach($groups as $group=>$items){ foreach($items as $it){ if($active===$it[2]){ $activeGroup=$group; break 2; } } }
 foreach($groups as $group=>$items){
   $isMain=($group==='Main'); $open=$isMain||$group===$activeGroup||($activeGroup===null&&$group===array_key_first($groups));
   echo '<section class="nav-section'.($open?' open':'').($isMain?' nav-static':'').'" data-group="'.e($group).'">';
   if($isMain){ echo '<div class="nav-group">'.e(t($group)).'</div>'; }
   else echo '<button type="button" class="nav-group nav-toggle" aria-expanded="'.($open?'true':'false').'"><span>'.e(t($group)).'</span><span class="nav-count">'.count($items).'</span><svg class="nav-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></button>';
   echo '<div class="nav-items"><div class="nav-items-inner">';
   foreach($items as [$ic,$label,$url]) echo '<a class="nav-item'.($active===$url?' active':'').'" href="'.e($url).'" data-search="'.e(mb_strtolower($label.' '.t($label).' '.$group.' '.t($group))).'">'.icon($ic).'<span>'.e(t($label)).'</span></a>';
   echo '</div></div></section>';
 }
 echo '<div class="nav-empty" id="navEmpty" hidden>'.e(t('No menu items found')).'</div>';
 echo '</nav><div class="sidebar-user"><div class="sidebar-user-card"><span class="avatar avatar-fallback">'.e(initials($name)).'</span><span><strong>'.nt($name).'</strong><small>'.e(t(ucwords(str_replace('_',' ',role())))).'</small></span></div>';
 echo '<a class="nav-item logout" href="logout.php">'.icon('logout').'<span>'.e(t('Sign out')).'</span></a></div></aside>';
 echo '<div class="overlay" id="overlay"></div><div class="main">';
 echo '<header class="topbar"><button type="button" class="icon-btn hamburger" id="hamburger" aria-label="Open menu"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h10"/></svg></button>';
 echo brandMark('brand-mark topbar-logo');
 echo '<div><div class="topbar-title">'.e($title).'</div><div class="topbar-crumb">'.e(brand()['app_name']).' &nbsp;/&nbsp; <b>'.e($title).'</b></div></div>';
 echo langToggleHtml(); echo '<span class="date-pill live-clock" id="liveClock" data-timezone="'.e(appTimezone()).'" style="margin-inline-start:0" title="'.e(appTimezone()).'">'.e(translateText(date('D, d M Y · h:i:s A'))).'</span><div class="topbar-user" style="margin-left:0"><span class="avatar avatar-fallback">'.e(initials($name)).'</span><span class="topbar-name"><strong>'.nt($name).'</strong><small>'.e(t(ucwords(str_replace('_',' ',role())))).'</small></span></div></header>';
 echo '<main class="content">'.brandPrintHeader($title).'<div class="page-head"><div><div class="eyebrow">'.e(brand()['company_name']).'</div><h1>'.e($title).'</h1>'.($subtitle?'<p>'.e($subtitle).'</p>':'').'</div><div class="page-actions" id="pageActions"></div></div>';
 if($flashes) echo '<script>window.__flashes='.json_encode($flashes).';</script>';
}
function layout_end(): void {
 $cur=basename($_SERVER['SCRIPT_NAME']??'');
 echo '</main><nav class="bottom-nav" aria-label="Quick navigation">';
 foreach(bottomNavItems() as [$ic,$label,$url]) echo '<a class="'.($cur===$url?'active':'').'" href="'.e($url).'">'.icon($ic).'<span>'.e(t($label)).'</span></a>';
 echo '</nav>'; echo '<footer class="footer">'.nt(brand()['app_name']).' · '.nt(brand()['company_name']).'</footer></div></div><div id="toasts"></div><div id="confirmModal" class="modal hidden"><div class="modal-card"><div class="modal-icon">!</div><h3 id="confirmTitle">'.e(t('Are you sure?')).'</h3><p id="confirmMsg"></p><div class="modal-actions"><button type="button" class="btn btn-outline" id="confirmCancel">'.e(t('Cancel')).'</button><button type="button" class="btn btn-danger" id="confirmOk">'.e(t('Yes, continue')).'</button></div></div></div><script>window.__i18n='.json_encode(jsI18n()).';</script><script src="assets/app.js?v=' . (@filemtime(__DIR__.'/../assets/app.js')?:1) . '"></script></body></html>'; }
function pageActions(string $html): void { echo '<script>document.getElementById("pageActions").innerHTML='.json_encode(translateHtml($html)).';</script>'; }
