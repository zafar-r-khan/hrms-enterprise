<?php
require_once __DIR__.'/inc/layout.php'; requireLogin();
$rows=q("SELECT * FROM processed_salary WHERE employee_id=? ORDER BY year DESC,month DESC",[uid()]);
layout_start('My Payslips','my_payslips.php','View and print your payslips');
?>
<section class="card"><div class="table-wrap"><table><thead><tr><th>Period</th><th>Basic</th><th>Allowances</th><th>Overtime</th><th>Deductions</th><th>Net Salary</th><th>Status</th><th></th></tr></thead><tbody>
<?php if(!$rows):?><tr><td colspan="8"><?=emptyState('No payslips yet','Payslips appear here after payroll is processed.')?></td></tr><?php endif;?>
<?php foreach($rows as $p):?><tr><td><strong><?=date('F',mktime(0,0,0,(int)$p['month'],1))?> <?=e($p['year']??null)?></strong></td><td><?=e(money($p['basic_salary']??null))?></td><td><?=e(money($p['allowances']??null))?></td><td><?=e(money($p['overtime']??0))?></td><td><?=e(money($p['deductions']??null))?></td><td><strong><?=e(money($p['net_salary']??null))?></strong></td><td><?=statusBadge($p['status']??null)?></td>
<td class="right"><a class="btn btn-primary btn-sm" href="payslip.php?month=<?=(int)$p['month']?>&year=<?=(int)$p['year']?>">Download / Print PDF</a></td></tr><?php endforeach;?>
</tbody></table></div></section>
<?php layout_end(); ?>
