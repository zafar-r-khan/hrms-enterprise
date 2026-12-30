<?php
declare(strict_types=1);
/**
 * Site-wide branding (Settings → Branding).
 * Logo, app/company name, tagline and brand colours are stored in
 * v2_settings (brand_*) and mirrored to companies columns when they exist.
 * Every surface reads brand(): sidebar, topbar, login, dashboard hero,
 * payslip/report/lifecycle/EOS/clearance print, emails, PWA manifest,
 * favicon. No logo uploaded => AB initials mark fallback.
 */
function brandHex($v, string $default): string {
    $v = trim((string)($v ?? ''));
    return preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtolower($v) : $default;
}
function brand(): array {
    static $b = null;
    if ($b !== null) return $b;
    $company = [];
    try { $company = q1("SELECT * FROM companies ORDER BY id LIMIT 1") ?: []; } catch (Throwable $e) {}
    $get = function (string $key) { try { return getSetting($key); } catch (Throwable $e) { return null; } };
    $companyName = trim((string)($get('brand_company_name') ?: ($company['name'] ?? '') ?: 'AL BADER EXCHANGE'));
    $appName     = trim((string)($get('brand_app_name') ?: 'ABE HRMS'));
    $tagline     = trim((string)($get('brand_tagline') ?: ($company['tagline'] ?? '') ?: $companyName));
    $logoPath    = trim((string)($get('brand_logo') ?: ($company['logo'] ?? '') ?: ($company['logo_path'] ?? '')));
    // Only trust a logo that really exists under web-root uploads/logos/.
    $logoFile = '';
    if ($logoPath !== '') {
        $rel = ltrim(str_replace('\\', '/', $logoPath), '/');
        while (str_starts_with($rel, '../') || str_starts_with($rel, './')) $rel = substr($rel, strpos($rel, '/') + 1);
        if (str_starts_with($rel, 'uploads/logos/') && !str_contains($rel, '..')) {
            $abs = webRootDir().'/'.$rel;
            if (is_file($abs)) { $logoPath = $rel; $logoFile = $abs; }
        }
    }
    if ($logoFile === '') $logoPath = '';
    $b = [
        'app_name'     => $appName !== '' ? $appName : 'ABE HRMS',
        'company_name' => $companyName !== '' ? $companyName : 'AL BADER EXCHANGE',
        'tagline'      => $tagline !== '' ? $tagline : $companyName,
        'logo_path'    => $logoPath,                       // uploads/logos/xxx.png or ''
        'logo_file'    => $logoFile,
        'logo_url'     => $logoPath !== '' ? 'logo.php?v='.(string)(@filemtime($logoFile) ?: 1) : '',
        'initials'     => initials($companyName) ?: 'AB',
        'primary'      => brandHex($get('brand_primary') ?: ($company['brand_primary'] ?? ''), '#4f46e5'),
        'accent'       => brandHex($get('brand_accent')  ?: ($company['brand_accent'] ?? ''),  '#14b8a6'),
        'sidebar'      => brandHex($get('brand_sidebar') ?: ($company['brand_sidebar'] ?? ''), '#141138'),
        'company'      => $company,
    ];
    return $b;
}
/** Logo <img> when uploaded, else AB initials mark. $cls sizes via CSS. */
function brandLogoIsLight(string $file): bool {
    // Sample opaque pixels: a white/light logo needs a dark chip, a dark
    // logo needs a white chip (previously white chip + white logo = blank).
    if (!function_exists('imagecreatefromstring')) return true;
    try {
        $img = @imagecreatefromstring((string)@file_get_contents($file));
        if (!$img) return true;
        $w = imagesx($img); $h = imagesy($img); $sum = 0; $n = 0;
        for ($y = 0; $y < $h; $y += max(1, intdiv($h, 24))) for ($x = 0; $x < $w; $x += max(1, intdiv($w, 24))) {
            $rgba = imagecolorat($img, $x, $y);
            $alpha = ($rgba >> 24) & 0x7F;
            if ($alpha > 100) continue; // transparent
            $sum += (0.299*(($rgba>>16)&0xFF) + 0.587*(($rgba>>8)&0xFF) + 0.114*($rgba&0xFF)); $n++;
        }
        imagedestroy($img);
        return $n ? ($sum/$n) > 150 : true;
    } catch (Throwable $e) { return true; }
}
function brandMark(string $cls = 'brand-mark'): string {
    $b = brand();
    if ($b['logo_url'] !== '') {
        $tone = brandLogoIsLight($b['logo_file']) ? 'brand-logo-on-dark' : 'brand-logo-on-light';
        return '<span class="'.e($cls).' brand-logo '.$tone.'" style="background:#141138 !important;color:#fff !important"><img src="'.e($b['logo_url']).'" alt="'.e($b['company_name']).' logo" style="background:transparent" onerror="this.style.display=\'none\';var i=this.parentNode.querySelector(\'.brand-logo-initials\');if(i){i.style.display=\'grid\';i.style.color=\'#fff\'}"><span class="brand-logo-initials" style="color:#fff">'.e($b['initials']).'</span></span>';
    }
    return '<span class="'.e($cls).'" style="background:#141138 !important;color:#fff !important">'.e($b['initials']).'</span>';
}
/** Sidebar / login brand block: logo + app name + company/tagline. */
function brandBlock(string $href): string {
    $b = brand();
    return '<a class="brand" href="'.e($href).'">'.brandMark()
        .'<span><strong>'.nt($b['app_name']).'</strong><small>'.e(strtoupper($b['tagline'])).'</small></span></a>';
}
/** CSS variables so Settings colours re-theme the whole app. */
function brandCssVars(): string {
    $b = brand();
    return '<style>:root{--indigo:'.$b['primary'].';--indigo-2:'.$b['primary'].';--violet:'.$b['primary']
        .';--teal:'.$b['accent'].';--teal-2:'.$b['accent'].';--navy:'.$b['sidebar'].';--navy-2:'.$b['sidebar']
        .';--grad:linear-gradient(120deg,'.$b['primary'].','.$b['accent'].' 130%)}'
        .'.sidebar{background:linear-gradient(178deg,'.$b['sidebar'].' 0%,'.$b['sidebar'].' 60%,'.$b['primary'].' 160%)}'
        .'.hero-banner{background:radial-gradient(560px 300px at 95% -30%,'.$b['accent'].'66,transparent 60%),linear-gradient(120deg,'.$b['sidebar'].','.$b['primary'].' 130%)}'
        .'.login-hero{background:radial-gradient(760px 520px at 12% 4%,'.$b['primary'].'bf,transparent 58%),radial-gradient(640px 480px at 96% 92%,'.$b['accent'].'80,transparent 58%),linear-gradient(152deg,'.$b['sidebar'].','.$b['primary'].' 145%)}'
        .'</style>';
}
/** <head> branding: title, dynamic PWA manifest, theme colour, favicon. */
function brandHead(string $title): string {
    $b = brand();
    $icon = $b['logo_url'] !== '' ? $b['logo_url'] : 'icon.svg';
    return '<title>'.e($title).' · '.e($b['app_name']).'</title>'
        .'<link rel="manifest" href="manifest.php"><meta name="theme-color" content="'.e($b['sidebar']).'">'
        .'<meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes">'
        .'<meta name="apple-mobile-web-app-title" content="'.e($b['app_name']).'">'
        .'<link rel="apple-touch-icon" href="'.e($icon).'"><link rel="icon" href="'.e($icon).'">';
}
/** Print-only letterhead (payslip / reports / lifecycle / EOS / clearance). */
function brandPrintHeader(string $docTitle = ''): string {
    $b = brand(); $c = $b['company'];
    $addr = trim(implode(' ', array_filter([$c['address'] ?? '', $c['city'] ?? '', $c['country'] ?? ''])));
    return '<div class="print-brand">'.brandMark('brand-mark print-logo')
        .'<span class="grow"><strong>'.nt($b['company_name']).'</strong>'
        .($b['tagline'] !== $b['company_name'] ? '<small>'.e($b['tagline']).'</small>' : '')
        .($addr !== '' ? '<small>'.e($addr).'</small>' : '')
        .(!empty($c['phone']) || !empty($c['email']) ? '<small>'.e(trim(($c['phone'] ?? '').'  '.($c['email'] ?? ''))).'</small>' : '')
        .'</span>'
        .($docTitle !== '' ? '<span class="print-doc"><strong>'.e($docTitle).'</strong><small>'.e(date('d M Y')).'</small></span>' : '')
        .'</div>';
}
/** Absolute logo URL for emails / manifest (empty when no logo). */
function brandLogoAbsoluteUrl(): string {
    $b = brand();
    if ($b['logo_url'] === '') return '';
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($host === '') return '';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return $scheme.'://'.$host.$dir.'/'.ltrim($b['logo_url'], '/');
}
/** Branded HTML header + footer wrapping a plain-text email body. */
function brandEmailHtml(string $bodyText): string {
    $b = brand(); $logo = brandLogoAbsoluteUrl();
    $head = $logo !== ''
        ? '<img src="'.e($logo).'" alt="'.e($b['company_name']).'" style="max-height:56px;max-width:220px">'
        : '<span style="display:inline-block;background:'.$b['sidebar'].';color:#fff;font-weight:900;border-radius:12px;padding:12px 14px">'.e($b['initials']).'</span>';
    return '<!doctype html><html><body style="margin:0;background:#f3f5fb;font-family:Arial,Helvetica,sans-serif;color:#191640">'
        .'<div style="max-width:600px;margin:24px auto;background:#fff;border-radius:16px;overflow:hidden">'
        .'<div style="background:'.$b['sidebar'].';padding:20px 28px;color:#fff">'.$head
        .'<div style="font-size:18px;font-weight:800;margin-top:10px">'.e($b['app_name']).'</div>'
        .'<div style="font-size:11px;letter-spacing:.14em;opacity:.75">'.e(strtoupper($b['tagline'])).'</div></div>'
        .'<div style="padding:26px 28px;font-size:15px;line-height:1.6">'.nl2br(e($bodyText)).'</div>'
        .'<div style="padding:16px 28px;border-top:1px solid #e6e9f4;color:#667085;font-size:12px">'
        .e($b['company_name']).' · '.e($b['app_name']).'</div></div></body></html>';
}
