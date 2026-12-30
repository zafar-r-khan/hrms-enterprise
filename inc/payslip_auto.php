<?php
declare(strict_types=1);
require_once __DIR__.'/hr_history.php';
require_once __DIR__.'/uae.php';

/** Payslip automation: bulk generation, email queue (SMTP/mail), WPS export, cron. */

function payslipCalc(array $s, float $absentDays=0, float $unpaidLeaveDays=0, float $overtimeHours=0,
                     float $loanDeduction=0, float $otherDeductions=0, float $statutoryLeaveDeduction=0): array {
    $basic=(float)($s['basic']??0); $allow=(float)($s['allowances']??0); $gross=$basic+$allow;
    $daily=$gross/30;
    $absentDed=round($daily*$absentDays,2);
    $unpaidDed=round($daily*$unpaidLeaveDays,2);
    $ot=$overtimeHours>0 ? overtimePay($basic,$overtimeHours)['pay'] : 0.0;
    $fixed=(float)($s['fixed_deductions']??0);
    // FDL 33/2021 Art.25: non-absence deductions (loans, damage, fines,
    // advances) must not exceed half the wage in a month. Cap them; the
    // excess stays recoverable next month, it is not written off.
    $nonAbsence=abs($fixed)+abs($loanDeduction)+abs($otherDeductions);
    $cap=round(($gross+$ot)*0.5,2);
    $cappedExcess=max(0.0,round($nonAbsence-$cap,2));
    $nonAbsence=min($nonAbsence,$cap);
    $ded=round($nonAbsence+abs($absentDed)+abs($unpaidDed)+abs($statutoryLeaveDeduction),2); // statutory sick/maternity half/unpaid is absence-related: outside Art.25 cap // deductions stored positive (CHECK >=0)
    return ['basic'=>$basic,'housing'=>(float)($s['housing']??0),'transport'=>(float)($s['transport']??0),
        'other_allowances'=>(float)($s['other']??0),'allowances'=>$allow,'gross'=>$gross,
        'overtime_hours'=>$overtimeHours,'overtime'=>round((float)$ot,2),
        'absent_days'=>$absentDays,'absent_deduction'=>$absentDed,
        'unpaid_leave_days'=>$unpaidLeaveDays,'unpaid_leave_deduction'=>$unpaidDed,
        'loan_deduction'=>round($loanDeduction,2),'other_deductions'=>round($otherDeductions,2),
        'fixed_deductions'=>$fixed,'deductions'=>$ded,
        'deduction_cap'=>$cap,'deduction_capped_excess'=>$cappedExcess,
        'net'=>max(0.0,round($gross+$ot-$ded,2))];
}
function monthRange(int $m,int $y): array {
    $start=sprintf('%04d-%02d-01',$y,$m);
    return [$start,date('Y-m-t',strtotime($start))];
}
function attendanceMonthStats(int $empId,int $m,int $y): array {
    [$start,$end]=monthRange($m,$y); $absent=0.0; $otHours=0.0;
    try{
        $owner=attOwnerCol(); $date=attDateCol();
        $absent=(float)qv("SELECT COUNT(*) FROM attendance WHERE `$owner`=? AND `$date` BETWEEN ? AND ? AND LOWER(status)='absent'",[$empId,$start,$end]);
        $otCol=pickCol('attendance',['overtime_hours','overtime','ot_hours']);
        if(hasCol('attendance',$otCol))
            $otHours=(float)qv("SELECT COALESCE(SUM(`$otCol`),0) FROM attendance WHERE `$owner`=? AND `$date` BETWEEN ? AND ?",[$empId,$start,$end]);
    }catch(Throwable $e){}
    return [$absent,$otHours];
}
function unpaidLeaveDaysInMonth(int $empId,int $m,int $y): float {
    [$start,$end]=monthRange($m,$y); $days=0.0;
    try{
        foreach(q("SELECT l.*,t.type_name FROM leave_requests l LEFT JOIN leave_types t ON t.id=l.leave_type_id
                   WHERE l.employee_id=? AND LOWER(l.status)='approved' AND l.start_date<=? AND l.end_date>=?",[$empId,$end,$start]) as $l){
            $type=q1("SELECT * FROM leave_types WHERE id=?",[(int)$l['leave_type_id']])?:[];
            if($type && leaveTypePaid($type)) continue;
            $from=max($start,substr((string)$l['start_date'],0,10));
            $to=min($end,substr((string)$l['end_date'],0,10));
            if($to>=$from) $days+=(strtotime($to)-strtotime($from))/86400+1;
        }
    }catch(Throwable $e){}
    return $days;
}

/** Live processed_salary/payslips: allowances & deductions are LONGTEXT
 *  NOT NULL with CHECK (JSON_VALID(...)). A plain number (1500) or '-'
 *  is rejected, so ALWAYS store a json_encode()d breakdown object there.
 *  Numeric-typed columns (fresh/legacy schemas) still get the total. */
function payrollJsonValue(string $tbl,string $col,array $breakdown) {
    $total=round((float)($breakdown['total']??allowanceAmount($breakdown)),2);
    $breakdown['total']=$total;
    $type=columnType($tbl,$col);
    if($type===''||preg_match('/text|json|blob|char/',$type)) return json_encode($breakdown);
    return $total;
}
/**
 * Actor columns (generated_by / processed_by) are FKs to users(id) on the
 * live schema. uid() can legitimately be 0 (cron/CLI, or a legacy session
 * whose user row no longer exists), and writing 0 violates the FK. Return
 * the session uid only when that user actually exists; otherwise null.
 */
function validPayrollActorId(): ?int {
    static $cache=[];
    $id=function_exists('uid')?uid():0;
    if($id<=0) return null;
    if(array_key_exists($id,$cache)) return $cache[$id];
    try{
        $exists=tableExists('users') && (int)qv("SELECT COUNT(*) FROM users WHERE id=?",[$id])>0;
    }catch(Throwable $e){ $exists=false; }
    return $cache[$id]=$exists?$id:null;
}
function payrollActorColumnNullable(string $tbl,string $col): bool {
    foreach(columnInfo($tbl) as $c){
        if(($c['Field']??null)===$col) return strtoupper((string)($c['Null']??''))==='YES';
    }
    return false;
}
/** Force generated_by/processed_by to a valid users.id, or NULL/remove. */
function normalizePayrollActorColumns(string $tbl,array $row): array {
    $actor=validPayrollActorId();
    foreach(['generated_by','processed_by'] as $col){
        if(!hasCol($tbl,$col)){ unset($row[$col]); continue; }
        if($actor!==null) $row[$col]=$actor;
        elseif(payrollActorColumnNullable($tbl,$col)) $row[$col]=null;
        else unset($row[$col]); // NOT NULL: omit rather than write FK-invalid 0
    }
    return $row;
}
/** Adapt a payroll row to a table: JSON breakdowns + enum-safe status. */
function payrollRowFor(string $tbl,array $row,array $allowBreak,array $dedBreak): array {
    $row=normalizePayrollActorColumns($tbl,$row);
    foreach(['allowances','total_allowances'] as $c)
        if(hasCol($tbl,$c)) $row[$c]=payrollJsonValue($tbl,$c,$allowBreak);
    foreach(['deductions','total_deductions','deduction'] as $c)
        if(hasCol($tbl,$c)) $row[$c]=payrollJsonValue($tbl,$c,$dedBreak);
    if(hasCol($tbl,'other_deductions') && preg_match('/text|json|blob|char/',columnType($tbl,'other_deductions')))
        $row['other_deductions']=json_encode(['other'=>round((float)($dedBreak['other']??0),2),'total'=>round((float)($dedBreak['other']??0),2)]);
    if(hasCol($tbl,'status') && isset($row['status'])){
        $vals=enumValues($tbl,'status');
        if($vals && !in_array(strtolower((string)$row['status']),array_map('strtolower',$vals),true)) unset($row['status']);
    }
    return $row;
}
function payrollExistingId(string $tbl,int $empId,int $m,int $y,?int $payrollId=null): int {
    if(!tableExists($tbl)) return 0;
    $conds=[];$params=[];
    if($payrollId && hasCol($tbl,'payroll_id')){$conds[]='payroll_id=?';$params[]=$payrollId;}
    $owner=pickCol($tbl,['employee_id','user_id','emp_id','staff_id']);
    $mc=pickCol($tbl,['month','pay_month','period_month','salary_month']);
    $yc=pickCol($tbl,['year','pay_year','period_year','salary_year']);
    if(hasCol($tbl,$owner)&&hasCol($tbl,$mc)&&hasCol($tbl,$yc)){
        $conds[]="(`$owner`=? AND `$mc`=? AND `$yc`=?)";$params=array_merge($params,[$empId,$m,$y]);
    }
    if(!$conds) return 0;
    try{ return (int)qv("SELECT id FROM `$tbl` WHERE ".implode(' OR ',$conds)." ORDER BY id LIMIT 1",$params); }
    catch(Throwable $e){ return 0; }
}
/** Upsert one table honouring UNIQUE(employee_id,month,year): update the
 *  existing row in place (keeps its id, so FKs stay valid) instead of
 *  delete+insert; on a duplicate-key race, re-lookup and update. */
function payrollUpsert(string $tbl,array $row,array $allowBreak,array $dedBreak,?int $payrollId=null): int {
    if(!tableExists($tbl)) return 0;
    $empId=(int)($row['employee_id']??$row['user_id']??0);
    $m=(int)($row['month']??0); $y=(int)($row['year']??0);
    if($payrollId){ $row['payroll_id']=$payrollId; $row['processed_salary_id']=$payrollId; }
    $data=payrollRowFor($tbl,$row,$allowBreak,$dedBreak);
    $existing=payrollExistingId($tbl,$empId,$m,$y,$payrollId);
    if($existing){ updateRaw($tbl,$existing,$data); return $existing; }
    // fillRequired() would otherwise re-add a NOT NULL generated_by/
    // processed_by as 0 (FK-invalid) after payrollRowFor removed it, so
    // normalise the actor columns again on the filled insert data.
    $insert=normalizePayrollActorColumns($tbl,fillRequired($tbl,$data));
    try{ return insertRaw($tbl,$insert); }
    catch(Throwable $e){
        $existing=payrollExistingId($tbl,$empId,$m,$y,$payrollId);
        if($existing){ updateRaw($tbl,$existing,$data); return $existing; }
        throw $e;
    }
}
/** Save payroll + payslip in FK order: processed_salary FIRST, then the
 *  payslip with payroll_id pointing at it. Returns [processedId,payslipId]. */
function savePayrollPayslip(array $row,array $allowBreak,array $dedBreak): array {
    ensureV2Tables();
    $processedId=payrollUpsert('processed_salary',$row,$allowBreak,$dedBreak);
    if(!$processedId && tableExists('payslips') && hasCol('payslips','payroll_id'))
        throw new RuntimeException('processed_salary row could not be created; payslip payroll_id FK cannot be satisfied.');
    $payslipId=payrollUpsert('payslips',$row,$allowBreak,$dedBreak,$processedId?:null);
    return [$processedId,$payslipId];
}
/** Generate payslips for a month. Returns [generated,skipped,totalNet]. */
function generatePayslips(int $m,int $y,bool $overwrite=false,?int $onlyEmp=null,?array $sampleStructure=null): array {
    ensureV2Tables();
    $where="role='employee' AND status='active'"; $params=[];
    if($onlyEmp){$where.=" AND id=?";$params[]=$onlyEmp;}
    $emps=q("SELECT * FROM users WHERE $where ORDER BY name",$params);
    $gen=0;$skip=0;$totalNet=0.0;
    foreach($emps as $u){
        $s=$sampleStructure?:salaryStructure($u);
        if($s['gross']<=0){$skip++;continue;}
        $existing=null; try{$existing=q1("SELECT id FROM processed_salary WHERE employee_id=? AND month=? AND year=?",[$u['id'],$m,$y]);}catch(Throwable $e){}
        if($existing && !$overwrite){$skip++;continue;}
        [$absent,$otHours]=attendanceMonthStats((int)$u['id'],$m,$y);
        $unpaid=unpaidLeaveDaysInMonth((int)$u['id'],$m,$y);
        $loan=tableExists('v2_loans')?(float)qv("SELECT COALESCE(SUM(monthly_deduction),0) FROM v2_loans WHERE user_id=? AND status='approved'",[$u['id']]):0;
        $otherDed=tableExists('v2_deductions')?(float)qv("SELECT COALESCE(SUM(amount),0) FROM v2_deductions WHERE employee_id=? AND status IN ('approved','applied') AND MONTH(deduction_date)=? AND YEAR(deduction_date)=?",[$u['id'],$m,$y]):0;
        $joinD=rowFirst($u,['join_date','joining_date','date_of_joining','hire_date']);
        $statDed=statutoryLeavePayDeduction((int)$u['id'],$m,$y,($s['gross']??0)/30,$joinD);
        $c=payslipCalc($s,$absent,$unpaid,$otHours,$loan,$otherDed,$statDed);
        $row=['employee_id'=>$u['id'],'user_id'=>$u['id'],'month'=>$m,'year'=>$y,
            'basic_salary'=>$c['basic'],'housing_allowance'=>$c['housing'],'transport_allowance'=>$c['transport'],
            'other_allowances'=>$c['other_allowances'],'allowances'=>$c['allowances'],'gross_salary'=>$c['gross'],
            'overtime'=>$c['overtime'],'overtime_hours'=>$c['overtime_hours'],
            'absent_days'=>$c['absent_days'],'deductions'=>abs((float)$c['deductions']),'total_deductions'=>abs((float)$c['deductions']),'net_salary'=>$c['net'],
            'status'=>$sampleStructure?'test':'processed',
            'generated_by'=>validPayrollActorId(),'processed_by'=>validPayrollActorId(),
            'processed_at'=>gmdate('Y-m-d H:i:s'),
            'generated_at'=>gmdate('Y-m-d H:i:s')];
        // FK order + unique emp/month/year: upsert processed_salary first,
        // then payslip with payroll_id; allowances/deductions as JSON objects.
        savePayrollPayslip($row,
            ['housing'=>$c['housing'],'transport'=>$c['transport'],'other'=>$c['other_allowances'],'total'=>$c['allowances']],
            ['fixed'=>$c['fixed_deductions'],'absent'=>$c['absent_deduction'],'unpaid_leave'=>$c['unpaid_leave_deduction'],
             'loan'=>$c['loan_deduction'],'other'=>$c['other_deductions'],'total'=>abs((float)$c['deductions'])]);
        $gen++; $totalNet+=$c['net'];
    }
    try{ insertRaw('v2_payslip_runs',['month'=>$m,'year'=>$y,'generated'=>$gen,'skipped'=>$skip,
        'total_net'=>round($totalNet,2),'overwrite'=>$overwrite?1:0,'run_by'=>validPayrollActorId(),'created_at'=>gmdate('Y-m-d H:i:s'),'source'=>php_sapi_name()==='cli'?'cli':(($_SERVER['SCRIPT_NAME']??'')&&str_contains($_SERVER['SCRIPT_NAME'],'cron')?'cron':'manual')]); }catch(Throwable $e){}
    return [$gen,$skip,round($totalNet,2)];
}

/** Sick/maternity half-pay & unpaid portion deduction for a month (FDL 33/2021
 *  Art.31/32). Sick: 15 full + 30 half + 45 unpaid per year after probation
 *  (unpaid during probation). Maternity: 45 full + 15 half, beyond unpaid.
 *  Counts approved leave days earlier in the same calendar year first. */
function statutoryLeavePayDeduction(int $empId,int $m,int $y,float $dailyGross,$joinDate=null): float {
    if($dailyGross<=0) return 0.0;
    [$start,$end]=monthRange($m,$y); $ded=0.0;
    try{
        $rows=q("SELECT l.*,t.type_name FROM leave_requests l LEFT JOIN leave_types t ON t.id=l.leave_type_id
                  WHERE l.employee_id=? AND LOWER(l.status)='approved' AND l.end_date>=? AND l.start_date<=?
                  ORDER BY l.start_date",[$empId,$y.'-01-01',$end]);
        $sickBefore=0.0; $matBefore=0.0;
        $probEnd=$joinDate?probationEndDate($joinDate):null;
        foreach($rows as $l){
            $type=strtolower((string)($l['type_name']??''));
            $isSick=str_contains($type,'sick'); $isMat=str_contains($type,'maternity');
            if(!$isSick&&!$isMat) continue;
            $from=max($y.'-01-01',substr((string)$l['start_date'],0,10));
            $to=min($end,substr((string)$l['end_date'],0,10));
            if($to<$from) continue;
            // walk day by day so month split + cumulative bands stay exact
            for($d=strtotime($from);$d<=strtotime($to);$d+=86400){
                $date=date('Y-m-d',$d); $inMonth=$date>=$start;
                if($isSick){
                    $sickBefore++;
                    if(!$inMonth) continue;
                    if($probEnd && $date<$probEnd) $ded+=$dailyGross; // unpaid in probation
                    elseif($sickBefore>(float)uaeRule('sick_full_pay_days')+(float)uaeRule('sick_half_pay_days')) $ded+=$dailyGross;
                    elseif($sickBefore>(float)uaeRule('sick_full_pay_days')) $ded+=$dailyGross*0.5;
                }else{
                    $matBefore++;
                    if(!$inMonth) continue;
                    if($matBefore>(float)uaeRule('maternity_leave_days')) $ded+=$dailyGross;
                    elseif($matBefore>(float)uaeRule('maternity_full_pay_days')) $ded+=$dailyGross*0.5;
                }
            }
        }
    }catch(Throwable $e){}
    return round($ded,2);
}
function queuePayslipEmails(int $m,int $y): int {
    ensureV2Tables(); $n=0;
    $rows=q("SELECT p.*,u.name,u.email FROM processed_salary p JOIN users u ON u.id=p.employee_id WHERE p.month=? AND p.year=?",[$m,$y]);
    foreach($rows as $r){
        if(empty($r['email'])||!filter_var($r['email'],FILTER_VALIDATE_EMAIL)) continue;
        if(q1("SELECT id FROM v2_email_queue WHERE employee_id=? AND month=? AND year=? AND kind='payslip' AND status IN ('queued','sent')",[$r['employee_id'],$m,$y])) continue;
        $subject='Your payslip for '.date('F',mktime(0,0,0,$m,1)).' '.$y.' — '.brand()['app_name'];
        $body="Hello ".($r['name']??'').",\n\nYour payslip for ".date('F',mktime(0,0,0,$m,1))." $y is ready.\n"
            ."Basic: ".money($r['basic_salary']??0)."\nAllowances: ".money($r['allowances']??0)."\n"
            .(!empty($r['overtime'])?"Overtime: ".money($r['overtime'])."\n":'')
            ."Deductions: ".money($r['deductions']??0)."\nNet salary: ".money($r['net_salary']??0)."\n\n"
            ."Login to ".brand()['app_name']." → My Payslips to view/print/download your payslip.\n\n".brand()['company_name']." HR";
        insertRaw('v2_email_queue',['employee_id'=>$r['employee_id'],'month'=>$m,'year'=>$y,'kind'=>'payslip',
            'to_email'=>$r['email'],'subject'=>$subject,'body'=>$body,'status'=>'queued']);
        $n++;
    }
    return $n;
}
/** Send one email via configured SMTP (socket, AUTH LOGIN) or PHP mail() fallback. Returns [ok,error]. */
function sendHrmsEmail(string $to,string $subject,string $body): array {
    $company=q1("SELECT * FROM companies ORDER BY id LIMIT 1")?:[];
    $from=$company['smtp_from_email']??$company['email']??'hr@localhost';
    $fromName=($company['smtp_from_name']??'')!==''?$company['smtp_from_name']:brand()['app_name'];
    // Branded multipart email: logo/name/colours header (HTML) + plain-text fallback.
    $boundary='hrms_'.bin2hex(random_bytes(12));
    $mimeBody="--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n$body\r\n"
        ."--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\n\r\n".brandEmailHtml($body)."\r\n--$boundary--";
    $mimeType="multipart/alternative; boundary=\"$boundary\"";
    if(empty($company['smtp_enabled'])||empty($company['smtp_host'])){
        $ok=@mail($to,$subject,$mimeBody,"From: $fromName <$from>\r\nMIME-Version: 1.0\r\nContent-Type: $mimeType");
        return [$ok,$ok?'':'PHP mail() failed / SMTP not configured'];
    }
    $host=(string)$company['smtp_host']; $port=(int)($company['smtp_port']?:587);
    $enc=strtolower((string)($company['smtp_encryption']??'tls'));
    $remote=($enc==='ssl'?'ssl://':'').$host.':'.$port;
    $fp=@stream_socket_client($remote,$errno,$errstr,20);
    if(!$fp) return [false,"SMTP connect failed: $errstr"];
    stream_set_timeout($fp,20);
    $read=function()use($fp){$out='';while(($line=fgets($fp,515))!==false){$out.=$line;if(strlen($line)<4||$line[3]===' ')break;}return $out;};
    $cmd=function(string $c)use($fp,$read){fwrite($fp,$c."\r\n");return $read();};
    try{
        $read();
        $cmd('EHLO '.($_SERVER['SERVER_NAME']??'localhost'));
        if($enc==='tls'){
            $r=$cmd('STARTTLS'); if(!str_starts_with($r,'220')) throw new RuntimeException('STARTTLS rejected');
            if(!stream_socket_enable_crypto($fp,true,STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('TLS failed');
            $cmd('EHLO '.($_SERVER['SERVER_NAME']??'localhost'));
        }
        if(!empty($company['smtp_username'])){
            $cmd('AUTH LOGIN'); $cmd(base64_encode((string)$company['smtp_username']));
            $r=$cmd(base64_encode((string)($company['smtp_password']??'')));
            if(!str_starts_with($r,'235')) throw new RuntimeException('SMTP auth failed');
        }
        $r=$cmd("MAIL FROM: <$from>"); if(!str_starts_with($r,'250')) throw new RuntimeException('MAIL FROM rejected');
        $r=$cmd("RCPT TO: <$to>"); if(!str_starts_with($r,'250')) throw new RuntimeException('RCPT rejected');
        $cmd('DATA');
        $headers="From: $fromName <$from>\r\nTo: <$to>\r\nSubject: $subject\r\nMIME-Version: 1.0\r\nContent-Type: $mimeType\r\n\r\n";
        $r=$cmd($headers.str_replace("\n.","\n..",$mimeBody)."\r\n.");
        if(!str_starts_with($r,'250')) throw new RuntimeException('Message rejected');
        $cmd('QUIT'); fclose($fp); return [true,''];
    }catch(Throwable $e){ @fclose($fp); return [false,$e->getMessage()]; }
}
function sendEmailQueue(int $limit=50): array {
    ensureV2Tables(); $sent=0;$failed=0;
    foreach(q("SELECT * FROM v2_email_queue WHERE status='queued' ORDER BY id LIMIT ".max(1,$limit)) as $r){
        [$ok,$err]=sendHrmsEmail((string)$r['to_email'],(string)$r['subject'],(string)$r['body']);
        updateRaw('v2_email_queue',(int)$r['id'],['status'=>$ok?'sent':'failed','error'=>$err,
            'attempts'=>(int)($r['attempts']??0)+1,'sent_at'=>$ok?gmdate('Y-m-d H:i:s'):null]);
        $ok?$sent++:$failed++;
    }
    return [$sent,$failed];
}
