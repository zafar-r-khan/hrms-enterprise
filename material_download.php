<?php
require_once __DIR__.'/inc/portal.php'; requireLogin(); ensurePortalTables();
$m=q1("SELECT * FROM v2_training_materials WHERE id=?",[(int)get('id')]);
if(!$m||empty($m['file_path'])||!portalCanSee($m)){ http_response_code(404); exit('Material not found.'); }
$rel=ltrim(str_replace('\\','/',(string)$m['file_path']),'/');
while(str_starts_with($rel,'../')||str_starts_with($rel,'./')) $rel=substr($rel,strpos($rel,'/')+1);
if(!str_starts_with($rel,'uploads/training/')||str_contains($rel,'..')){ http_response_code(404); exit('Material not found.'); }
$abs=webRootDir().'/'.$rel;
if(!is_file($abs)){ http_response_code(404); exit('File missing.'); }
$mime=mime_content_type($abs)?:'application/octet-stream';
$allowed=['application/pdf','video/mp4','video/webm','image/jpeg','image/png','text/plain','application/zip',
 'application/msword','application/vnd.openxmlformats-officedocument.wordprocessingml.document',
 'application/vnd.ms-powerpoint','application/vnd.openxmlformats-officedocument.presentationml.presentation',
 'application/vnd.ms-excel','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];
if(!in_array($mime,$allowed,true)) $mime='application/octet-stream';
$name=preg_replace('/[^A-Za-z0-9._-]/','_',(string)($m['file_name']?:basename($rel)));
header('Content-Type: '.$mime);
header('Content-Length: '.filesize($abs));
header('Content-Disposition: '.(get('inline')?'inline':'attachment').'; filename="'.$name.'"');
header('X-Content-Type-Options: nosniff');
readfile($abs);
