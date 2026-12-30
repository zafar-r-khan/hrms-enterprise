<?php
require_once __DIR__.'/inc/layout.php'; requireAdmin();
ensureV2Tables(); require_once __DIR__.'/inc/mohre.php'; ensureMohreTables(); require_once __DIR__.'/inc/portal.php'; ensurePortalTables();
$extra=[
 "CREATE TABLE IF NOT EXISTS v2_grievances (id INT AUTO_INCREMENT PRIMARY KEY, company_id INT NULL, user_id INT NOT NULL, category VARCHAR(80) DEFAULT 'General', subject VARCHAR(200) NOT NULL, description TEXT NULL, priority VARCHAR(20) DEFAULT 'medium', status VARCHAR(30) DEFAULT 'open', assigned_to INT NULL, resolution TEXT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)",
 "CREATE TABLE IF NOT EXISTS v2_email_templates (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, subject VARCHAR(200) NULL, body TEXT NULL, is_active TINYINT DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
];
foreach($extra as $sql){try{db()->exec($sql);}catch(Throwable $e){}}
// MoHRE audit fields on users (added only if missing; data preserved)
foreach(['nationality VARCHAR(80) NULL','contract_type VARCHAR(40) NULL','contract_start_date DATE NULL',
 'contract_end_date DATE NULL','notice_days INT NULL','probation_months INT NULL',
 'health_insurance_no VARCHAR(80) NULL','health_insurance_expiry DATE NULL','work_permit_no VARCHAR(80) NULL'] as $colDef){
  $col=strtok($colDef,' ');
  if(!hasCol('users',$col)){ try{db()->exec("ALTER TABLE users ADD COLUMN $colDef");}catch(Throwable $e){} }
}
$tables=['v2_holidays','v2_tasks','v2_expenses','v2_loans','v2_grievances','v2_email_templates','v2_settings','users','departments','branches','attendance','leave_requests','employee_documents','biometric_devices','biometric_punches','v2_salary_history','v2_deductions','v2_transfers','v2_clearance','asset_assignments','company_assets','v2_payslip_runs','v2_email_queue','processed_salary','payslips','v2_onboarding','job_postings','job_applications','training_programs','training_enrollments','v2_training_materials','v2_exams','v2_exam_questions','v2_exam_attempts','v2_training_attendance','v2_broadcasts','v2_broadcast_reads','v2_assessments','v2_assessment_questions','v2_assessment_invites','v2_interviews','v2_disciplinary','v2_safety_incidents','v2_final_dues','v2_privacy_consents'];
layout_start('v2 Setup / Migration','settings.php','Creates new module tables only if missing. Existing data is preserved.');
?>
<section class="card"><div class="section-title"><h2>Setup Complete</h2></div>
<p class="muted">New tables are created with IF NOT EXISTS. No existing employee data was changed or deleted.</p>
<?php foreach($tables as $t):?><div class="list-row"><span class="grow"><strong><?=e($t)?></strong></span><?=tableExists($t)?badge('Ready','green'):badge('Missing','red')?></div><?php endforeach;?>
<a class="btn btn-primary mt" href="dashboard.php">Go to Dashboard</a></section>
<?php layout_end(); ?>
