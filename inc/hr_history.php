<?php
declare(strict_types=1);
require_once __DIR__.'/crud.php';

/** Salary / increment / deduction / transfer / asset-clearance history helpers.
 *  New data lives in v2_* tables (created IF NOT EXISTS in ensureV2Tables);
 *  legacy employee_salary_history / employee_transfers / asset_assignments are
 *  mirrored/read adaptively so old records also show in timelines. */

function branchName($id): string {
    if (!$id) return '—';
    try { $n = qv("SELECT name FROM branches WHERE id=?", [(int)$id]); return $n ? (string)$n : '—'; }
    catch (Throwable $e) { return '—'; }
}
function empJoinDate(array $u): ?string {
    $d = rowFirst($u, ['join_date','joining_date','date_of_joining','hire_date','employment_date','start_date','created_at']);
    return $d ? substr((string)$d, 0, 10) : null;
}
/** Current UAE salary structure: latest v2_salary_history row, else users fields. */
function salaryStructure(array $u): array {
    $row = null;
    if (tableExists('v2_salary_history'))
        $row = q1("SELECT * FROM v2_salary_history WHERE employee_id=? ORDER BY effective_date DESC,id DESC LIMIT 1", [(int)$u['id']]);
    if ($row) {
        $basic=(float)$row['basic_salary']; $housing=(float)$row['housing_allowance'];
        $transport=(float)$row['transport_allowance']; $other=(float)$row['other_allowances'];
        $fixedDed=(float)($row['fixed_deductions'] ?? 0);
        $eff=$row['effective_date'] ?? null;
    } else {
        $basic=(float)(($u['basic_salary'] ?? null) ?: ($u['salary'] ?? 0));
        $housing=0.0; $transport=0.0; $other=(float)($u['allowances'] ?? 0);
        $fixedDed=(float)($u['deductions'] ?? 0); $eff=null;
    }
    $allow=$housing+$transport+$other; $gross=$basic+$allow;
    return ['basic'=>$basic,'housing'=>$housing,'transport'=>$transport,'other'=>$other,
        'allowances'=>$allow,'gross'=>$gross,'fixed_deductions'=>$fixedDed,
        'net'=>$gross-$fixedDed,'effective_date'=>$eff,'has_structure'=>(bool)$row];
}
/** Save a structure/increment: history row + users sync + legacy mirror. Returns [oldGross,newGross,incAmt,incPct]. */
function saveSalaryStructure(int $empId, array $s, string $effective, string $reason, string $changeType='increment'): array {
    ensureV2Tables();
    $u = q1("SELECT * FROM users WHERE id=?", [$empId]);
    if (!$u) throw new RuntimeException('Employee not found.');
    $old = salaryStructure($u);
    $basic=max(0.0,(float)($s['basic']??0)); $housing=max(0.0,(float)($s['housing']??0));
    $transport=max(0.0,(float)($s['transport']??0)); $other=max(0.0,(float)($s['other']??0));
    $fixedDed=max(0.0,(float)($s['fixed_deductions']??0));
    $gross=$basic+$housing+$transport+$other;
    $inc=$gross-$old['gross'];
    $pct=$old['gross']>0 ? round($inc/$old['gross']*100,2) : 0.0;
    if ($old['gross']==0 && $changeType==='increment') $changeType='initial';
    insertRaw('v2_salary_history',[
        'company_id'=>$_SESSION['company_id']??($u['company_id']??1),'employee_id'=>$empId,'user_id'=>$empId,
        'basic_salary'=>$basic,'housing_allowance'=>$housing,'transport_allowance'=>$transport,
        'other_allowances'=>$other,'allowances'=>$housing+$transport+$other,'gross_salary'=>$gross,
        'fixed_deductions'=>$fixedDed,'net_salary'=>$gross-$fixedDed,
        'old_gross'=>$old['gross'],'increment_amount'=>$inc,'increment_percent'=>$pct,
        'change_type'=>$changeType,'effective_date'=>$effective,'reason'=>$reason,'created_by'=>uid(),
    ]);
    // Payroll reads basic_salary + allowances - deductions; keep users in sync (salary=basic avoids double count).
    updateRaw('users',$empId,['basic_salary'=>$basic,'salary'=>$basic,
        'allowances'=>$housing+$transport+$other,'deductions'=>$fixedDed]);
    if (tableExists('employee_salary_history')) {
        try { insertProgressive('employee_salary_history',[
            fillRequired('employee_salary_history',['employee_id'=>$empId,'user_id'=>$empId,
                'old_salary'=>$old['gross'],'previous_salary'=>$old['gross'],'new_salary'=>$gross,'salary'=>$gross,
                'basic_salary'=>$basic,'increment_amount'=>$inc,'increment_percent'=>$pct,
                'effective_date'=>$effective,'reason'=>$reason,'change_type'=>$changeType,'created_by'=>uid()]),
        ]); } catch (Throwable $e) {}
    }
    logActivity('salary_'.$changeType, ($u['name']??'Employee').' salary '.money($old['gross']).' → '.money($gross)
        .' ('.($inc>=0?'+':'').money($inc).', '.$pct.'%) effective '.$effective.($reason?' — '.$reason:''));
    return [$old['gross'],$gross,$inc,$pct];
}
function salaryHistory(int $empId): array {
    $rows=[];
    if (tableExists('v2_salary_history'))
        $rows=q("SELECT * FROM v2_salary_history WHERE employee_id=? ORDER BY effective_date DESC,id DESC",[$empId]);
    if (tableExists('employee_salary_history')) {
        $owner=pickCol('employee_salary_history',['employee_id','user_id']);
        try { foreach(q("SELECT * FROM employee_salary_history WHERE `$owner`=? ORDER BY id DESC",[$empId]) as $r){
            $date=substr((string)rowFirst($r,['effective_date','created_at','date'],''),0,10);
            $gross=(float)rowMaxNum($r,['new_salary','salary','gross_salary','basic_salary']);
            $dup=false; foreach($rows as $v) if(substr((string)$v['effective_date'],0,10)===$date && abs((float)$v['gross_salary']-$gross)<0.01) $dup=true;
            if(!$dup) $rows[]=['effective_date'=>$date,'basic_salary'=>(float)($r['basic_salary']??0),
                'housing_allowance'=>0,'transport_allowance'=>0,'other_allowances'=>0,'gross_salary'=>$gross,
                'old_gross'=>(float)rowMaxNum($r,['old_salary','previous_salary']),
                'increment_amount'=>(float)($r['increment_amount']??0),'increment_percent'=>(float)($r['increment_percent']??0),
                'change_type'=>$r['change_type']??'record','reason'=>$r['reason']??'','legacy'=>1];
        } } catch (Throwable $e) {}
    }
    usort($rows,fn($a,$b)=>strcmp((string)$b['effective_date'],(string)$a['effective_date']));
    return $rows;
}
function deductionRecords(int $empId): array {
    if (!tableExists('v2_deductions')) return [];
    return q("SELECT * FROM v2_deductions WHERE employee_id=? ORDER BY deduction_date DESC,id DESC",[$empId]);
}
/** Outstanding approved-loan balance (amount minus monthly deductions elapsed since start). */
function loanBalance(int $empId, ?string $asOf=null): float {
    if (!tableExists('v2_loans')) return 0.0;
    $asOf=$asOf?:date('Y-m-d'); $bal=0.0;
    foreach(q("SELECT * FROM v2_loans WHERE user_id=? AND status='approved'",[$empId]) as $l){
        $amt=(float)$l['amount']; $monthly=(float)$l['monthly_deduction'];
        $start=$l['start_date']?substr((string)$l['start_date'],0,10):$asOf;
        $months=0;
        if ($monthly>0 && $start<=$asOf) {
            $d1=new DateTime($start); $d2=new DateTime($asOf);
            $months=max(0,((int)$d2->format('Y')-(int)$d1->format('Y'))*12+((int)$d2->format('n')-(int)$d1->format('n')));
        }
        $bal+=max(0.0,$amt-$monthly*$months);
    }
    return round($bal,2);
}
function transferHistory(int $empId): array {
    $rows=[];
    if (tableExists('v2_transfers'))
        $rows=q("SELECT * FROM v2_transfers WHERE employee_id=? ORDER BY effective_date DESC,id DESC",[$empId]);
    if (tableExists('employee_transfers')) {
        $owner=pickCol('employee_transfers',['employee_id','user_id']);
        try { foreach(q("SELECT * FROM employee_transfers WHERE `$owner`=? ORDER BY id DESC",[$empId]) as $r){
            $date=substr((string)rowFirst($r,['effective_date','transfer_date','created_at','date'],''),0,10);
            $dup=false; foreach($rows as $v) if(substr((string)$v['effective_date'],0,10)===$date) $dup=true;
            if(!$dup) $rows[]=['effective_date'=>$date,'change_type'=>$r['change_type']??'transfer',
                'from_branch'=>rowFirst($r,['from_branch','old_branch','previous_branch'],''),
                'to_branch'=>rowFirst($r,['to_branch','new_branch'],''),
                'from_department'=>rowFirst($r,['from_department','old_department'],''),
                'to_department'=>rowFirst($r,['to_department','new_department'],''),
                'from_designation'=>rowFirst($r,['from_designation','old_designation','previous_designation'],''),
                'to_designation'=>rowFirst($r,['to_designation','new_designation'],''),
                'reason'=>$r['reason']??'','legacy'=>1];
        } } catch (Throwable $e) {}
    }
    usort($rows,fn($a,$b)=>strcmp((string)$b['effective_date'],(string)$a['effective_date']));
    return $rows;
}
/** Record branch/department/designation change + update users. Returns summary text. */
function saveTransfer(int $empId, ?int $newBranchId, string $newDept, string $newDesig, string $effective, string $reason, string $type='transfer'): string {
    ensureV2Tables();
    $u=q1("SELECT * FROM users WHERE id=?",[$empId]);
    if(!$u) throw new RuntimeException('Employee not found.');
    $fromBranch=branchName($u['branch_id']??null); $toBranch=$newBranchId?branchName($newBranchId):$fromBranch;
    $fromDept=(string)($u['department']??''); $toDept=$newDept!==''?$newDept:$fromDept;
    $fromDesig=(string)($u['designation']??''); $toDesig=$newDesig!==''?$newDesig:$fromDesig;
    insertRaw('v2_transfers',['company_id'=>$_SESSION['company_id']??($u['company_id']??1),
        'employee_id'=>$empId,'user_id'=>$empId,'change_type'=>$type,
        'from_branch_id'=>$u['branch_id']??null,'to_branch_id'=>$newBranchId?:($u['branch_id']??null),
        'from_branch'=>$fromBranch,'to_branch'=>$toBranch,
        'from_department'=>$fromDept,'to_department'=>$toDept,
        'from_designation'=>$fromDesig,'to_designation'=>$toDesig,
        'effective_date'=>$effective,'reason'=>$reason,'created_by'=>uid()]);
    updateRaw('users',$empId,['branch_id'=>$newBranchId?:($u['branch_id']??null),
        'department'=>$toDept,'designation'=>$toDesig]);
    if (tableExists('employee_transfers')) {
        try { insertProgressive('employee_transfers',[fillRequired('employee_transfers',
            ['employee_id'=>$empId,'user_id'=>$empId,'from_branch'=>$fromBranch,'to_branch'=>$toBranch,
             'from_department'=>$fromDept,'to_department'=>$toDept,'from_designation'=>$fromDesig,
             'to_designation'=>$toDesig,'effective_date'=>$effective,'transfer_date'=>$effective,
             'reason'=>$reason,'change_type'=>$type,'created_by'=>uid()])]); } catch(Throwable $e){}
    }
    $summary=ucfirst($type).': '.$fromBranch.' / '.($fromDept?:'—').' / '.($fromDesig?:'—')
        .' → '.$toBranch.' / '.($toDept?:'—').' / '.($toDesig?:'—').' effective '.$effective;
    logActivity('employee_'.$type,($u['name']??'Employee').' '.$summary.($reason?' — '.$reason:''));
    return $summary;
}
/** Assets currently/historically assigned to an employee (adaptive legacy table). */
function employeeAssets(int $empId): array {
    if (!tableExists('asset_assignments')) return [];
    $owner=pickCol('asset_assignments',['employee_id','user_id']);
    try {
        return q("SELECT a.*,c.name asset_name,c.asset_name asset_name2,c.serial_number,c.category
                  FROM asset_assignments a LEFT JOIN company_assets c ON c.id=a.asset_id
                  WHERE a.`$owner`=? ORDER BY a.id DESC",[$empId]);
    } catch (Throwable $e) {
        try { return q("SELECT * FROM asset_assignments WHERE `$owner`=? ORDER BY id DESC",[$empId]); }
        catch (Throwable $e2) { return []; }
    }
}
function assetAssignDate(array $a): ?string { $d=rowFirst($a,['assigned_date','assigned_at','issue_date','created_at']); return $d?substr((string)$d,0,10):null; }
function assetReturnDate(array $a): ?string { $d=rowFirst($a,['return_date','returned_date','returned_at']); return $d?substr((string)$d,0,10):null; }
function assetIsReturned(array $a): bool {
    return in_array(strtolower((string)($a['status']??'')),['returned','return','closed','completed'],true) || assetReturnDate($a)!==null;
}
function clearanceItems(): array {
    return ['assets_returned'=>'All company assets returned (laptop, phone, equipment)',
        'id_card'=>'ID / access card returned','documents'=>'Company documents & files handed over',
        'handover'=>'Work handover completed','loan_clearance'=>'Loans / advances cleared',
        'visa_cancellation'=>'Visa & labour card cancellation processed',
        'final_settlement'=>'Final settlement (EOS) calculated & paid',
        'exit_interview'=>'Exit interview completed'];
}
function clearanceState(int $empId): array {
    $state=[];
    if (tableExists('v2_clearance'))
        foreach(q("SELECT * FROM v2_clearance WHERE employee_id=?",[$empId]) as $r) $state[$r['item_key']]=$r;
    return $state;
}
/** Merged career timeline: joining, salary/increments, transfers/promotions, assets. Newest first. */
function careerTimeline(array $u): array {
    $events=[]; $join=empJoinDate($u);
    if ($join) $events[]=['date'=>$join,'kind'=>'joining','title'=>'Joined '.brand()['company_name'],
        'detail'=>trim((($u['designation']??'')?:'Employee').' · '.(($u['department']??'')?:'—').' · '.branchName($u['branch_id']??null))];
    foreach(salaryHistory((int)$u['id']) as $h){
        $inc=(float)($h['increment_amount']??0);
        $events[]=['date'=>substr((string)$h['effective_date'],0,10),'kind'=>'salary',
            'title'=>ucfirst(str_replace('_',' ',(string)($h['change_type']??'salary'))).' — '.money($h['gross_salary']??0),
            'detail'=>($inc!=0?($inc>0?'+':'').money($inc).' ('.($h['increment_percent']??0).'%) · ':'')
                .'Basic '.money($h['basic_salary']??0).(($h['reason']??'')?' · '.$h['reason']:'')];
    }
    foreach(transferHistory((int)$u['id']) as $t){
        $events[]=['date'=>substr((string)$t['effective_date'],0,10),'kind'=>'transfer',
            'title'=>ucfirst((string)($t['change_type']??'transfer')).' — '.(($t['to_designation']??'')?:'—'),
            'detail'=>(($t['from_branch']??'')?:'—').' / '.(($t['from_department']??'')?:'—').' / '.(($t['from_designation']??'')?:'—')
                .' → '.(($t['to_branch']??'')?:'—').' / '.(($t['to_department']??'')?:'—').' / '.(($t['to_designation']??'')?:'—')
                .(($t['reason']??'')?' · '.$t['reason']:'')];
    }
    foreach(employeeAssets((int)$u['id']) as $a){
        $nm=($a['asset_name']??null)?:($a['asset_name2']??'Asset');
        if (assetAssignDate($a)) $events[]=['date'=>assetAssignDate($a),'kind'=>'asset',
            'title'=>'Asset issued — '.$nm,'detail'=>'Serial '.(($a['serial_number']??'')?:'—')];
        if (assetReturnDate($a)) $events[]=['date'=>assetReturnDate($a),'kind'=>'asset',
            'title'=>'Asset returned — '.$nm,'detail'=>(string)($a['condition_notes']??$a['notes']??'')];
    }
    usort($events,fn($a,$b)=>strcmp((string)$b['date'],(string)$a['date']));
    return $events;
}
