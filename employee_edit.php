<?php
require_once __DIR__.'/inc/layout.php'; requireAdmin();
$id=(int)get('id'); $u=$id?q1("SELECT * FROM users WHERE id=?",[$id]):[];
if($id && !$u){flash('error','Employee not found.');redirect('employees.php');}
$fields=['name','email','phone','role','status','employee_id','designation','department','branch_id','join_date','date_of_birth','gender','marital_status','address','city','country','emergency_contact_name','emergency_contact_phone','qualification','experience','emirates_id','passport_no','passport_expiry','visa_no','visa_expiry','labour_card_no','labour_card_expiry','salary','basic_salary','allowances','deductions','bank_name','iban','biometric_pin','nationality','contract_type','contract_start_date','contract_end_date','notice_days','probation_months','health_insurance_no','health_insurance_expiry','work_permit_no'];
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrfCheck();
 $data=[]; foreach($fields as $f){ $v=post($f); $data[$f]=($v===''&&in_array($f,['branch_id','join_date','date_of_birth','passport_expiry','visa_expiry','labour_card_expiry','contract_start_date','contract_end_date','health_insurance_expiry'],true))?null:$v; }
 // Whitelist role/status; only super_admin may grant admin/super_admin
 // (hr/admin must not escalate privileges or demote a super_admin).
 $data['role']=in_array($data['role'],['employee','manager','hr','admin','super_admin'],true)?$data['role']:'employee';
 $data['status']=in_array($data['status'],['active','inactive'],true)?$data['status']:'active';
 if(role()!=='super_admin'){
   if(in_array($data['role'],['admin','super_admin'],true)) $data['role']=($u['role']??null)==='super_admin'?'super_admin':'hr';
   if($id && ($u['role']??null)==='super_admin') $data['role']='super_admin';
 }
 if($data['probation_months']!=='') $data['probation_months']=max(0,min(6,(int)$data['probation_months']));
 if($data['notice_days']!=='') $data['notice_days']=max(30,min(90,(int)$data['notice_days']));
 foreach(['salary','basic_salary','allowances','deductions'] as $mf) if($data[$mf]!==''&&(!is_numeric($data[$mf])||(float)$data[$mf]<0)) $data[$mf]=0;
 if(post('password') && strlen(post('password'))<8){flash('error','Password must be at least 8 characters.');}
 elseif(!$data['name']||!$data['email']||!filter_var($data['email'],FILTER_VALIDATE_EMAIL)){flash('error','Valid name and email are required.');}
 else{
  $dup=q1("SELECT id FROM users WHERE email=? AND id<>?",[$data['email'],$id]);
  if($dup) flash('error','That email is already used by another user.');
  else{
   $data['joining_date']=$data['join_date']; $data['company_id']=$_SESSION['company_id']??1;
   $data=array_intersect_key($data,array_flip(writableColumns('users')));
   if($id){
    $sets=implode(',',array_map(fn($f)=>"`$f`=?",array_keys($data)));
    x("UPDATE users SET $sets WHERE id=?",[...array_values($data),$id]);
    if(post('password')) x("UPDATE users SET password=? WHERE id=?",[password_hash(post('password'),PASSWORD_BCRYPT),$id]);
    logActivity('employee_update','Updated employee #'.$id); flash('success','Employee updated successfully.'); redirect('employee.php?id='.$id);
   }else{
    if(!post('password')){flash('error','Password is required for a new employee.');}
    else{$data['password']=password_hash(post('password'),PASSWORD_BCRYPT);
     $cols=implode(',',array_map(fn($f)=>"`$f`",array_keys($data))); $ph=implode(',',array_fill(0,count($data),'?'));
     x("INSERT INTO users($cols) VALUES($ph)",array_values($data)); $new=(int)db()->lastInsertId();
     logActivity('employee_create','Created employee #'.$new); flash('success','Employee created successfully.'); redirect('employee.php?id='.$new);}
   }
  }
 }
 $u=array_merge($u,$_POST);
}
$depts=q("SELECT name FROM departments ORDER BY name"); $branches=q("SELECT id,name FROM branches ORDER BY name");
function val($u,$k){return e($u[$k]??'');}
layout_start($id?'Edit Employee':'Add Employee','employees.php','Personal, job, UAE documents and salary details');
?>
<form method="post"><?=csrfField()?>
<section class="card"><div class="section-title"><h2>Personal Information</h2></div><div class="form-grid">
<div class="field"><label>Full name *</label><input name="name" required value="<?=val($u,'name')?>"></div>
<div class="field"><label>Email *</label><input type="email" name="email" required value="<?=val($u,'email')?>"></div>
<div class="field"><label>Phone</label><input name="phone" value="<?=val($u,'phone')?>"></div>
<div class="field"><label for="empPassword">Password <?= $id?'(leave blank to keep current)':'*'?></label><div class="pw-wrap"><input id="empPassword" type="password" name="password" <?= $id?'':'required'?> autocomplete="new-password" placeholder="<?= $id?'Leave blank to keep current password':'Set employee password'?>"><button type="button" class="pw-toggle" data-pw-toggle="empPassword" aria-label="Show password">Show</button></div></div>
<div class="field"><label>Date of birth</label><input type="date" name="date_of_birth" value="<?=val($u,'date_of_birth')?>"></div>
<div class="field"><label>Gender</label><select name="gender"><option value="">Select</option><?php foreach(['Male','Female','Other'] as $g):?><option <?=($u['gender']??'')===$g?'selected':''?>><?=$g?></option><?php endforeach;?></select></div>
<div class="field"><label>Marital status</label><input name="marital_status" value="<?=val($u,'marital_status')?>"></div>
<div class="field"><label>Qualification</label><input name="qualification" value="<?=val($u,'qualification')?>"></div>
<div class="field"><label>Experience</label><input name="experience" value="<?=val($u,'experience')?>"></div>
<div class="field"><label>Emergency contact name</label><input name="emergency_contact_name" value="<?=val($u,'emergency_contact_name')?>"></div>
<div class="field"><label>Emergency contact phone</label><input name="emergency_contact_phone" value="<?=val($u,'emergency_contact_phone')?>"></div>
<div class="field span2"><label>Address</label><input name="address" value="<?=val($u,'address')?>"></div>
<div class="field"><label>City</label><input name="city" value="<?=val($u,'city')?>"></div>
<div class="field"><label>Nationality</label><input name="nationality" value="<?=val($u,'nationality')?>" placeholder="e.g. UAE, India, Pakistan"></div>
<div class="field"><label>Country</label><input name="country" value="<?=val($u,'country')?>"></div>
</div></section>
<section class="card"><div class="section-title"><h2>Job Details</h2></div><div class="form-grid">
<div class="field"><label>Employee ID</label><input name="employee_id" value="<?=val($u,'employee_id')?>"></div>
<div class="field"><label>Designation</label><input name="designation" value="<?=val($u,'designation')?>"></div>
<div class="field"><label>Department</label><select name="department"><option value="">Select department</option><?php foreach($depts as $d):?><option class="no-translate" translate="no" <?=($u['department']??'')===$d['name']?'selected':''?>><?=e($d['name']??null)?></option><?php endforeach;?></select></div>
<div class="field"><label>Branch</label><select name="branch_id"><option value="">Select branch</option><?php foreach($branches as $b):?><option value="<?=(int)$b['id']?>" <?=((string)($u['branch_id']??'')===(string)$b['id'])?'selected':''?>><?=e($b['name']??null)?></option><?php endforeach;?></select></div>
<div class="field"><label>Joining date</label><input type="date" name="join_date" value="<?=e($u['join_date']??$u['joining_date']??'')?>"></div>
<div class="field"><label>Contract type</label><select name="contract_type"><option value="">Select</option><?php foreach(['Fixed term','Part-time','Temporary','Flexible'] as $ct):?><option <?=($u['contract_type']??'')===$ct?'selected':''?>><?=$ct?></option><?php endforeach;?></select></div>
<div class="field"><label>Contract start date</label><input type="date" name="contract_start_date" value="<?=val($u,'contract_start_date')?>"></div>
<div class="field"><label>Contract end date (max 3 years, renewable)</label><input type="date" name="contract_end_date" value="<?=val($u,'contract_end_date')?>"></div>
<div class="field"><label>Probation (months, max 6)</label><input type="number" min="0" max="6" name="probation_months" value="<?=val($u,'probation_months')?>"></div>
<div class="field"><label>Notice period (days, 30-90)</label><input type="number" min="30" max="90" name="notice_days" value="<?=val($u,'notice_days')?>"></div>
<div class="field"><label>Work permit / labour card no.</label><input name="work_permit_no" value="<?=val($u,'work_permit_no')?>"></div>
<div class="field"><label>Health insurance no.</label><input name="health_insurance_no" value="<?=val($u,'health_insurance_no')?>"></div>
<div class="field"><label>Health insurance expiry</label><input type="date" name="health_insurance_expiry" value="<?=val($u,'health_insurance_expiry')?>"></div>
<div class="field"><label>Role</label><select name="role"><?php foreach(['employee','manager','hr','admin','super_admin'] as $r):?><option value="<?=$r?>" <?=($u['role']??'employee')===$r?'selected':''?>><?=ucwords(str_replace('_',' ',$r))?></option><?php endforeach;?></select></div>
<div class="field"><label>Status</label><select name="status"><?php foreach(['active','inactive'] as $s):?><option <?=($u['status']??'active')===$s?'selected':''?>><?=$s?></option><?php endforeach;?></select></div>
<div class="field"><label>Biometric PIN</label><input name="biometric_pin" value="<?=val($u,'biometric_pin')?>"></div>
</div></section>
<section class="card"><div class="section-title"><h2>UAE Documents</h2></div><div class="form-grid">
<div class="field"><label>Emirates ID</label><input name="emirates_id" value="<?=val($u,'emirates_id')?>"></div>
<div class="field"><label>Passport number</label><input name="passport_no" value="<?=val($u,'passport_no')?>"></div>
<div class="field"><label>Passport expiry</label><input type="date" name="passport_expiry" value="<?=val($u,'passport_expiry')?>"></div>
<div class="field"><label>Visa number</label><input name="visa_no" value="<?=val($u,'visa_no')?>"></div>
<div class="field"><label>Visa expiry</label><input type="date" name="visa_expiry" value="<?=val($u,'visa_expiry')?>"></div>
<div class="field"><label>Labour card number</label><input name="labour_card_no" value="<?=val($u,'labour_card_no')?>"></div>
<div class="field"><label>Labour card expiry</label><input type="date" name="labour_card_expiry" value="<?=val($u,'labour_card_expiry')?>"></div>
</div></section>
<section class="card"><div class="section-title"><h2>Salary & WPS</h2></div><div class="form-grid">
<div class="field"><label>Monthly salary (AED)</label><input type="number" step="0.01" min="0" name="salary" value="<?=val($u,'salary')?>"></div>
<div class="field"><label>Basic salary (AED)</label><input type="number" step="0.01" min="0" name="basic_salary" value="<?=val($u,'basic_salary')?>"></div>
<div class="field"><label>Allowances (AED)</label><input type="number" step="0.01" min="0" name="allowances" value="<?=val($u,'allowances')?>"></div>
<div class="field"><label>Deductions (AED)</label><input type="number" step="0.01" min="0" name="deductions" value="<?=val($u,'deductions')?>"></div>
<div class="field"><label>Bank name</label><input name="bank_name" value="<?=val($u,'bank_name')?>"></div>
<div class="field"><label>IBAN</label><input name="iban" value="<?=val($u,'iban')?>" placeholder="AE..."></div>
</div><div class="flex mt"><button class="btn btn-primary" type="submit"><?=$id?'Save Changes':'Create Employee'?></button><a class="btn btn-outline" href="employees.php">Cancel</a></div></section>
</form>
<?php layout_end(); ?>
