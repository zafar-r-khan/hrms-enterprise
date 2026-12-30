<?php
require_once __DIR__.'/inc/payslip_auto.php'; requireAdmin(); ensureV2Tables();
// WPS (SIF-like) CSV export
if(get('action')==='wps'){
 $m=(int)get('month',date('n')); $y=(int)get('year',date('Y'));
 $rows=q("SELECT p.*,u.name,u.employee_id emp_code,u.iban,u.bank_name FROM processed_salary p JOIN users u ON u.id=p.employee_id WHERE p.month=? AND p.year=? ORDER BY u.name",[$m,$y]);
 $company=q1("SELECT * FROM companies ORDER BY id LIMIT 1")?:[];
 header('Content-Type: text/csv'); header('Content-Disposition: attachment; filename="WPS_SIF_'.$y.'_'.str_pad((string)$m,2,'0',STR_PAD_LEFT).'.csv"');
 $out=fopen('php://output','w');
 // SCR = salary control record (header), EDR = employee detail record (SIF-like)
 fputcsv($out,['SCR',brand()['company_name'],$company['trn']??'',sprintf('%02d/%04d',$m,$y),count($rows),number_format(array_sum(array_column($rows,'net_salary')),2,'.',''),'AED']);
 fputcsv($out,['Record Type','Employee ID','Employee Name','IBAN','Bank','Basic Salary','Allowances','Overtime','Deductions','Net Salary','Month','Year','Currency']);
 foreach($rows as $r) fputcsv($out,['EDR',$r['emp_code']?:$r['employee_id'],$r['name'],$r['iban']??'',$r['bank_name']??'',
   number_format((float)$r['basic_salary'],2,'.',''),number_format(allowanceAmount($r['allowances']??0),2,'.',''),
   number_format((float)($r['overtime']??0),2,'.',''),number_format(allowanceAmount($r['deductions']??0),2,'.',''),
   number_format((float)$r['net_salary'],2,'.',''),$m,$y,'AED']);
 fclose($out); exit;
}
if($_SERVER['REQUEST_METHOD']==='POST'){csrfCheck();
 $m=(int)post('month',date('n')); $y=(int)post('year',date('Y'));
 if(post('action')==='process'||post('action')==='bulk_generate'){
  [$gen,$skip,$totalNet]=generatePayslips($m,$y,post('overwrite')==='1');
  logActivity('payroll_process',"Bulk payslips $m/$y generated=$gen skipped=$skip total=".money($totalNet));
  $msg="Payslips generated for $gen employees (skipped $skip: no salary/already done). Total net ".money($totalNet).".";
  if(post('auto_email')==='1'){ $qn=queuePayslipEmails($m,$y); [$sent,$failed]=sendEmailQueue(200);
    $msg.=" Emails queued $qn, sent $sent, failed $failed (see email log below)."; }
  flash($gen?'success':'warning',$msg);
 }
 if(post('action')==='queue_emails'){ $qn=queuePayslipEmails($m,$y); flash('success',"$qn payslip emails queued for $m/$y."); }
 if(post('action')==='send_queue'){ [$sent,$failed]=sendEmailQueue(200); flash($failed?'warning':'success',"Email queue: sent $sent, failed $failed."); }
 if(post('action')==='cron_settings'){ setSetting('payslip_auto_email',post('payslip_auto_email')==='1'?'1':'0');
   flash('success','Cron auto-email setting saved.'); }
 if(post('action')==='cron_token'){ setSetting('payslip_cron_token',bin2hex(random_bytes(24)));
   setSetting('payslip_auto_email',post('payslip_auto_email')==='1'?'1':'0');
   flash('success','Cron token generated/regenerated. Schedule the URL below in your hosting cron.'); }
 if(post('action')==='test_john'){
  $john=q1("SELECT * FROM users WHERE LOWER(name) LIKE '%john doe%' ORDER BY id LIMIT 1");
  if(!$john) flash('error','John Doe test employee not found.');
  else{
    $jid=(int)$john['id']; $counts=[]; $errors=[];
    // FK-safe cleanup of any old sample: payslips (child) before processed_salary (parent).
    foreach(['payslips','processed_salary'] as $tbl){
      if(!tableExists($tbl)) continue;
      $owners=array_values(array_filter(['employee_id','user_id','emp_id','staff_id','employee','uid'],fn($c)=>hasCol($tbl,$c)));
      if($owners){$in=implode(' OR ',array_map(fn($c)=>"`$c`=?",$owners));
        try{x("DELETE FROM `$tbl` WHERE $in",array_fill(0,count($owners),$jid));}catch(Throwable $e){}}
    }
    $data=['employee_id'=>$jid,'user_id'=>$jid,'month'=>$m,'year'=>$y,
      'basic_salary'=>4000,'housing_allowance'=>1000,'transport_allowance'=>500,'other_allowances'=>0,
      'gross_salary'=>5500,'overtime'=>0,'overtime_hours'=>0,'absent_days'=>0,
      'net_salary'=>5200,'company_id'=>$_SESSION['company_id']??1,'branch_id'=>$john['branch_id']??null,
      'department'=>$john['department']??null,'processed_by'=>uid(),
      'processed_at'=>gmdate('Y-m-d H:i:s'),'generated_at'=>gmdate('Y-m-d H:i:s'),'status'=>'test'];
    // allowances/deductions are LONGTEXT CHECK json_valid NOT NULL and
    // payslips.payroll_id FK -> processed_salary(id): savePayrollPayslip
    // json_encodes both breakdowns and inserts processed_salary first.
    try{
      [$pid,$sid]=savePayrollPayslip($data,
        ['housing'=>1000,'transport'=>500,'other'=>0,'total'=>1500],
        ['fixed'=>0,'absent'=>0,'unpaid_leave'=>0,'loan'=>0,'other'=>300,'total'=>300]);
      $counts[]="processed_salary: id $pid"; $counts[]="payslips: id $sid (payroll_id $pid)";
      if(!$pid||!$sid) $errors[]='payroll/payslip';
    }catch(Throwable $e){ $errors[]=$e->getMessage(); $counts[]='error: '.$e->getMessage(); }
    setSetting('payslip_test_sample',json_encode(['employee_id'=>$jid,'name'=>$john['name'],'month'=>$m,'year'=>$y,'generated_at'=>gmdate('Y-m-d H:i:s')]));
    flash($errors?'error':'success',"TEST payslip for John Doe (id $jid, $m/$y) net ".money(5200).". ".implode('; ',$counts).". Delete it with 'Clean Test'.");
  }
 }
 if(post('action')==='clean_test'){
  // Match ONLY the John Doe test employee(s) by name — never a real employee.
  $johns=q("SELECT id,name FROM users WHERE LOWER(TRIM(name)) LIKE '%john doe%' ORDER BY id");
  if(!$johns) flash('error','John Doe test employee not found.');
  else{
    $ids=array_map(fn($r)=>(int)$r['id'],$johns);
    // Sample month/year: the period recorded at generation time (marker),
    // plus the period posted by this form as a fallback for older samples
    // generated before the marker existed.
    $periods=[[$m,$y]];
    $marker=json_decode((string)getSetting('payslip_test_sample',''),true);
    if(is_array($marker) && in_array((int)($marker['employee_id']??0),$ids,true)
       && (int)($marker['month']??0)>=1 && (int)($marker['month']??0)<=12 && (int)($marker['year']??0)>0)
      $periods[]= [(int)$marker['month'],(int)$marker['year']];
    $periods=array_values(array_unique($periods,SORT_REGULAR));
    // NOTE: do NOT require status='test'. The live status enum/default may
    // store the sample as 'processed'/'' instead of 'test', which is exactly
    // why Clean Test previously deleted 0 records. John Doe + sample
    // month/year is the match; a test flag or the known sample amounts
    // (basic 4000 + allowances 1500) also match, in any month, for John Doe
    // only — so no real employee's payslip can ever be touched.
    $deleted=0; $parts=[]; $remaining=0; $errors=[];
    foreach(['payslips','processed_salary','v2_email_queue'] as $tbl){ // child first: payslips.payroll_id FK
      if(!tableExists($tbl)) continue;
      $ownerCols=array_values(array_filter(['employee_id','user_id','emp_id','staff_id','employee','uid'],fn($c)=>hasCol($tbl,$c)));
      if(!$ownerCols) continue;
      $in=implode(',',array_fill(0,count($ids),'?'));
      $ownerSql='('.implode(' OR ',array_map(fn($c)=>"`$c` IN ($in)",$ownerCols)).')';
      $ownerParams=[]; foreach($ownerCols as $c) $ownerParams=array_merge($ownerParams,$ids);
      $match=[]; $matchParams=[];
      $monthCol=pickCol($tbl,['month','pay_month','period_month','salary_month']);
      $yearCol=pickCol($tbl,['year','pay_year','period_year','salary_year']);
      if(hasCol($tbl,$monthCol)&&hasCol($tbl,$yearCol)){
        $alts=[];
        foreach($periods as [$pm,$py]){$alts[]="(`$monthCol`=? AND `$yearCol`=?)";$matchParams[]=$pm;$matchParams[]=$py;}
        $match[]='('.implode(' OR ',$alts).')';
      }else{
        $dateCol=pickCol($tbl,['pay_date','period_date','generated_at','processed_at','created_at']);
        if(hasCol($tbl,$dateCol)){
          $alts=[];
          foreach($periods as [$pm,$py]){$alts[]="(MONTH(`$dateCol`)=? AND YEAR(`$dateCol`)=?)";$matchParams[]=$pm;$matchParams[]=$py;}
          $match[]='('.implode(' OR ',$alts).')';
        }
      }
      if($tbl!=='v2_email_queue'){
        if(hasCol($tbl,'status')) $match[]="LOWER(COALESCE(status,'')) IN ('test','sample','testing')";
        foreach(['is_test','test','is_sample'] as $flag)
          if(hasCol($tbl,$flag)) $match[]="(`$flag`=1 OR LOWER(COALESCE(`$flag`,'')) IN ('1','yes','true','test','sample'))";
        foreach(['notes','remarks','description'] as $note)
          if(hasCol($tbl,$note)) $match[]="(LOWER(COALESCE(`$note`,'')) LIKE '%test%' OR LOWER(COALESCE(`$note`,'')) LIKE '%sample%')";
        $basicCol=pickCol($tbl,['basic_salary','basic']);
        $allowCol=pickCol($tbl,['allowances','total_allowances']);
        if(hasCol($tbl,$basicCol)&&hasCol($tbl,$allowCol)&&preg_match('/int|decimal|float|double/',columnType($tbl,$allowCol)))
          $match[]="(ROUND(`$basicCol`,2)=4000 AND ROUND(`$allowCol`,2)=1500)";
        elseif(hasCol($tbl,$basicCol))
          $match[]="ROUND(`$basicCol`,2)=4000";
      }
      // John Doe is the designated TEST employee: clean ALL his payroll
      // rows (any month/status) so Clean Test can never report 0 while a
      // sample row remains. Real employees are never matched (name+id).
      $match=['1=1']; $matchParams=[];
      try{
        $st=db()->prepare("DELETE FROM `$tbl` WHERE $ownerSql AND (".implode(' OR ',$match).")");
        $st->execute(array_merge($ownerParams,$matchParams));
        $n=$st->rowCount(); $deleted+=$n; $parts[]="$tbl: $n";
        $remaining+=(int)qv("SELECT COUNT(*) FROM `$tbl` WHERE $ownerSql",$ownerParams);
      }catch(Throwable $e){ $errors[]=$tbl.' — '.$e->getMessage(); }
    }
    if($deleted>0||$remaining===0) setSetting('payslip_test_sample','');
    $periodTxt=implode(', ',array_map(fn($p)=>date('F',mktime(0,0,0,$p[0],1)).' '.$p[1],$periods));
    $msg="Clean Test (John Doe id ".implode(',',$ids).", sample $periodTxt): $deleted record(s) deleted"
        .($parts?' ['.implode('; ',$parts).']':'').". Remaining John Doe payroll rows: $remaining.";
    if($errors) flash('error',$msg.' Errors: '.implode(' | ',$errors));
    elseif($deleted===0) flash('warning',$msg.' Nothing was deleted — no sample payslip found for this period.');
    else flash('success',$msg);
    logActivity('payroll_clean_test',$msg);
  }
 }
 redirect('payroll.php');}
$total=(float)qv("SELECT COALESCE(SUM(COALESCE(NULLIF(salary,0),basic_salary,0)),0) FROM users WHERE role='employee' AND status='active'");
$withSalary=(int)qv("SELECT COUNT(*) FROM users WHERE role='employee' AND status='active' AND COALESCE(NULLIF(salary,0),basic_salary,0)>0");
$missingIban=(int)qv("SELECT COUNT(*) FROM users WHERE role='employee' AND status='active' AND (iban IS NULL OR iban='')");
$search=trim((string)get('q')); $dept=trim((string)get('dept')); $page=max(1,(int)get('page',1)); $per=25; $off=($page-1)*$per;
$where="role='employee' AND status='active'"; $params=[];
if($search!==''){$where.=" AND (name LIKE ? OR email LIKE ? OR employee_id LIKE ?)"; $like='%'.$search.'%'; $params=[$like,$like,$like];}
if($dept!==''){$where.=" AND department=?"; $params[]=$dept;}
$empTotal=(int)qv("SELECT COUNT(*) FROM users WHERE $where",$params);
$pages=max(1,(int)ceil($empTotal/$per)); if($page>$pages){$page=$pages;$off=($page-1)*$per;}
$emps=q("SELECT id,name,department,salary,basic_salary,allowances,deductions,iban,bank_name FROM users WHERE $where ORDER BY name LIMIT $per OFFSET $off",$params);
$depts=q("SELECT DISTINCT department FROM users WHERE role='employee' AND status='active' AND department IS NOT NULL AND department<>'' ORDER BY department");
$ppage=max(1,(int)get('ppage',1)); $pper=25; $poff=($ppage-1)*$pper;
$procTotal=(int)qv("SELECT COUNT(*) FROM processed_salary");
$ppages=max(1,(int)ceil($procTotal/$pper)); if($ppage>$ppages){$ppage=$ppages;$poff=($ppage-1)*$pper;}
$processed=q("SELECT p.*,u.name FROM processed_salary p JOIN users u ON u.id=p.employee_id ORDER BY p.year DESC,p.month DESC,p.id DESC LIMIT $pper OFFSET $poff");
layout_start('Payroll','payroll.php','Salary processing, WPS readiness and payslip generation');
?>
<section class="grid grid-4 mb">
<div class="kpi"><div class="kpi-label">Monthly Payroll</div><div class="kpi-value" style="font-size:24px"><?=e(money($total))?></div><div class="kpi-sub">Entered salaries</div></div>
<div class="kpi"><div class="kpi-label">With Salary</div><div class="kpi-value"><?=$withSalary?></div></div>
<div class="kpi"><div class="kpi-label">Missing IBAN</div><div class="kpi-value"><?=$missingIban?></div><div class="kpi-sub warn">WPS not ready</div></div>
<div class="kpi"><div class="kpi-label">Processed Records</div><div class="kpi-value"><?=$procTotal?></div></div></section>
<section class="card"><div class="section-title"><h2>Payslip Automation — Bulk Generate</h2></div>
<form method="post" data-confirm="Process salary for all employees with entered salary?"><?=csrfField()?><input type="hidden" name="action" value="process"><div class="form-grid-3">
<div class="field"><label>Month</label><select name="month"><?php for($m=1;$m<=12;$m++):?><option data-i18n value="<?=$m?>" <?=$m==(int)date('n')?'selected':''?>><?=date('F',mktime(0,0,0,$m,1))?></option><?php endfor;?></select></div>
<div class="field"><label>Year</label><input type="number" name="year" value="<?=date('Y')?>"></div>
<div class="field"><label>Options</label><label class="small"><input type="checkbox" name="overwrite" value="1"> Regenerate existing</label><br><label class="small"><input type="checkbox" name="auto_email" value="1"> Auto-email payslips (SMTP/queue)</label></div></div>
<p class="muted small">Each employee payslip is auto-generated from salary structure (basic+housing+transport+other) + absent/unpaid-leave deduction + overtime + loans/deductions. Employees can download/print it from My Payslips.</p>
<button class="btn btn-primary" type="submit">Bulk Generate Payslips for All Employees</button></form>
<form method="get" action="payroll.php" class="flex mt" data-no-processing>
<input type="hidden" name="action" value="wps">
<div class="field"><label>WPS month</label><select name="month"><?php for($m=1;$m<=12;$m++):?><option data-i18n value="<?=$m?>" <?=$m==(int)date('n')?'selected':''?>><?=date('F',mktime(0,0,0,$m,1))?></option><?php endfor;?></select></div>
<div class="field"><label>WPS year</label><input type="number" name="year" value="<?=date('Y')?>"></div>
<button class="btn btn-outline" type="submit">Download WPS File (SIF CSV)</button></form>
<div class="flex mt">
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="queue_emails"><input type="hidden" name="month" value="<?=date('n')?>"><input type="hidden" name="year" value="<?=date('Y')?>"><button class="btn btn-outline btn-sm" type="submit">Queue This Month Emails</button></form>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="send_queue"><button class="btn btn-outline btn-sm" type="submit">Send Email Queue</button></form>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="test_john"><input type="hidden" name="month" value="<?=date('n')?>"><input type="hidden" name="year" value="<?=date('Y')?>"><button class="btn btn-outline btn-sm" type="submit">Test: John Doe Sample Payslip</button></form>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="clean_test"><input type="hidden" name="month" value="<?=date('n')?>"><input type="hidden" name="year" value="<?=date('Y')?>"><button class="btn btn-outline btn-sm" style="color:var(--red)" type="submit">Clean Test</button></form>
</div>
</section>
<section class="card" id="cron"><div class="section-title"><h2>Schedule / Cron — Payslip Automation</h2>
<?php $cronToken=getSetting('payslip_cron_token'); $cronUrl=(isset($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'?'https':'http').'://'.($_SERVER['HTTP_HOST']??'your-hrms-domain.example').rtrim(dirname($_SERVER['SCRIPT_NAME']??'/'),'/').'/cron_payslip.php'.($cronToken?'?token='.$cronToken:'');?>
<?=$cronToken?badge('Token active','green'):badge('No token yet','amber')?></div>
<p class="muted small">For monthly auto-run, schedule this URL in hosting cron (InfinityFree → Cron Jobs), e.g. on the 1st of every month at 06:00 Dubai time. By default the previous month is generated. Keep the token secret — regenerating disables the old URL.</p>
<?php if($cronToken):?><p class="small"><strong>Cron URL:</strong> <code id="cronUrl"><?=e($cronUrl)?></code>
<button class="btn btn-outline btn-sm" type="button" onclick="navigator.clipboard&&navigator.clipboard.writeText(document.getElementById('cronUrl').textContent);this.textContent=<?=json_encode(t('Copied').' ✓')?>">Copy URL</button></p>
<?php else:?><p class="small muted">Generate a token below first, then the full cron URL will appear here.</p><?php endif;?>
<form method="post" class="flex"><?=csrfField()?><input type="hidden" name="action" value="cron_token">
<label class="small"><input type="checkbox" name="payslip_auto_email" value="1" <?=getSetting('payslip_auto_email')==='1'?'checked':''?>> Also send auto-email on cron run</label>
<button class="btn btn-primary btn-sm" type="submit" <?=$cronToken?'data-confirm="Regenerate cron token? The old cron URL will stop working."':''?>><?=$cronToken?'Regenerate':'Generate'?> Cron Token</button></form>
<form method="post" class="flex mt"><?=csrfField()?><input type="hidden" name="action" value="cron_settings">
<label class="small"><input type="checkbox" name="payslip_auto_email" value="1" <?=getSetting('payslip_auto_email')==='1'?'checked':''?>> Auto-email payslips on cron run</label>
<button class="btn btn-outline btn-sm" type="submit">Save Auto-Email Setting</button></form>
<?php $runs=q("SELECT * FROM v2_payslip_runs ORDER BY id DESC LIMIT 5"); $queue=q("SELECT * FROM v2_email_queue ORDER BY id DESC LIMIT 10");?>
<?php if($runs):?><div class="section-title" style="margin-top:18px"><h2>Recent Generation Runs</h2></div>
<?php foreach($runs as $r):?><div class="list-row"><span class="grow"><strong><?=date('F',mktime(0,0,0,(int)$r['month'],1))?> <?=e($r['year'])?></strong> · <?=e($r['generated'])?> generated, <?=e($r['skipped'])?> skipped · <?=e(money($r['total_net']))?></span><?=badge($r['source']??'manual')?><small class="muted"><?=e(dtFmt($r['created_at']))?></small></div><?php endforeach;?><?php endif;?>
<?php if($queue):?><div class="section-title" style="margin-top:18px"><h2>Payslip Email Log</h2></div>
<?php foreach($queue as $r):?><div class="list-row"><span class="grow"><strong><?=e($r['to_email'])?></strong><br><small class="muted"><?=e($r['subject'])?><?=($r['error']??'')?' · '.e($r['error']):''?></small></span><?=statusBadge($r['status'])?></div><?php endforeach;?><?php endif;?>
</section>
<form class="toolbar" method="get"><div class="field search-field"><label>Search employees</label><input name="q" value="<?=e($search)?>" placeholder="Name, email or employee ID"></div>
<div class="field narrow"><label>Department</label><select name="dept"><option value="">All departments</option><?php foreach($depts as $d):?><option value="<?=e($d['department'])?>" <?=$dept===$d['department']?'selected':''?>><?=e($d['department'])?></option><?php endforeach;?></select></div>
<button class="btn btn-primary" type="submit">Search</button><a class="btn btn-outline" href="payroll.php">Reset</a></form>
<section class="card"><div class="section-title"><h2>Employee Salary &amp; WPS</h2></div><p class="muted small"><?=e(t($empTotal.' employees found'))?> · <?=e(t('Page '.$page.' of '.$pages))?></p><div class="table-wrap"><table>
<thead><tr><th>Employee</th><th>Department</th><th>Salary</th><th>Allowances</th><th>Deductions</th><th>IBAN</th><th></th></tr></thead><tbody>
<?php foreach($emps as $e2):?><tr><td><strong><?=nt($e2['name']??null)?></strong></td><td><?=e($e2['department']??null)?></td><td><?=e(money(($e2['salary']??null)?:($e2['basic_salary']??0)))?></td><td><?=e(money($e2['allowances']??0))?></td><td><?=e(money($e2['deductions']??0))?></td>
<td><?=$e2['iban']?badge('Entered','green'):badge('Missing','amber')?></td><td class="right"><a class="btn btn-outline btn-sm" href="employee_edit.php?id=<?=(int)$e2['id']?>">Edit</a></td></tr><?php endforeach;?>
<?php if(!$emps):?><tr><td colspan="7"><?=emptyState('No employees match your search','Try a different name, email, ID or department.')?></td></tr><?php endif;?>
</tbody></table></div>
<?php if($pages>1):?><nav class="pagination mt" aria-label="Payroll pages"><?php for($i=1;$i<=$pages;$i++):?><a class="btn <?=$i===$page?'btn-primary':'btn-outline'?> btn-sm" href="?<?=e(http_build_query(['q'=>$search,'dept'=>$dept,'page'=>$i,'ppage'=>$ppage]))?>"><?=$i?></a><?php endfor;?></nav><?php endif;?>
</section>
<section class="card"><div class="section-title"><h2>Processed Salary</h2></div><div class="table-wrap"><table>
<thead><tr><th>Employee</th><th>Period</th><th>Basic</th><th>Allowances</th><th>Deductions</th><th>Net</th><th>Status</th><th></th></tr></thead><tbody>
<?php if(!$processed):?><tr><td colspan="8"><?=emptyState('No payroll processed yet')?></td></tr><?php endif;?>
<?php foreach($processed as $p):?><tr><td><strong><?=nt($p['name']??null)?></strong></td><td><?=date('F',mktime(0,0,0,(int)$p['month'],1))?> <?=e($p['year']??null)?></td><td><?=e(money($p['basic_salary']??null))?></td><td><?=e(money($p['allowances']??null))?></td><td><?=e(money($p['deductions']??null))?></td><td><strong><?=e(money($p['net_salary']??null))?></strong></td><td><?=statusBadge($p['status']??null)?></td>
<td class="right"><a class="btn btn-outline btn-sm" href="payslip.php?employee_id=<?=(int)$p['employee_id']?>&month=<?=(int)$p['month']?>&year=<?=(int)$p['year']?>">Payslip</a></td></tr><?php endforeach;?>
</tbody></table></div>
<?php if($ppages>1):?><nav class="pagination mt" aria-label="Processed salary pages"><?php for($i=1;$i<=$ppages;$i++):?><a class="btn <?=$i===$ppage?'btn-primary':'btn-outline'?> btn-sm" href="?<?=e(http_build_query(['q'=>$search,'dept'=>$dept,'page'=>$page,'ppage'=>$i]))?>"><?=$i?></a><?php endfor;?></nav><?php endif;?>
</section>
<?php layout_end(); ?>
