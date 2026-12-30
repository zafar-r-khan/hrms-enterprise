<?php
require_once __DIR__.'/inc/layout.php'; requireLogin();
$empId=(int)get('employee_id',uid()); $m=(int)get('month',date('n')); $y=(int)get('year',date('Y'));
if(!isStaff() && $empId!==uid()){flash('error','You can only view your own payslip.');redirect('my_payslips.php');}
$u=q1("SELECT u.*,b.name branch_name FROM users u LEFT JOIN branches b ON b.id=u.branch_id WHERE u.id=?",[$empId]);
$p=q1("SELECT * FROM processed_salary WHERE employee_id=? AND month=? AND year=?",[$empId,$m,$y])
  ?: q1("SELECT * FROM payslips WHERE employee_id=? AND month=? AND year=?",[$empId,$m,$y]);
$company=q1("SELECT * FROM companies ORDER BY id LIMIT 1")?:[];
layout_start('Payslip',isStaff()?'payroll.php':'my_payslips.php',date('F',mktime(0,0,0,$m,1)).' '.$y);
pageActions('<button type="button" class="btn btn-primary" onclick="window.print()">Download / Print PDF</button>');
if(!$u||!$p){echo '<section class="card">'.emptyState('Payslip not found','Payroll for this period has not been processed yet.').'</section>';layout_end();exit;}
?>
<section class="payslip">
<div class="flex between"><div class="flex" style="align-items:center;gap:14px"><?=brandMark('brand-mark print-logo')?><div><h2 style="margin:0"><?=e(brand()['company_name'])?></h2><p class="muted"><?=e(brand()['tagline'])?><br><?=e($company['address']??'')?> <?=e($company['city']??'')?></p></div></div>
<div class="right"><h3>PAYSLIP</h3><p class="muted"><?=date('F',mktime(0,0,0,$m,1))?> <?=e($y)?></p></div></div>
<hr style="border:0;border-top:1px solid var(--border);margin:24px 0">
<dl class="kv"><dt>Employee</dt><dd><?=nt($u['name']??null)?></dd><dt>Employee ID</dt><dd><?=e($u['employee_id']?:'—')?></dd>
<dt>Department</dt><dd><?=e($u['department']?:'—')?></dd><dt>Designation</dt><dd><?=e($u['designation']?:'—')?></dd>
<dt>Branch</dt><dd><?=nt($u['branch_name']?:'—')?></dd><dt>IBAN</dt><dd><?=e($u['iban']?substr($u['iban'],0,4).' **** **** '.substr($u['iban'],-4):'Not entered')?></dd></dl>
<div class="table-wrap mt"><table style="min-width:0"><thead><tr><th>Earnings / Deductions</th><th class="right">Amount</th></tr></thead><tbody>
<tr><td>Basic salary</td><td class="right"><?=e(money($p['basic_salary']??null))?></td></tr>
<?php if(!empty($p['housing_allowance'])):?><tr><td>Housing allowance</td><td class="right"><?=e(money($p['housing_allowance']))?></td></tr><?php endif;?>
<?php if(!empty($p['transport_allowance'])):?><tr><td>Transport allowance</td><td class="right"><?=e(money($p['transport_allowance']))?></td></tr><?php endif;?>
<?php if(!empty($p['other_allowances'])):?><tr><td>Other allowances</td><td class="right"><?=e(money($p['other_allowances']))?></td></tr><?php endif;?>
<?php if(empty($p['housing_allowance'])&&empty($p['transport_allowance'])):?><tr><td>Allowances</td><td class="right"><?=e(money($p['allowances']??null))?></td></tr><?php endif;?>
<?php if(!empty($p['overtime'])):?><tr><td>Overtime</td><td class="right"><?=e(money($p['overtime']??null))?></td></tr><?php endif;?>
<tr><td>Deductions</td><td class="right">- <?=e(money($p['deductions']??null))?></td></tr>
<tr><td><strong>Net salary</strong></td><td class="right"><strong><?=e(money($p['net_salary']??null))?></strong></td></tr>
</tbody></table></div>
<p class="muted small mt">This is a computer-generated payslip from <?=e(brand()['app_name'])?> · <?=e(brand()['company_name'])?>.</p>
</section>
<?php layout_end(); ?>
