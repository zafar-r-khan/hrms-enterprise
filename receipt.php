<?php
require_once __DIR__.'/inc/compliance.php'; requireLogin(); ensureComplianceTables();
/** Secure bill/receipt streamer (uploads/ is blocked by .htaccess). */
$id=(int)get('id');
$row=$id?q1("SELECT * FROM v2_expenses WHERE id=?",[$id]):null;
if(!$row||empty($row['receipt_path'])){ http_response_code(404); exit('Bill not found.'); }
if(!isStaff()&&(int)$row['user_id']!==uid()){ http_response_code(403); exit('You do not have access to this bill.'); }
$rel=ltrim(str_replace('\\','/',(string)$row['receipt_path']),'/');
while(str_starts_with($rel,'../')||str_starts_with($rel,'./')) $rel=substr($rel,strpos($rel,'/')+1);
if($rel===''||str_contains($rel,'..')){ http_response_code(404); exit('Bill file not found.'); }
$real=null;
foreach([webRootDir(),APP_ROOT_DIR] as $root){
    $candidate=realpath($root.'/'.$rel); $rootReal=realpath($root);
    if($candidate&&$rootReal&&str_starts_with($candidate,$rootReal.DIRECTORY_SEPARATOR)&&is_file($candidate)){ $real=$candidate; break; }
}
if(!$real){ http_response_code(404); exit('Bill file is missing on the server. Please re-upload it.'); }
$mime=mime_content_type($real)?:'application/octet-stream';
if(!in_array($mime,['application/pdf','image/jpeg','image/png','image/gif','image/webp'],true)) $mime='application/octet-stream';
$ext=strtolower(pathinfo($real,PATHINFO_EXTENSION));
header('Content-Type: '.$mime);
header('Content-Length: '.filesize($real));
header('Content-Disposition: '.(get('dl')==='1'?'attachment':'inline').'; filename="bill-claim-'.$id.($ext?'.'.$ext:'').'"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($real);
