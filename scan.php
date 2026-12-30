<?php
require_once __DIR__.'/inc/compliance.php'; requireLogin(); ensureComplianceTables();
$staff=isStaff();
$targetId=$staff?(int)(post('employee_id')?:get('employee_id')):uid();
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 try{
  if(!$targetId) throw new RuntimeException('Please select an employee.');
  $emp=q1("SELECT * FROM users WHERE id=?",[$targetId]);
  if(!$emp) throw new RuntimeException('Employee not found.');
  $path=saveUpload('scan','documents',['jpg','jpeg','png','webp','pdf'],10);
  if(!$path) throw new RuntimeException('Please take a photo / choose a scanned file.');
  $typeId=(int)post('document_type_id');
  $type=$typeId?q1("SELECT * FROM document_types WHERE id=?",[$typeId]):null;
  $exp=post('expiry_date')?:null;
  $st='valid'; if($exp){$d=(strtotime($exp)-strtotime(date('Y-m-d')))/86400; $st=$d<0?'expired':($d<=30?'expiring_soon':'valid');}
  $docNo=trim((string)post('document_number'));
  insertDynamic('employee_documents',['user_id'=>$targetId,'employee_id'=>$targetId,'document_type_id'=>$typeId?:null,
    'file_path'=>$path,'issue_date'=>post('issue_date')?:null,'expiry_date'=>$exp,'status'=>$st,
    'notes'=>trim(($type['name']??'Scanned document').($docNo?' · No. '.$docNo:'').(post('notes')?' · '.post('notes'):''))]);
  // Keep the employee record in sync when a number/expiry was confirmed.
  $tn=strtolower((string)($type['name']??''));
  $sync=[];
  if(str_contains($tn,'passport')){ if($docNo)$sync['passport_no']=$docNo; if($exp)$sync['passport_expiry']=$exp; }
  elseif(str_contains($tn,'visa')){ if($docNo)$sync['visa_no']=$docNo; if($exp)$sync['visa_expiry']=$exp; }
  elseif(str_contains($tn,'emirates')){ if($docNo)$sync['emirates_id']=$docNo; }
  elseif(str_contains($tn,'labour')||str_contains($tn,'labor')){ if($docNo)$sync['labour_card_no']=$docNo; if($exp)$sync['labour_card_expiry']=$exp; }
  elseif(str_contains($tn,'photo')){ setProfilePhoto($targetId,$path); }
  elseif(str_contains($tn,'iban')||str_contains($tn,'bank')){ if($docNo)$sync['iban']=$docNo; }
  if($sync) updateDynamic('users',$targetId,$sync);
  logActivity('document_scan','Scanned '.($type['name']??'document').' for employee #'.$targetId);
  flash('success','Document scanned & saved for '.($emp['name']??'employee').'. Compliance updated.');
 }catch(Throwable $e){ flash('error',$e->getMessage()); }
 redirect('scan.php'.($staff&&$targetId?'?employee_id='.$targetId:''));
}
$recent=q("SELECT d.*,u.name,t.name AS type_name FROM employee_documents d JOIN users u ON u.id=d.user_id
  LEFT JOIN document_types t ON t.id=d.document_type_id WHERE ".($staff?'1=1':'d.user_id='.uid())."
  ORDER BY d.id DESC LIMIT 15");
layout_start('Scan Documents','scan.php','Camera scan / upload employee documents — passport, visa, Emirates ID, labour card, contract');
?>
<section class="card"><div class="section-title"><h2>Scan / Upload Document</h2></div>
<form method="post" enctype="multipart/form-data"><?=csrfField()?><div class="form-grid">
<?php if($staff):?><div class="field"><label>Employee</label><select name="employee_id" required><?=empOptions($targetId?:null)?></select></div><?php endif;?>
<div class="field"><label>Document type</label><select name="document_type_id" id="docType" required><?=docTypeOptions()?></select></div>
<div class="field"><label>Scan with camera / choose file</label>
<input type="file" name="scan" id="scanInput" accept="image/*,.pdf" capture="environment" required>
<small class="muted">The camera will open on mobile. PDF also works (max 10MB).</small></div>
<div class="field"><label>Preview</label><div id="scanPreview" class="muted" style="border:1px dashed var(--border-strong);border-radius:12px;padding:14px;text-align:center">No scan selected yet</div></div>
<div class="field"><label>Document number (confirm from scan)</label><input name="document_number" placeholder="e.g. passport / visa / Emirates ID number" data-ocr="document_number"></div>
<div class="field"><label>Issue date</label><input type="date" name="issue_date" data-ocr="issue_date"></div>
<div class="field"><label>Expiry date</label><input type="date" name="expiry_date" data-ocr="expiry_date"></div>
<div class="field"><label>Notes</label><input name="notes" placeholder="Optional"></div>
</div>
<p class="muted" style="margin:6px 0 14px">OCR-ready: fields above are marked for auto-fill when an OCR service is connected. For now, check the scanned number/expiry and confirm — on save, the employee record and compliance % will update.</p>
<button class="btn btn-primary" type="submit">Save Scanned Document</button>
<?php if($staff):?><a class="btn btn-outline" href="compliance.php">View Compliance</a><?php endif;?>
</form></section>
<section class="card"><div class="section-title"><h2>Recent Scans</h2></div>
<?php if(!$recent) echo emptyState('No documents scanned yet'); foreach($recent as $r):?>
<div class="list-row"><span class="grow"><strong><?=e(($r['type_name']??null)?:'Document')?></strong> · <?=nt($r['name']??null)?>
<br><small class="muted">Expiry <?=dFmt($r['expiry_date']??null)?> · <?=e($r['notes']??'')?></small></span>
<?=expiryBadge($r['expiry_date']??null)?>
<a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="download.php?id=<?=(int)$r['id']?>">Open</a></div>
<?php endforeach;?></section>
<script>
document.getElementById('scanInput').addEventListener('change',function(){
  var f=this.files[0],box=document.getElementById('scanPreview'); if(!f)return;
  if(f.type.indexOf('image/')===0){var img=document.createElement('img');img.style.maxWidth='100%';img.style.maxHeight='260px';img.style.borderRadius='10px';img.src=URL.createObjectURL(f);box.innerHTML='';box.appendChild(img);}
  else box.textContent=f.name+' ('+Math.round(f.size/1024)+' KB)';
});
</script>
<?php layout_end(); ?>
