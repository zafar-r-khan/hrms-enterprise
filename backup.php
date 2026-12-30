<?php
require_once __DIR__.'/inc/crud.php'; requireAdmin();
/**
 * Admin backup tool: zips the whole web root (old + new site files and
 * uploads) into a folder OUTSIDE the web root when writable
 * (../hrms-backups beside htdocs), otherwise into a protected
 * _backups/ folder inside web root with a deny-all .htaccess.
 * Database is NOT in the zip — export it from phpMyAdmin (see notes).
 * Backups can be downloaded/deleted from this page (admin only).
 */
function backupDir(): array {
    $outside=dirname(webRootDir()).'/hrms-backups';
    if(@is_dir($outside)||@mkdir($outside,0755,true)){
        if(@is_writable($outside)) return [$outside,'outside web root (not publicly accessible)'];
    }
    $inside=webRootDir().'/_backups';
    if(!@is_dir($inside)) @mkdir($inside,0755,true);
    $ht=$inside.'/.htaccess';
    if(!@file_exists($ht)) @file_put_contents($ht,"Require all denied\nDeny from all\n");
    $idx=$inside.'/index.html';
    if(!@file_exists($idx)) @file_put_contents($idx,'');
    return [$inside,'protected _backups folder in web root (.htaccess deny all)'];
}
[$bdir,$blabel]=backupDir();
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 if(post('action')==='create'){
  if(!class_exists('ZipArchive')){ flash('error','ZipArchive is not available on this hosting. Use the file manager Compress feature instead.'); redirect('backup.php'); }
  $name='hrms-backup-'.date('Ymd-His').'.zip';
  $dest=$bdir.'/'.$name;
  $zip=new ZipArchive();
  if($zip->open($dest,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true){
    flash('error','Could not create backup file in '.$blabel.'.'); redirect('backup.php');
  }
  $root=webRootDir(); $rootReal=realpath($root)?:$root;
  $skipDirs=['_backups','hrms-backups'];
  $count=0;$bytes=0;
  $it=new RecursiveIteratorIterator(
    new RecursiveCallbackFilterIterator(
      new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),
      function($cur) use($skipDirs,$bdir){
        if($cur->isDir() && in_array($cur->getFilename(),$skipDirs,true)) return false;
        if(str_starts_with($cur->getPathname(),$bdir)) return false;
        return true;
      }),
    RecursiveIteratorIterator::LEAVES_ONLY);
  foreach($it as $file){
    if(!$file->isFile()) continue;
    $path=$file->getPathname();
    $rel=substr($path,strlen($rootReal)+1);
    if($rel===false||$rel==='') continue;
    // Never include other backup zips or credential files (DB config,
    // env/secrets) — a downloaded backup must not leak live passwords.
    if(preg_match('/hrms-backup-.*\.zip$/i',$rel)) continue;
    if(preg_match('#(^|/)(config\.php|\.env[^/]*|[^/]*credentials[^/]*|[^/]*secret[^/]*)$#i',$rel)) continue;
    if($zip->addFile($path,str_replace('\\','/',$rel))){ $count++; $bytes+=$file->getSize(); }
  }
  $zip->addFromString('BACKUP-INFO.txt',
    brand()['app_name']." backup\nCreated: ".date('Y-m-d H:i:s')." (".appTimezone().")\n".
    "Source: web root of your-hrms-domain.example (old site + v2 + uploads)\nFiles: $count\n".
    "NOTE: database is not included. Export the MySQL database from\n".
    "InfinityFree > MySQL Databases > phpMyAdmin > Export, and keep that\n".
    ".sql file together with this zip for a full restore.\n");
  $zip->close();
  logActivity('backup_create','Backup created: '.$name.' ('.$count.' files)');
  flash('success','Backup created: '.$name.' — '.$count.' files, '.number_format($bytes/1048576,2).' MB, stored '.$blabel.'.');
 }
 if(post('action')==='delete'){
  $f=basename((string)post('file'));
  if(preg_match('/^hrms-backup-[\d-]+\.zip$/',$f) && is_file($bdir.'/'.$f)){
    @unlink($bdir.'/'.$f); logActivity('backup_delete','Backup deleted: '.$f); flash('success','Backup deleted.');
  } else flash('error','Backup file not found.');
 }
 redirect('backup.php');
}
if(get('download')){
  $f=basename((string)get('download'));
  if(preg_match('/^hrms-backup-[\d-]+\.zip$/',$f) && is_file($bdir.'/'.$f)){
    header('Content-Type: application/zip');
    header('Content-Length: '.filesize($bdir.'/'.$f));
    header('Content-Disposition: attachment; filename="'.$f.'"');
    header('X-Content-Type-Options: nosniff');
    readfile($bdir.'/'.$f); exit;
  }
  http_response_code(404); exit('Backup not found.');
}
$backups=[];
foreach(glob($bdir.'/hrms-backup-*.zip')?:[] as $f)
  $backups[]=['name'=>basename($f),'size'=>filesize($f),'time'=>filemtime($f)];
usort($backups,fn($a,$b)=>$b['time']<=>$a['time']);
layout_start('Backup','backup.php','Full site backup (files + uploads), stored '.$blabel);
?>
<section class="card"><div class="section-title"><h2>Create Backup</h2></div>
<p class="muted">Zips the entire web root — old site files, new HRMS and uploads — into <strong><?=e($blabel)?></strong>.
Do this before deleting old files or any major change.</p>
<p class="muted"><strong>Database separately:</strong> Also download InfinityFree → MySQL Databases → phpMyAdmin → Export (.sql) and keep it with the zip — both are needed for a full restore.</p>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="create">
<button class="btn btn-primary" type="submit" data-confirm="Create a full site backup zip now?">Create Backup Now</button></form></section>
<section class="card"><div class="section-title"><h2>Existing Backups</h2></div>
<?php if(!$backups) echo emptyState('No backups yet','Create the first backup above before deleting old files.');?>
<?php foreach($backups as $b):?><div class="list-row"><span class="grow"><strong><?=nt($b['name'])?></strong><br>
<small class="muted"><?=e(date('d M Y, h:i A',$b['time']))?> · <?=e(number_format($b['size']/1048576,2))?> MB</small></span>
<a class="btn btn-outline btn-sm" href="backup.php?download=<?=e(urlencode($b['name']))?>">Download</a>
<form method="post" style="display:inline"><?=csrfField()?><input type="hidden" name="action" value="delete"><input type="hidden" name="file" value="<?=nt($b['name'])?>">
<button class="btn btn-outline btn-sm" style="color:var(--red)" type="submit" data-confirm="Delete this backup permanently?">Delete</button></form></div><?php endforeach;?>
</section>
<?php layout_end(); ?>
