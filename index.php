<?php
require_once __DIR__.'/inc/layout.php';
if(isLoggedIn()) redirect(homeForRole());
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrfCheck();
 if(attemptLogin(post('email'),post('password'))) redirect(homeForRole());
 $error='Invalid email or password, or your account is inactive.';
}
?>
<!doctype html><html lang="<?=lang()?>" dir="<?=isRtl()?'rtl':'ltr'?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<?=brandHead(t('Sign in'))?><link rel="stylesheet" href="assets/style.css?v=<?= @filemtime(__DIR__.'/assets/style.css')?:1 ?>"><?=brandCssVars()?></head>
<body><div id="progress"></div><div class="login-shell">
<a href="careers.php" class="careers-pill" aria-label="<?=e(t('View Open Jobs — Careers'))?>"><?=icon('brief')?><span><?=e(t('Open Jobs'))?></span><span aria-hidden="true"><?=isRtl()?'←':'→'?></span></a>
<section class="login-hero">
 <?=brandBlock('index.php')?>
 <div>
  <span class="hero-eyebrow"><?=e(brand()['tagline'])?> · UAE HR · Payroll · Self-Service</span>
  <h1><?=e(t('People operations,'))?> <span class="grad-text"><?=e(t('beautifully simple.'))?></span></h1>
  <p><?=e(t('Attendance, leave, payroll, documents and employee self-service — one secure workspace for every branch and department.'))?></p>
  <div class="feature-list">
   <div class="feature"><span class="icon-chip"><?=icon('finger')?></span><span><strong><?=e(t("Biometric attendance"))?></strong><span><?=e(t("ZKTeco-ready punches, shifts & holidays"))?></span></span></div>
   <div class="feature"><span class="icon-chip"><?=icon('wallet')?></span><span><strong><?=e(t("Payroll & WPS"))?></strong><span><?=e(t("Payslips, loans, expenses & EOS"))?></span></span></div>
   <div class="feature"><span class="icon-chip"><?=icon('shield')?></span><span><strong><?=e(t("UAE compliance"))?></strong><span><?=e(t("Emirates ID, visa & labour expiry alerts"))?></span></span></div>
   <div class="feature"><span class="icon-chip"><?=icon('users')?></span><span><strong><?=e(t("Self-service"))?></strong><span><?=e(t("Leave, tasks, documents — anywhere"))?></span></span></div>
  </div>
 </div>
 <div class="hero-stats"><div><strong>UAE</strong><span><?=e(t("HR ready"))?></span></div><div><strong>24/7</strong><span><?=e(t("Self-service"))?></span></div></div>
</section>
<section class="login-panel"><div class="login-stack"><div class="login-card">
 <div style="display:flex;justify-content:space-between;align-items:center;gap:12px"><div class="eyebrow" style="margin:0"><?=e(t('Secure sign in'))?></div><?=langToggleHtml()?></div>
 <h2><?=e(t('Welcome back'))?></h2><p class="muted mb"><?=e(t('Sign in with your company email to continue.'))?></p>
 <?php if($error):?><div class="alert alert-error" role="alert"><?=e(t($error))?></div><?php endif;?>
 <form method="post"><?=csrfField()?>
  <div class="field"><label for="email"><?=e(t('Email address'))?></label><input id="email" type="email" name="email" required autocomplete="email" value="<?=e(post('email'))?>" placeholder="you@company.com"></div>
  <div class="field"><label for="password"><?=e(t('Password'))?></label><div class="pw-wrap"><input id="password" type="password" name="password" required autocomplete="current-password" placeholder="<?=e(t('Enter your password'))?>"><button type="button" class="pw-toggle" data-pw-toggle="password" aria-label="<?=e(t('Show password'))?>"><?=e(t('Show'))?></button></div></div>
  <button class="btn btn-primary" type="submit" style="width:100%"><?=e(t('Sign in'))?> <?=isRtl()?'←':'→'?></button>
 </form>
 <button type="button" id="installBtn" class="btn btn-outline mt" style="width:100%;display:none"><?=e(t('Install'))?> <?=e(brand()['app_name'])?> <?=e(t('app'))?></button>
 <div class="secure-note"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-3.6 8-10V5l-8-3-8 3v7c0 6.4 8 10 8 10zM9 11.5l2 2 4-4.5"/></svg><span><?=e(t('Protected by role-based access. On iPhone: Safari → Share → Add to Home Screen. On Android: Chrome → Install app.'))?></span></div>
</div>
<aside class="careers-banner">
 <span class="careers-banner-icon"><?=icon('brief')?></span>
 <span class="careers-banner-text"><strong><?=e(t('Looking for a job?'))?></strong><span><?=e(t('See open positions posted by HR and apply online — no account needed.'))?></span></span>
 <a href="careers.php" class="careers-banner-btn"><?=e(t('View Open Jobs'))?> <span aria-hidden="true"><?=isRtl()?'←':'→'?></span></a>
</aside>
</div></section></div><div id="toasts"></div><script>window.__i18n=<?=json_encode(jsI18n())?>;</script><script src="assets/app.js?v=<?= @filemtime(__DIR__.'/assets/app.js')?:1 ?>"></script></body></html>
