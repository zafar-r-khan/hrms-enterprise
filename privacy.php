<?php
require_once __DIR__.'/inc/crud.php'; require_once __DIR__.'/inc/mohre.php'; requireLogin(); ensureMohreTables();
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck(); $act=post('action');
 if($act==='consent'){
  x("INSERT INTO v2_privacy_consents (user_id,consent_type,version,accepted_at,ip_address) VALUES (?,?,?,?,?)
     ON DUPLICATE KEY UPDATE version=VALUES(version),accepted_at=VALUES(accepted_at),ip_address=VALUES(ip_address)",
    [uid(),'privacy_notice',getSetting('privacy_notice_version')?:'1.0',date('Y-m-d H:i:s'),$_SERVER['REMOTE_ADDR']??'']);
  flash('success','Privacy notice acknowledged. Thank you.'); logActivity('privacy_consent','Privacy notice acknowledged');
 } elseif($act==='two_factor'){
  $on=post('enabled')==='1'?1:0;
  try{updateRaw('users',uid(),['two_factor_enabled'=>$on,'two_factor_method'=>$on?'authenticator_app':null]);}catch(Throwable $e){}
  flash('success',$on?'Two-factor authentication flag enabled for your account. HR will complete authenticator enrollment with you.':'Two-factor flag disabled.');
  logActivity('two_factor_flag','2FA flag '.($on?'enabled':'disabled'));
 } elseif(isAdmin()&&$act==='policy'){
  setSetting('privacy_notice',trim((string)post('privacy_notice')));
  setSetting('privacy_notice_version',trim((string)post('privacy_notice_version'))?:'1.0');
  setSetting('data_retention_years',(string)max(1,(int)post('data_retention_years')));
  setSetting('data_retention_note',trim((string)post('data_retention_note')));
  flash('success','Privacy / retention policy saved.'); logActivity('privacy_policy','PDPL policy updated');
 }
 redirect('privacy.php');}
$notice=getSetting('privacy_notice')?:'We collect employee personal data (identity documents, contact details, salary and attendance) only for employment, payroll (WPS), visa/work-permit and legal compliance under UAE law and the UAE Personal Data Protection Law (Federal Decree-Law 45/2021). Data is shared only with government authorities, banks/exchange houses for salary payment, and service providers under contract. You may request access or correction of your data through HR.';
$version=getSetting('privacy_notice_version')?:'1.0';
$retentionYears=(int)(getSetting('data_retention_years')?:5);
$retentionNote=getSetting('data_retention_note')?:'Employee files are retained for the employment period plus the retention period below, then securely deleted/anonymised unless law requires longer retention (e.g. payroll/WPS and labour records).';
$myConsent=q1("SELECT * FROM v2_privacy_consents WHERE user_id=? AND consent_type='privacy_notice'",[uid()]);
$me=currentUser(); $twoFa=!empty($me['two_factor_enabled']);
layout_start('Privacy & Data Protection','privacy.php','UAE PDPL (FDL 45/2021) privacy notice, consent, retention and account security');
?>
<section class="grid grid-2">
<div class="card"><div class="section-title"><h2>Privacy Notice</h2><?=badge('Version '.$version,'indigo')?></div>
<p><?=nl2br(e($notice))?></p>
<p class="small muted"><strong>Data Retention:</strong> <?=$retentionYears?> year(s) after employment ends. <?=e($retentionNote)?></p>
<?php if($myConsent&&$myConsent['accepted_at']):?><p><?=badge('Acknowledged '.dtFmt($myConsent['accepted_at']),'green')?></p>
<?php else:?><form method="post"><?=csrfField()?><input type="hidden" name="action" value="consent">
<button class="btn btn-primary" type="submit">I Acknowledge the Privacy Notice</button></form><?php endif;?></div>
<div class="card"><div class="section-title"><h2>Two-Factor Authentication (2FA)</h2><?=badge($twoFa?'Enabled':'Not enabled',$twoFa?'green':'grey')?></div>
<p class="muted">2FA-ready flag for your account. When enabled, HR completes authenticator-app enrollment and login verification is enforced for flagged accounts in the next security rollout — your password login keeps working meanwhile, so there is no lockout risk.</p>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="two_factor">
<input type="hidden" name="enabled" value="<?=$twoFa?'0':'1'?>">
<button class="btn <?=$twoFa?'btn-outline':'btn-primary'?>" type="submit"><?=$twoFa?'Disable 2FA Flag':'Enable 2FA Flag'?></button></form>
<?php if(isStaff()): $tot=(int)qv("SELECT COUNT(*) FROM users WHERE status='active'");
 $cons=(int)qv("SELECT COUNT(*) FROM v2_privacy_consents WHERE consent_type='privacy_notice' AND accepted_at IS NOT NULL");
 $tfa=hasCol('users','two_factor_enabled')?(int)qv("SELECT COUNT(*) FROM users WHERE status='active' AND two_factor_enabled=1"):0;?>
<p class="small muted mt">Consent coverage: <?=$cons?> / <?=$tot?> users · 2FA flagged: <?=$tfa?> users</p><?php endif;?></div>
</section>
<?php if(isAdmin()):?><section class="card"><div class="section-title"><h2>Privacy Policy Settings (Admin)</h2></div>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="policy"><div class="form-grid">
<div class="field"><label>Notice Version</label><input name="privacy_notice_version" value="<?=e($version)?>"></div>
<div class="field"><label>Retention (years after exit)</label><input type="number" min="1" max="25" name="data_retention_years" value="<?=$retentionYears?>"></div>
<div class="field span2"><label>Privacy Notice Text</label><textarea name="privacy_notice" rows="5"><?=e($notice)?></textarea></div>
<div class="field span2"><label>Retention Note</label><textarea name="data_retention_note" rows="3"><?=e($retentionNote)?></textarea></div>
</div><button class="btn btn-primary" type="submit">Save Policy</button></form></section><?php endif;?>
<?php layout_end(); ?>
