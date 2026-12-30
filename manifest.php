<?php
declare(strict_types=1);
/** Dynamic PWA manifest: name/colours/icon follow Settings → Branding. */
require_once __DIR__.'/inc/helpers.php';
$b = brand();
$icons = [];
if ($b['logo_url'] !== '') {
    $ext = strtolower(pathinfo($b['logo_path'], PATHINFO_EXTENSION));
    $type = ['png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','webp'=>'image/webp','gif'=>'image/gif'][$ext] ?? 'image/png';
    $icons[] = ['src'=>'./'.$b['logo_url'],'sizes'=>'any','type'=>$type,'purpose'=>'any maskable'];
}
$icons[] = ['src'=>'./icon.svg','sizes'=>'any','type'=>'image/svg+xml','purpose'=>'any maskable'];
header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: no-cache');
echo json_encode([
    'name' => $b['company_name'].' '.$b['app_name'],
    'short_name' => $b['app_name'],
    'description' => 'Attendance, leave, payroll, documents and employee self-service',
    'start_url' => './index.php', 'scope' => './', 'display' => 'standalone',
    'orientation' => 'portrait-primary',
    'background_color' => $b['sidebar'], 'theme_color' => $b['sidebar'],
    'icons' => $icons,
], JSON_UNESCAPED_SLASHES);
