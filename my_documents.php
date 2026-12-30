<?php
require_once __DIR__.'/inc/crud.php'; requireLogin();
$u=currentUser();
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 try{
  if(empty($_FILES['document'])||$_FILES['document']['error']!==UPLOAD_ERR_OK)throw new RuntimeException('Please choose a file.');
  $f=$_FILES['document']; if($f['size']>5*1024*1024)throw new RuntimeException('File must be 5MB or smaller.');
  $ext=strtolower(pathinfo($f['name'],PATHINFO_EXTENSION));
  if(!in_array($ext,['pdf','jpg','jpeg','png'],true)||!in_array(mime_content_type($f['tmp_name']),['application/pdf','image/jpeg','image/png'],true))throw new RuntimeException('Only PDF, JPG and PNG allowed.');
  $dir=uploadDir('documents');
  $name=bin2hex(random_bytes(16)).'.'.$ext; move_uploaded_file($f['tmp_name'],$dir.$name);
  $exp=post('expiry_date')?:null;$st='valid';if($exp){$d=(strtotime($exp)-strtotime(date('Y-m-d')))/86400;$st=$d<0?'expired':($d<=30?'expiring_soon':'valid');}
  insertRow('employee_documents',['user_id'=>uid(),'document_type_id'=>(int)post('document_type_id'),'file_path'=>'uploads/documents/'.$name,'issue_date'=>post('issue_date')?:null,'expiry_date'=>$exp,'status'=>$st,'notes'=>post('notes')]);
  flash('success','Document uploaded.');
 }catch(Throwable $e){flash('error',$e->getMessage());}
 redirect('my_documents.php');}
$types=q("SELECT * FROM document_types ORDER BY name");
$rows=q("SELECT d.*,t.name type_name FROM employee_documents d LEFT JOIN document_types t ON t.id=d.document_type_id WHERE d.user_id=? ORDER BY d.expiry_date",[uid()]);
layout_start('My Documents','my_documents.php','Your UAE documents and expiry status');
?>
<section class="grid grid-3 mb">
<div class="kpi"><div class="kpi-label">Passport</div><div class="kpi-value" style="font-size:18px;padding-top:9px"><?=expiryBadge($u['passport_expiry']??null)?></div><div class="kpi-sub"><?=dFmt($u['passport_expiry']??null)?></div></div>
<div class="kpi"><div class="kpi-label">Visa</div><div class="kpi-value" style="font-size:18px;padding-top:9px"><?=expiryBadge($u['visa_expiry']??null)?></div><div class="kpi-sub"><?=dFmt($u['visa_expiry']??null)?></div></div>
<div class="kpi"><div class="kpi-label">Labour Card</div><div class="kpi-value" style="font-size:18px;padding-top:9px"><?=expiryBadge($u['labour_card_expiry']??null)?></div><div class="kpi-sub"><?=dFmt($u['labour_card_expiry']??null)?></div></div></section>
<section class="card"><div class="section-title"><h2>Upload Document</h2></div>
<form method="post" enctype="multipart/form-data"><?=csrfField()?><div class="form-grid-3">
<div class="field"><label>Type</label><select name="document_type_id" required><option value="">Select type</option><?php foreach($types as $t):?><option value="<?=(int)$t['id']?>"><?=e($t['name']??null)?></option><?php endforeach;?></select></div>
<div class="field"><label>File (PDF/JPG/PNG, 5MB)</label><input type="file" name="document" accept=".pdf,.jpg,.jpeg,.png" required></div>
<div class="field"><label>Expiry date</label><input type="date" name="expiry_date"></div>
<div class="field"><label>Issue date</label><input type="date" name="issue_date"></div>
<div class="field"><label>Notes</label><input name="notes"></div></div>
<button class="btn btn-primary" type="submit">Upload</button></form></section>
<section class="card"><div class="section-title"><h2>My Uploaded Documents</h2></div>
<?php if(!$rows)echo emptyState('No documents uploaded');foreach($rows as $r):?><div class="list-row"><span class="grow"><strong><?=e(($r['type_name']??null)?:'Document')?></strong><br><small class="muted">Expiry <?=dFmt($r['expiry_date']??null)?></small></span><?=expiryBadge($r['expiry_date']??null)?><a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="download.php?id=<?=(int)$r['id']?>">Open</a> <a class="btn btn-outline btn-sm" href="download.php?id=<?=(int)$r['id']?>&amp;dl=1">Download</a></div><?php endforeach;?></section>
<?php layout_end(); ?>
