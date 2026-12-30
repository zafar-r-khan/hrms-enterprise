<?php
declare(strict_types=1);
/** Public streamer for the company logo (uploads/ may be .htaccess-blocked). */
require_once __DIR__.'/inc/helpers.php';
$b = brand();
$file = $b['logo_file'] ?? '';
if ($file === '' || !is_file($file)) { http_response_code(404); exit; }
$mime = ['png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','webp'=>'image/webp','gif'=>'image/gif']
    [strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
header('Content-Type: '.$mime);
header('Content-Length: '.filesize($file));
header('Cache-Control: public, max-age=86400');
header('X-Content-Type-Options: nosniff');
readfile($file);
