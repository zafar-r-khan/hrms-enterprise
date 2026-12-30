<?php
/** Cron-ready payslip automation endpoint.
 *  Schedule (hosting cron, monthly e.g. 1st 06:00 Asia/Dubai):
 *    curl "https://your-hrms-domain.example/cron_payslip.php?token=YOUR_TOKEN"
 *  Optional: &month=12&year=2026 (default: previous month), &overwrite=1
 *  Token is generated in Payroll → Payslip Automation (stored in v2_settings).
 *  Auto-email runs only if setting payslip_auto_email = 1. */
require_once __DIR__.'/inc/payslip_auto.php';
ensureV2Tables();
header('Content-Type: application/json');
$token=(string)($_REQUEST['token']??($_SERVER['HTTP_X_CRON_TOKEN']??''));
$saved=(string)(getSetting('payslip_cron_token')??'');
if($saved===''||!hash_equals($saved,$token)){ http_response_code(403); echo json_encode(['ok'=>false,'error'=>'Invalid cron token']); exit; }
$m=(int)($_REQUEST['month']??date('n',strtotime('first day of last month')));
$y=(int)($_REQUEST['year']??date('Y',strtotime('first day of last month')));
if($m<1||$m>12){ http_response_code(400); echo json_encode(['ok'=>false,'error'=>'Invalid month']); exit; }
[$gen,$skip,$total]=generatePayslips($m,$y,!empty($_REQUEST['overwrite']));
$queued=0;$sent=0;$failed=0;
if(getSetting('payslip_auto_email')==='1'){ $queued=queuePayslipEmails($m,$y); [$sent,$failed]=sendEmailQueue(200); }
logActivity('payslip_cron',"Cron payslips $m/$y generated=$gen skipped=$skip queued=$queued sent=$sent failed=$failed");
echo json_encode(['ok'=>true,'month'=>$m,'year'=>$y,'generated'=>$gen,'skipped'=>$skip,
  'total_net'=>$total,'emails_queued'=>$queued,'emails_sent'=>$sent,'emails_failed'=>$failed]);
