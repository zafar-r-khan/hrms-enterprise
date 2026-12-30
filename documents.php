<?php
require_once __DIR__.'/inc/crud.php'; requireStaff();
function handleUpload(string $field): ?string {
 if(empty($_FILES[$field])||$_FILES[$field]['error']===UPLOAD_ERR_NO_FILE) return null;
 $f=$_FILES[$field]; if($f['error']!==UPLOAD_ERR_OK) throw new RuntimeException('Upload failed.');
 if($f['size']>5*1024*1024) throw new RuntimeException('File must be 5MB or smaller.');
 $ext=strtolower(pathinfo($f['name'],PATHINFO_EXTENSION));
 if(!in_array($ext,['pdf','jpg','jpeg','png'],true)) throw new RuntimeException('Only PDF, JPG and PNG files are allowed.');
 $mime=mime_content_type($f['tmp_name']);
 if(!in_array($mime,['application/pdf','image/jpeg','image/png'],true)) throw new RuntimeException('Invalid file type.');
 $dir=uploadDir('documents');
 $name=bin2hex(random_bytes(16)).'.'.$ext;
 if(!move_uploaded_file($f['tmp_name'],$dir.$name)) throw new RuntimeException('Could not save uploaded file.');
 return 'uploads/documents/'.$name;
}
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 if(post('action')==='delete_document' && isAdmin()){
  $doc=q1("SELECT * FROM employee_documents WHERE id=?",[(int)post('id')]);
  if($doc){
   $rel=ltrim(str_replace('\\','/',(string)($doc['file_path']??'')),'/');
   while(str_starts_with($rel,'../')) $rel=substr($rel,3);
   foreach([webRootDir(),APP_ROOT_DIR] as $root){ $f=realpath($root.'/'.$rel); $rr=realpath($root);
     if($f&&$rr&&str_starts_with($f,$rr.DIRECTORY_SEPARATOR)&&is_file($f)){ @unlink($f); break; } }
   x("DELETE FROM employee_documents WHERE id=?",[(int)$doc['id']]);
   logActivity('document_delete','Document #'.(int)$doc['id'].' deleted');
   flash('success','Document deleted.');
  } else flash('error','Document not found.');
  redirect('documents.php');
 }
 try{$path=handleUpload('document'); if(!$path) throw new RuntimeException('Please choose a file.');
  $exp=post('expiry_date')?:null; $st='valid'; if($exp){$d=(strtotime($exp)-strtotime(date('Y-m-d')))/86400; $st=$d<0?'expired':($d<=30?'expiring_soon':'valid');}
  insertRow('employee_documents',['user_id'=>(int)post('user_id'),'document_type_id'=>(int)post('document_type_id'),'file_path'=>$path,'issue_date'=>post('issue_date')?:null,'expiry_date'=>$exp,'status'=>$st,'notes'=>post('notes')]);
  flash('success','Document uploaded successfully.');
 }catch(Throwable $e){flash('error',$e->getMessage());}
 redirect('documents.php');}
$emps=q("SELECT id,name FROM users WHERE role='employee' AND status='active' ORDER BY name");
$types=q("SELECT * FROM document_types ORDER BY name");
$rows=q("SELECT d.*,u.name,t.name type_name FROM employee_documents d JOIN users u ON u.id=d.user_id LEFT JOIN document_types t ON t.id=d.document_type_id ORDER BY d.uploaded_at DESC LIMIT 100");
layout_start('Documents','documents.php','Employee document uploads and expiry tracking');
?>
<section class="card"><div class="section-title"><h2>Upload Employee Document</h2></div>
<form method="post" enctype="multipart/form-data"><?=csrfField()?><div class="form-grid-3">
<div class="field"><label>Employee</label><select name="user_id" required><option value="">Select employee</option><?php foreach($emps as $e2):?><option value="<?=(int)$e2['id']?>"><?=e($e2['name']??null)?></option><?php endforeach;?></select></div>
<div class="field"><label>Document type</label><select name="document_type_id" required><option value="">Select type</option><?php foreach($types as $t):?><option value="<?=(int)$t['id']?>"><?=e($t['name']??null)?></option><?php endforeach;?></select></div>
<div class="field"><label>File (PDF/JPG/PNG, max 5MB)</label><input type="file" name="document" accept=".pdf,.jpg,.jpeg,.png" required></div>
<div class="field"><label>Issue date</label><input type="date" name="issue_date"></div>
<div class="field"><label>Expiry date</label><input type="date" name="expiry_date"></div>
<div class="field"><label>Notes</label><input name="notes"></div></div>
<button class="btn btn-primary" type="submit">Upload Document</button></form></section>
<section class="card"><div class="section-title"><h2>Uploaded Documents</h2></div><div class="table-wrap"><table>
<thead><tr><th>Employee</th><th>Type</th><th>Issue</th><th>Expiry</th><th>Status</th><th></th></tr></thead><tbody>
<?php if(!$rows):?><tr><td colspan="6"><?=emptyState('No documents uploaded yet')?></td></tr><?php endif;?>
<?php foreach($rows as $r):?><tr><td><strong><?=nt($r['name']??null)?></strong></td><td><?=e(($r['type_name']??null)?:'Document')?></td><td><?=dFmt($r['issue_date']??null)?></td><td><?=dFmt($r['expiry_date']??null)?></td><td><?=expiryBadge($r['expiry_date']??null)?></td>
<td class="right" style="white-space:nowrap"><a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="download.php?id=<?=(int)$r['id']?>">Open</a>
<a class="btn btn-outline btn-sm" href="download.php?id=<?=(int)$r['id']?>&amp;dl=1">Download</a>
<?php if(isAdmin()):?><form method="post" style="display:inline"><?=csrfField()?><input type="hidden" name="action" value="delete_document"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><button class="btn btn-outline btn-sm" style="color:var(--red)" type="submit" data-confirm="Delete this document permanently?">Delete</button></form><?php endif;?></td></tr><?php endforeach;?>
</tbody></table></div></section>
<?php layout_end(); ?>
