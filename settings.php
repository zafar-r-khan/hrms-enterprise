<?php
require_once __DIR__.'/inc/layout.php'; require_once __DIR__.'/inc/uae.php'; requireAdmin();
$company=q1("SELECT * FROM companies ORDER BY id LIMIT 1")?:[];
$cols=columns('companies');
$templates=[
 ['Leave Approved','Hello {employee_name}, your {leave_type} from {start_date} to {end_date} has been approved.'],
 ['Leave Rejected','Hello {employee_name}, your {leave_type} request could not be approved. Please contact HR.'],
 ['Document Expiry Reminder','Hello {employee_name}, your {document_type} expires on {expiry_date}. Please renew it soon.'],
 ['Payslip Generated','Hello {employee_name}, your payslip for {month} {year} is ready in {app_name}.'],
 ['Task Assigned','Hello {employee_name}, a new task "{task_title}" is due on {due_date}.'],
 ['Expense Update','Hello {employee_name}, your expense claim of {amount} is {status}.'],
];
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 if(post('action')==='company'){
  $allowed=['name','email','phone','address','city','country','website','trn','currency','timezone','smtp_host','smtp_port','smtp_encryption','smtp_username','smtp_from_email','smtp_from_name','smtp_enabled'];
  $sets=[];$vals=[];
  foreach($allowed as $f){if(in_array($f,$cols,true)){$sets[]="`$f`=?";$vals[]=post($f);}}
  if(post('smtp_password')!=='' && in_array('smtp_password',$cols,true)){$sets[]='`smtp_password`=?';$vals[]=post('smtp_password');}
  if($sets){$vals[]=$company['id'];x("UPDATE companies SET ".implode(',',$sets)." WHERE id=?",$vals);}
  $tz=post('timezone'); if(isValidTimezone($tz)){ setSetting('timezone',$tz); date_default_timezone_set($tz); }
  flash('success','Company settings saved. Timezone: '.appTimezone().' ('.date('D, d M Y h:i A').').');logActivity('settings_update','Company/SMTP settings updated');
 }

 if(post('action')==='branding'){
  $appName=mb_substr(trim((string)post('brand_app_name')),0,60)?:'ABE HRMS';
  $companyName=mb_substr(trim((string)post('brand_company_name')),0,120)?:'AL BADER EXCHANGE';
  $tagline=mb_substr(trim((string)post('brand_tagline')),0,120)?:$companyName;
  setSetting('brand_app_name',$appName); setSetting('brand_company_name',$companyName); setSetting('brand_tagline',$tagline);
  foreach(['brand_primary'=>'#4f46e5','brand_accent'=>'#14b8a6','brand_sidebar'=>'#141138'] as $k=>$def)
      setSetting($k,brandHex(post($k),$def));
  $msg='Branding saved — logo, name and colours updated everywhere.';
  // Remove logo
  if(post('remove_logo')==='1'){
      $old=brand(); if($old['logo_file']!=='' && is_file($old['logo_file'])) @unlink($old['logo_file']);
      setSetting('brand_logo',''); $msg='Logo removed — initials mark will show everywhere.';
  }
  // Logo upload: image only, max 2 MB, stored in uploads/logos/
  if(!empty($_FILES['logo']) && ($_FILES['logo']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
      $f=$_FILES['logo'];
      $types=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp','image/gif'=>'gif'];
      $info=($f['error']===UPLOAD_ERR_OK)?@getimagesize($f['tmp_name']):false;
      if($f['error']!==UPLOAD_ERR_OK) $msg='Logo upload failed (error '.$f['error'].'). Other branding saved.';
      elseif((int)$f['size']>2*1024*1024) $msg='Logo too large — max 2 MB. Other branding saved.';
      elseif(!$info || !isset($types[$info['mime']])) $msg='Logo must be a PNG, JPG, WEBP or GIF image. Other branding saved.';
      else{
          $name='logo-'.date('YmdHis').'-'.bin2hex(random_bytes(4)).'.'.$types[$info['mime']];
          $dest=uploadDir('logos').$name;
          if(@move_uploaded_file($f['tmp_name'],$dest)){
              $old=brand(); if($old['logo_file']!=='' && is_file($old['logo_file'])) @unlink($old['logo_file']);
              setSetting('brand_logo','uploads/logos/'.$name);
              $msg='Logo uploaded — now showing in sidebar, topbar, login, dashboard, payslip, reports, emails and app icon.';
          } else $msg='Logo could not be saved (uploads/logos not writable). Other branding saved.';
      }
  }
  // Mirror to companies columns when they exist
  if(!empty($company['id'])){ try{ updateDynamic('companies',(int)$company['id'],[
      'name'=>$companyName,'tagline'=>$tagline,'logo'=>getSetting('brand_logo',''),'logo_path'=>getSetting('brand_logo',''),
      'brand_primary'=>getSetting('brand_primary'),'brand_accent'=>getSetting('brand_accent'),'brand_sidebar'=>getSetting('brand_sidebar')]); }catch(Throwable $e){} }
  flash('success',$msg); logActivity('branding_update','Branding updated: '.$appName.' / '.$companyName);
 }
 if(post('action')==='uae_defaults'){
  foreach(uaeDefaults() as $key=>$def){ $v=post('uae_'.$key); if($v!=='' && is_numeric($v) && (float)$v>=0) setSetting('uae_'.$key,(string)clampUaeRule($key,(float)$v)); }
  flash('success','UAE Labour Law defaults saved.'); logActivity('uae_rules_update','UAE defaults updated from Settings');
 }
 if(post('action')==='test_email'){
  $to=post('test_to'); $sent=false;
  if(filter_var($to,FILTER_VALIDATE_EMAIL)){ require_once __DIR__.'/inc/payslip_auto.php';
   [$sent]=sendHrmsEmail($to,brand()['app_name'].' test email','This is a test email from '.brand()['app_name'].' ('.brand()['company_name'].'). Logo, name and colours in this email header come from Settings → Branding.'); }
  flash($sent?'success':'warning',$sent?'Test email sent.':'Test email could not be sent by this hosting. Check SMTP settings.');
 }
 redirect('settings.php');}
$currentTz=appTimezone();
layout_start('Company Settings','settings.php','Company profile, timezone, SMTP email and notification templates');
function cv($c,$k){return e($c[$k]??'');}
?>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="company">
<section class="card"><div class="section-title"><h2>Company Information</h2></div><div class="form-grid">
<?php foreach(['name'=>'Company name','email'=>'Email','phone'=>'Phone','address'=>'Address','city'=>'City','country'=>'Country','website'=>'Website','trn'=>'TRN','currency'=>'Currency'] as $k=>$label):?>
<div class="field"><label><?=$label?></label><input name="<?=$k?>" value="<?=cv($company,$k)?>"></div><?php endforeach;?>
<div class="field"><label>Timezone (date &amp; time)</label><select name="timezone"><?php foreach(timezoneOptions() as $tzv=>$tzl):?><option value="<?=e($tzv)?>" <?=$tzv===$currentTz?'selected':''?>><?=e($tzl)?></option><?php endforeach;?></select><small class="muted">Current: <?=e($currentTz)?> · <?=e(date('D, d M Y h:i:s A'))?> · <?=e(greeting())?></small></div>
</div></section>
<section class="card"><div class="section-title"><h2>Email / SMTP Settings</h2></div><div class="form-grid">
<?php foreach(['smtp_host'=>'SMTP host','smtp_port'=>'SMTP port','smtp_encryption'=>'Encryption (tls/ssl)','smtp_username'=>'SMTP username','smtp_from_email'=>'From email','smtp_from_name'=>'From name'] as $k=>$label):?>
<div class="field"><label><?=$label?></label><input name="<?=$k?>" value="<?=cv($company,$k)?>"></div><?php endforeach;?>
<div class="field"><label>SMTP password</label><input type="password" name="smtp_password" placeholder="Leave blank to keep current" autocomplete="new-password"></div>
<div class="field"><label>Email notifications</label><select name="smtp_enabled"><option value="1" <?=!empty($company['smtp_enabled'])?'selected':''?>>Enabled</option><option value="0" <?=empty($company['smtp_enabled'])?'selected':''?>>Disabled</option></select></div>
</div><button class="btn btn-primary" type="submit">Save Settings</button></form>
<form method="post" class="mt"><?=csrfField()?><input type="hidden" name="action" value="test_email"><div class="toolbar" style="margin:0">
<div class="field"><label>Send test email to</label><input type="email" name="test_to" required placeholder="you@company.com"></div>
<button class="btn btn-outline" type="submit">Send Test Email</button></div></form></section>

<section class="card"><div class="section-title"><h2>Branding — Logo, Name &amp; Colours</h2></div>
<p class="muted">The logo / name / colours you set here will appear <strong>everywhere</strong>: sidebar, topbar, login page, dashboard, payslip print, reports / lifecycle / EOS print, email header, mobile app icon and browser favicon.</p>
<form method="post" enctype="multipart/form-data"><?=csrfField()?><input type="hidden" name="action" value="branding">
<div class="flex" style="align-items:center;gap:16px;margin-bottom:16px"><?=brandMark('brand-mark hero-logo')?>
<span><strong><?=e(brand()['app_name'])?></strong><br><small class="muted"><?=e(brand()['tagline'])?> · <?=brand()['logo_url']!==''?'Logo uploaded':'No logo — initials mark showing'?></small></span></div>
<div class="form-grid">
<div class="field"><label>App name</label><input name="brand_app_name" maxlength="60" value="<?=e(brand()['app_name'])?>" placeholder="ABE HRMS"></div>
<div class="field"><label>Company name</label><input name="brand_company_name" maxlength="120" value="<?=e(brand()['company_name'])?>" placeholder="AL BADER EXCHANGE"></div>
<div class="field"><label>Tagline</label><input name="brand_tagline" maxlength="120" value="<?=e(brand()['tagline'])?>" placeholder="AL BADER EXCHANGE"></div>
<div class="field"><label>Company logo (PNG/JPG/WEBP/GIF, max 2 MB)</label><input type="file" name="logo" accept="image/png,image/jpeg,image/webp,image/gif"></div>
<div class="field"><label>Primary colour</label><input type="color" name="brand_primary" value="<?=e(brand()['primary'])?>"></div>
<div class="field"><label>Accent colour</label><input type="color" name="brand_accent" value="<?=e(brand()['accent'])?>"></div>
<div class="field"><label>Sidebar colour</label><input type="color" name="brand_sidebar" value="<?=e(brand()['sidebar'])?>"></div>
<?php if(brand()['logo_url']!==''):?><div class="field"><label>Remove logo</label><label class="small"><input type="checkbox" name="remove_logo" value="1"> Remove current logo (initials mark wapas)</label></div><?php endif;?>
</div>
<button class="btn btn-primary" type="submit">Save Branding</button></form></section>
<section class="card"><div class="section-title"><h2>Email Templates & Notifications</h2></div>
<p class="muted">Notification structure for HR events. Placeholders are replaced with employee and event details when emails are sent.</p>
<?php foreach($templates as [$name,$body]):?><div class="list-row"><span class="grow"><strong><?=e($name)?></strong><br><small class="muted"><?=e($body)?></small></span><?=badge('Ready','green')?></div><?php endforeach;?>
</section>
<section class="card"><div class="section-title"><h2>UAE Labour Law Defaults (MoHRE / FDL 33/2021)</h2></div>
<p class="muted">Statutory defaults used by leave allocation, UAE Rules and the EOS calculator. Full rules and calculators: <a href="uae_rules.php">UAE Labour Law</a> · <a href="eos.php">EOS Calculator</a> · <a href="leave.php">Leave Types</a>.</p>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="uae_defaults"><div class="form-grid">
<?php $uaeLabels=['annual_leave_days'=>'Annual leave days/year','sick_leave_days'=>'Sick leave days/year','maternity_leave_days'=>'Maternity days','parental_leave_days'=>'Parental working days','bereavement_spouse_days'=>'Bereavement (spouse)','bereavement_family_days'=>'Bereavement (family)','probation_max_months'=>'Probation max months','notice_min_days'=>'Notice min days','notice_max_days'=>'Notice max days','work_hours_per_day'=>'Work hours/day','work_hours_per_week'=>'Work hours/week','ramadan_reduction_hours'=>'Ramadan reduction hrs','overtime_normal_pct'=>'Overtime normal %','overtime_night_pct'=>'Overtime night/holiday %','eos_days_first5'=>'EOS days/yr first 5 yrs','eos_days_after5'=>'EOS days/yr after 5 yrs','final_dues_days'=>'Final dues within days','doc_expiry_alert_days'=>'Doc expiry alert days'];
foreach($uaeLabels as $key=>$label):?>
<div class="field"><label><?=e($label)?></label><input type="number" step="any" min="0" name="uae_<?=e($key)?>" value="<?=e(uaeRule($key))?>"></div>
<?php endforeach;?>
</div><button class="btn btn-primary" type="submit">Save UAE Defaults</button></form></section>
<section class="card"><div class="section-title"><h2>System</h2></div><div class="flex">
<a class="btn btn-outline" href="audit_logs.php">Audit / Activity Logs</a><a class="btn btn-outline" href="setup.php">Run v2 Setup / Migration</a>
<a class="btn btn-outline" href="biometric.php">Biometric Integration</a><a class="btn btn-outline" href="backup.php">Backup</a></div></section>
<?php layout_end(); ?>
