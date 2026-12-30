<?php
declare(strict_types=1);
require_once __DIR__.'/uae.php';
/** MoHRE medium-gap modules: Ramadan/OT warnings, disciplinary, H&S,
 *  final-dues tracker, Emiratisation, PDPL/2FA flag. Tables IF NOT EXISTS. */
function ensureMohreTables(): void {
 static $done=false; if($done) return; $done=true; ensureV2Tables();
 $sql=[
 "CREATE TABLE IF NOT EXISTS v2_disciplinary (id INT AUTO_INCREMENT PRIMARY KEY, company_id INT NULL, employee_id INT NOT NULL, warning_type VARCHAR(30) DEFAULT 'written', incident_date DATE NULL, reason VARCHAR(255) NOT NULL, description TEXT NULL, investigation TEXT NULL, action_taken VARCHAR(255) NULL, fine_amount DECIMAL(12,2) DEFAULT 0, status VARCHAR(30) DEFAULT 'active', issued_by INT NULL, acknowledged_at DATETIME NULL, ack_note VARCHAR(255) NULL, appeal_note TEXT NULL, expiry_date DATE NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX idx_emp (employee_id))",
 "CREATE TABLE IF NOT EXISTS v2_safety_incidents (id INT AUTO_INCREMENT PRIMARY KEY, company_id INT NULL, employee_id INT NULL, incident_date DATE NOT NULL, location VARCHAR(150) NULL, incident_type VARCHAR(40) DEFAULT 'injury', severity VARCHAR(20) DEFAULT 'minor', description TEXT NOT NULL, root_cause TEXT NULL, corrective_action TEXT NULL, medical_treatment VARCHAR(255) NULL, lost_days DECIMAL(6,1) DEFAULT 0, reported_by INT NULL, status VARCHAR(30) DEFAULT 'open', closed_at DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)",
 "CREATE TABLE IF NOT EXISTS v2_final_dues (id INT AUTO_INCREMENT PRIMARY KEY, company_id INT NULL, employee_id INT NOT NULL, exit_date DATE NOT NULL, reason VARCHAR(80) NULL, gratuity DECIMAL(12,2) DEFAULT 0, leave_encashment DECIMAL(12,2) DEFAULT 0, notice_pay DECIMAL(12,2) DEFAULT 0, unpaid_salary DECIMAL(12,2) DEFAULT 0, deductions DECIMAL(12,2) DEFAULT 0, total_due DECIMAL(12,2) DEFAULT 0, due_date DATE NULL, paid_date DATE NULL, paid_amount DECIMAL(12,2) DEFAULT 0, payment_ref VARCHAR(120) NULL, status VARCHAR(30) DEFAULT 'pending', notes TEXT NULL, created_by INT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX idx_emp (employee_id))",
 "CREATE TABLE IF NOT EXISTS v2_privacy_consents (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, consent_type VARCHAR(60) DEFAULT 'privacy_notice', version VARCHAR(20) DEFAULT '1.0', accepted_at DATETIME NULL, ip_address VARCHAR(64) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_user_type (user_id,consent_type))",
 ];
 foreach($sql as $s){ try{db()->exec($s);}catch(Throwable $e){} }
 foreach(['two_factor_enabled TINYINT DEFAULT 0','two_factor_method VARCHAR(30) NULL'] as $def){
  $col=strtok($def,' '); if(!hasCol('users',$col)){ try{db()->exec("ALTER TABLE users ADD COLUMN $def");}catch(Throwable $e){} }
 }
}
/** Ramadan window from admin settings (ramadan_start / ramadan_end dates). */
function ramadanActive(?string $date=null): bool {
 $date=$date?:date('Y-m-d'); $s=getSetting('ramadan_start'); $e=getSetting('ramadan_end');
 return $s && $e && $date>=$s && $date<=$e;
}
/** Standard paid hours/day: 8, minus Ramadan reduction (2h) in Ramadan. */
function standardHours(?string $date=null): float {
 $h=(float)uaeRule('work_hours_per_day');
 if(ramadanActive($date)) $h=max(0,$h-(float)uaeRule('ramadan_reduction_hours'));
 return $h;
}
function timeToHours($in,$out): ?float {
 if(!$in||!$out) return null;
 $a=strtotime((string)$in); $b=strtotime((string)$out); if(!$a||!$b) return null;
 if($b<$a) $b+=86400; return round(($b-$a)/3600,2);
}
/** OT-cap / long-day / weekly-rest warnings for attendance rows of one date. */
function workWarnings(array $rows,string $date): array {
 $warn=[]; $std=standardHours($date); $cap=(float)uaeRule('max_overtime_hours_day');
 $owner=attOwnerCol(); $dateCol=attDateCol();
 foreach($rows as $r){
  $hrs=timeToHours(rowFirst($r,['check_in','clock_in','in_time','time_in']),rowFirst($r,['check_out','clock_out','out_time','time_out']));
  if($hrs===null) continue;
  $ot=max(0,$hrs-$std); $name=(string)($r['name']??'Employee');
  if($ot>$cap) $warn[]=$name.': '.number_format($hrs,1).' hrs worked, overtime '.number_format($ot,1).' hrs exceeds '.number_format($cap,0).' hrs/day cap'.(ramadanActive($date)?' (Ramadan standard '.number_format($std,0).' hrs)':'').'.';
  elseif($hrs>$std) $warn[]=$name.': overtime '.number_format($ot,1).' hrs above standard '.number_format($std,0).' hrs — ensure OT pay +'.uaeRule('overtime_normal_pct').'% (night/rest/holiday +'.uaeRule('overtime_night_pct').'%).';
  // Weekly rest: present 7 consecutive days ending on $date.
  try{
   $cnt=(int)qv("SELECT COUNT(DISTINCT `$dateCol`) FROM attendance WHERE `$owner`=? AND `$dateCol` BETWEEN DATE_SUB(?,INTERVAL 6 DAY) AND ? AND status IN ('present','late','half_day')",[(int)$r[$owner],$date,$date]);
   if($cnt>=7) $warn[]=$name.': worked 7 consecutive days — weekly rest day due (min. 1 day/week).';
  }catch(Throwable $e){}
 }
 return $warn;
}
function finalDuesStatus(array $r): string {
 if(!empty($r['paid_date']) && (float)($r['paid_amount']??0)>=(float)($r['total_due']??0)) return 'paid';
 $due=$r['due_date']??null;
 if($due && date('Y-m-d')>$due) return 'overdue';
 if($due && date('Y-m-d')>=date('Y-m-d',strtotime($due.' -3 days'))) return 'due_soon';
 return 'pending';
}
function isUaeNational($nat): bool {
 $n=strtolower(trim((string)($nat??'')));
 return $n!=='' && (str_contains($n,'emirat')||str_contains($n,'uae')||str_contains($n,'united arab'));
}
