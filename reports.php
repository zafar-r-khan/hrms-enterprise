<?php
require_once __DIR__.'/inc/layout.php'; require_once __DIR__.'/inc/mohre.php'; requireStaff(); ensureMohreTables();
if(get('export')==='employees'){
 header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename=employees.csv');
 $out=fopen('php://output','w'); fputcsv($out,['Employee ID','Name','Email','Phone','Department','Designation','Branch','Status','Joining Date','Salary','IBAN']);
 foreach(q("SELECT u.*,b.name branch_name FROM users u LEFT JOIN branches b ON b.id=u.branch_id WHERE u.role='employee' ORDER BY u.name") as $r)
  fputcsv($out,array_map('csvSafe',[$r['employee_id']??'',$r['name']??'',$r['email']??'',$r['phone']??'',$r['department']??'',$r['designation']??'',$r['branch_name']??'',$r['status']??'',($r['join_date']??null)?:($r['joining_date']??''),($r['salary']??null)?:($r['basic_salary']??''),$r['iban']??'']));
 fclose($out); exit;
}

// Generic CSV exports for Reports Hub (schema-adaptive, staff only above)
$exp=(string)get('export');
if($exp!=='' && $exp!=='employees'){
 $defs=[
  'attendance'=>['attendance.csv',"SELECT a.*,u.name employee_name FROM attendance a LEFT JOIN users u ON u.id=a.".attOwnerCol()." ORDER BY a.id DESC LIMIT 5000"],
  'leave'=>['leave.csv',"SELECT l.*,u.name employee_name FROM leave_requests l LEFT JOIN users u ON u.id=l.employee_id ORDER BY l.id DESC LIMIT 5000"],
  'payroll'=>['payroll.csv',"SELECT p.*,u.name employee_name FROM processed_salary p LEFT JOIN users u ON u.id=p.employee_id ORDER BY p.id DESC LIMIT 5000"],
  'expiry'=>['expiry.csv',"SELECT name,department,passport_expiry,visa_expiry,labour_card_expiry FROM users WHERE role='employee' ORDER BY name"],
  'compliance'=>['compliance.csv',"SELECT name,department,email,passport_no,visa_no,emirates_id,labour_card_no,iban FROM users WHERE role='employee' ORDER BY name"],
  'training'=>['training.csv',"SELECT * FROM training_programs ORDER BY id DESC LIMIT 5000"],
  'recruitment'=>['recruitment.csv',"SELECT * FROM job_applications ORDER BY id DESC LIMIT 5000"],
  'activity'=>['activity.csv',"SELECT * FROM activity_logs ORDER BY id DESC LIMIT 5000"],
  'emiratisation'=>['emiratisation.csv',"SELECT name,department,designation,nationality FROM users WHERE role='employee' AND status='active' ORDER BY nationality,name"],
  'final_dues'=>['final-dues.csv',"SELECT f.*,u.name employee_name FROM v2_final_dues f LEFT JOIN users u ON u.id=f.employee_id ORDER BY f.due_date LIMIT 5000"],
  'safety'=>['safety.csv',"SELECT s.*,u.name employee_name FROM v2_safety_incidents s LEFT JOIN users u ON u.id=s.employee_id ORDER BY s.incident_date DESC LIMIT 5000"],
  'disciplinary'=>['disciplinary.csv',"SELECT d.*,u.name employee_name FROM v2_disciplinary d LEFT JOIN users u ON u.id=d.employee_id ORDER BY d.created_at DESC LIMIT 5000"],
 ];
 if(isset($defs[$exp])){
  [$fn,$sql]=$defs[$exp]; $rows=[]; try{$rows=q($sql);}catch(Throwable $e){}
  header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename='.$fn);
  $out=fopen('php://output','w');
  if($rows){ fputcsv($out,array_keys($rows[0])); foreach($rows as $r) fputcsv($out,array_map('csvSafe',$r)); }
  else fputcsv($out,['No data']);
  fclose($out); exit;
 }
}

// Same single headcount definition as the dashboard (active employees only).
$total=activeEmployeeCount();
$depts=q("SELECT COALESCE(NULLIF(department,''),'Unassigned') AS dept_name,COUNT(*) c FROM users WHERE ".activeEmployeeWhere()." GROUP BY COALESCE(NULLIF(department,''),'Unassigned') ORDER BY c DESC");
$branches=q("SELECT b.name,COUNT(u.id) c FROM branches b LEFT JOIN users u ON u.branch_id=b.id AND ".activeEmployeeWhere('u')." GROUP BY b.id,b.name ORDER BY c DESC");
$leave=q("SELECT status,COUNT(*) c FROM leave_requests GROUP BY status");
$att=q("SELECT status,COUNT(*) c FROM attendance WHERE `".attDateCol()."`>=DATE_SUB(CURDATE(),INTERVAL 30 DAY) GROUP BY status");
layout_start('Reports Hub','reports.php','Workforce, attendance and leave insights');
pageActions('<button class="btn btn-outline" type="button" onclick="window.print()">Print Report</button><a class="btn btn-primary" href="?export=employees">Export Employees CSV</a>');
?>
<section class="card"><div class="section-title"><h2>Reports Hub — All Reports in One Place</h2></div>
<div class="grid grid-3">
<?php $hub=[['Employees','employees.php','employees'],['Attendance','attendance.php','attendance'],['Leave','leave.php','leave'],['Payroll & WPS','payroll.php','payroll'],['Compliance','compliance.php','compliance'],['Document Expiry','expiry.php','expiry'],['Training & Exams','training_exams.php','training'],['Recruitment','recruitment.php','recruitment'],['Activity / Audit Logs','audit_logs.php','activity'],['Emiratisation / Nafis','emiratisation.php','emiratisation'],['Final Dues','final_dues.php','final_dues'],['Health & Safety','safety.php','safety'],['Disciplinary','disciplinary.php','disciplinary']];
foreach($hub as [$label,$url,$key]):?>
<div class="card"><h3><?=e($label)?></h3><div class="flex"><a class="btn btn-primary btn-sm" href="<?=e($url)?>">Open</a><a class="btn btn-outline btn-sm" href="?export=<?=e($key)?>">Export CSV</a><button class="btn btn-outline btn-sm" type="button" onclick="window.print()">Print</button></div></div>
<?php endforeach;?>
</div></section>
<section class="grid grid-2">
<div class="card"><div class="section-title"><h2>Employees by Department</h2></div>
<?php foreach($depts as $d):$pct=$total?round($d['c']/$total*100,1):0;?><div class="bar-row"><div class="bar-head"><span><?=nt($d['dept_name']??null)?></span><strong><?=e($d['c']??null)?> · <?=number_format($pct,1)?>%</strong></div><div class="bar-track"><div class="bar-fill" style="width:<?=max($pct,1)?>%"></div></div></div><?php endforeach;?></div>
<div class="card"><div class="section-title"><h2>Employees by Branch</h2></div>
<?php foreach($branches as $b):$pct=$total?round($b['c']/$total*100,1):0;?><div class="bar-row"><div class="bar-head"><span><?=nt($b['name']??null)?></span><strong><?=e($b['c']??null)?> · <?=number_format($pct,1)?>%</strong></div><div class="bar-track"><div class="bar-fill" style="width:<?=max($pct,1)?>%"></div></div></div><?php endforeach;?></div>
</section>
<section class="grid grid-2">
<div class="card"><div class="section-title"><h2>Leave Requests by Status</h2></div>
<?php if(!$leave)echo emptyState('No leave data yet');foreach($leave as $r):?><div class="list-row"><span class="grow"><?=statusBadge($r['status']??null)?></span><strong><?=e($r['c']??null)?></strong></div><?php endforeach;?></div>
<div class="card"><div class="section-title"><h2>Attendance Last 30 Days</h2></div>
<?php if(!$att)echo emptyState('No attendance data yet');foreach($att as $r):?><div class="list-row"><span class="grow"><?=statusBadge($r['status']??null)?></span><strong><?=e($r['c']??null)?></strong></div><?php endforeach;?></div>
</section>
<section class="card"><div class="section-title"><h2>Quick Reports</h2></div><div class="flex">
<a class="btn btn-outline" href="expiry.php">Document Expiry Report</a><a class="btn btn-outline" href="payroll.php">Payroll & WPS Report</a>
<a class="btn btn-outline" href="attendance.php">Attendance Report</a><a class="btn btn-outline" href="leave.php">Leave Report</a>
<a class="btn btn-outline" href="audit_logs.php">Audit Log</a></div></section>
<?php layout_end(); ?>
