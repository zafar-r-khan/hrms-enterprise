<?php
require_once __DIR__.'/inc/portal.php'; requireLogin();
// Candidate CV download (staff only): download.php?cv=<application id>
if((int)get('cv')){
 if(!isStaff()){ http_response_code(403); exit('You do not have access to this file.'); }
 ensurePortalTables(); $AT=jobAppTable();
 $app=q1("SELECT * FROM `$AT` WHERE id=?",[(int)get('cv')]);
 $rel=ltrim(str_replace('\\','/',(string)($app['resume_path']??$app['cv_path']??'')),'/');
 while(str_starts_with($rel,'../')||str_starts_with($rel,'./')) $rel=substr($rel,strpos($rel,'/')+1);
 if(!$app||$rel===''||str_contains($rel,'..')||!str_starts_with($rel,'uploads/cv/')){ http_response_code(404); exit('CV not found.'); }
 $real=null;
 foreach([webRootDir(),APP_ROOT_DIR] as $root){ $c=realpath($root.'/'.$rel); $rr=realpath($root);
  if($c&&$rr&&str_starts_with($c,$rr.DIRECTORY_SEPARATOR)&&is_file($c)){ $real=$c; break; } }
 if(!$real){ http_response_code(404); exit('CV file is missing on the server.'); }
 $mime=mime_content_type($real)?:'application/octet-stream';
 if(!in_array($mime,['application/pdf','application/msword','application/vnd.openxmlformats-officedocument.wordprocessingml.document'],true)) $mime='application/octet-stream';
 $ext=strtolower(pathinfo($real,PATHINFO_EXTENSION));
 header('Content-Type: '.$mime); header('Content-Length: '.filesize($real));
 header('Content-Disposition: attachment; filename="candidate-cv'.($ext?'.'.$ext:'').'"');
 header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store');
 readfile($real); exit;
}
/**
 * Secure document streamer. Uploads live under uploads/ which is blocked by
 * .htaccess (direct link = 403), so files are served through here after an
 * auth + ownership check: staff/admin can open any employee document, an
 * employee only their own.
 */
$id=(int)get('id');
$doc=$id?q1("SELECT d.*,t.name AS type_name FROM employee_documents d LEFT JOIN document_types t ON t.id=d.document_type_id WHERE d.id=?",[$id]):null;
if(!$doc){ http_response_code(404); exit('Document not found.'); }
$owner=(int)($doc['user_id']??$doc['employee_id']??0);
if(!isStaff() && $owner!==uid()){ http_response_code(403); exit('You do not have access to this document.'); }
$rel=ltrim(str_replace('\\','/',(string)($doc['file_path']??'')),'/');
while(str_starts_with($rel,'../')||str_starts_with($rel,'./')) $rel=substr($rel,strpos($rel,'/')+1);
if($rel===''||str_contains($rel,'..')){ http_response_code(404); exit('Document file not found.'); }
// Resolve inside web root (or app root in /v2/ layout) and refuse escapes.
$real=null;
foreach([webRootDir(),APP_ROOT_DIR] as $root){
    $candidate=realpath($root.'/'.$rel);
    $rootReal=realpath($root);
    if($candidate && $rootReal && str_starts_with($candidate,$rootReal.DIRECTORY_SEPARATOR) && is_file($candidate)){ $real=$candidate; break; }
}
if(!$real){ http_response_code(404); exit('Document file is missing on the server. Please re-upload it.'); }
$mime=mime_content_type($real)?:'application/octet-stream';
$allowed=['application/pdf','image/jpeg','image/png','image/gif','image/webp'];
if(!in_array($mime,$allowed,true)) $mime='application/octet-stream';
$ext=strtolower(pathinfo($real,PATHINFO_EXTENSION));
$label=preg_replace('/[^A-Za-z0-9 _.-]+/','',trim((string)($doc['type_name']??'document')))?:'document';
$filename=$label.($ext?'.'.$ext:'');
$inline=in_array($mime,['application/pdf','image/jpeg','image/png','image/gif','image/webp'],true) && get('dl')!=='1';
header('Content-Type: '.$mime);
header('Content-Length: '.filesize($real));
header('Content-Disposition: '.($inline?'inline':'attachment').'; filename="'.str_replace('"','',$filename).'"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($real);
