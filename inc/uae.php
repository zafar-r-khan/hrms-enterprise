<?php
declare(strict_types=1);
require_once __DIR__.'/helpers.php';

/**
 * UAE Labour Law defaults — Federal Decree-Law No. 33 of 2021 (MoHRE),
 * private sector. Values are defaults only: an admin can override them in
 * Settings / UAE Rules (stored in v2_settings as uae_*), e.g. where a
 * company policy or contract is more generous than the statutory minimum.
 * This is HR guidance built into the system, not legal advice.
 */
function uaeDefaults(): array {
    return [
        // Leave (calendar days unless noted)
        'annual_leave_days'        => 30,  // per year after 1 year of service
        'annual_accrual_per_month' => 2,   // days/month when service is 6–12 months
        'sick_leave_days'          => 90,  // per year, after probation
        'sick_full_pay_days'       => 15,  // first 15 days: full pay
        'sick_half_pay_days'       => 30,  // next 30 days: half pay
        'sick_unpaid_days'         => 45,  // remaining 45 days: unpaid
        'maternity_leave_days'     => 60,  // 45 full pay + 15 half pay
        'maternity_full_pay_days'  => 45,
        'maternity_half_pay_days'  => 15,
        'parental_leave_days'      => 5,   // working days, within 6 months of birth
        'bereavement_spouse_days'  => 5,   // death of spouse
        'bereavement_family_days'  => 3,   // death of parent/child/sibling/grandparent/grandchild
        'hajj_leave_days'          => 30,  // unpaid, once during service (policy/approval)
        'study_leave_days'         => 10,  // paid exam/study leave after 2 years (conditions apply)
        // Contract
        'probation_max_months'     => 6,
        'notice_min_days'          => 30,
        'notice_max_days'          => 90,
        // Working time
        'work_hours_per_day'       => 8,
        'work_hours_per_week'      => 48,
        'ramadan_reduction_hours'  => 2,
        'overtime_normal_pct'      => 25,  // basic wage +25%
        'overtime_night_pct'       => 50,  // 10pm–4am / rest day / holiday: +50%
        'max_overtime_hours_day'   => 2,   // normal cap (exceptions apply)
        // End of service
        'eos_days_first5'          => 21,  // days of basic wage per year, first 5 years
        'eos_days_after5'          => 30,  // days of basic wage per year after 5 years
        'eos_cap_months'           => 24,  // gratuity capped at 2 years' wage
        'eos_min_service_years'    => 1,   // eligible after 1 year of continuous service
        'final_dues_days'          => 14,  // pay all dues within 14 days of contract end
        // Documents / WPS
        'doc_expiry_alert_days'    => 90,
        'wps_salary_due_day'       => 1,   // salary due on contractual date via WPS
    ];
}
/** One UAE rule value: saved admin override (v2_settings uae_*) else statutory default. */
function clampUaeRule(string $key,$v) {
    // Statutory guardrails (FDL 33/2021): policy may be MORE generous than
    // the law, never less. Applied on save AND on read, so a value stored
    // through any path (Settings, UAE Rules, direct DB) cannot undercut law.
    $floors=['annual_leave_days'=>30,'annual_accrual_per_month'=>2,'sick_leave_days'=>90,'sick_full_pay_days'=>15,
      'sick_half_pay_days'=>30,'sick_unpaid_days'=>45,'maternity_leave_days'=>60,'maternity_full_pay_days'=>45,
      'maternity_half_pay_days'=>15,'parental_leave_days'=>5,'bereavement_spouse_days'=>5,'bereavement_family_days'=>3,
      'notice_min_days'=>30,'ramadan_reduction_hours'=>2,'overtime_normal_pct'=>25,'overtime_night_pct'=>50,
      'eos_days_first5'=>21,'eos_days_after5'=>30,'eos_cap_months'=>24];
    $ceilings=['probation_max_months'=>6,'notice_max_days'=>90,'work_hours_per_day'=>8,'work_hours_per_week'=>48,
      'max_overtime_hours_day'=>2,'final_dues_days'=>14,'eos_min_service_years'=>1];
    if(isset($floors[$key])) $v=max($v,$floors[$key]);
    if(isset($ceilings[$key])) $v=min($v,$ceilings[$key]);
    return $v;
}
function uaeRule(string $key) {
    $defaults = uaeDefaults();
    $saved = getSetting('uae_'.$key);
    if ($saved !== null && $saved !== '' && is_numeric($saved)) return clampUaeRule($key,$saved + 0);
    return $defaults[$key] ?? null;
}
function uaeRules(): array {
    $out = [];
    foreach (uaeDefaults() as $k => $v) $out[$k] = uaeRule($k);
    return $out;
}
/** Completed years/months/days of service between two dates. */
function serviceLength($joinDate, $asOf = null): array {
    $join = $joinDate ? strtotime((string)$joinDate) : false;
    $end  = $asOf ? strtotime((string)$asOf) : strtotime(date('Y-m-d'));
    if (!$join || !$end || $end < $join) return ['years'=>0,'months'=>0,'days'=>0,'total_days'=>0,'total_months'=>0,'fractional_years'=>0.0];
    $a = new DateTime(date('Y-m-d', $join));
    $b = new DateTime(date('Y-m-d', $end));
    $diff = $a->diff($b);
    $totalDays = (int)$diff->days;
    return [
        'years' => (int)$diff->y,
        'months' => (int)$diff->m,
        'days' => (int)$diff->d,
        'total_days' => $totalDays,
        'total_months' => (int)$diff->y * 12 + (int)$diff->m,
        'fractional_years' => $totalDays / 365.25,
    ];
}
/**
 * Annual leave entitlement (calendar days) for the current service year:
 * under 6 months: none yet; 6–12 months: 2 days per completed month;
 * 1 year or more: 30 days.
 */
function annualLeaveEntitlement($joinDate, $asOf = null): float {
    // No join date on file: assume a long-serving employee and grant the
    // full statutory 30 days (previously these employees got 0, which is
    // why the allocated annual total was 6,614 instead of 229 x 30 = 6,870).
    if (!$joinDate || !strtotime((string)$joinDate)) return (float)uaeRule('annual_leave_days');
    $s = serviceLength($joinDate, $asOf);
    if ($s['total_months'] < 6) return 0.0;
    if ($s['total_months'] < 12) return (float)($s['total_months'] * (float)uaeRule('annual_accrual_per_month'));
    return (float)uaeRule('annual_leave_days');
}
/** Sick-leave pay split for a given number of sick days in a year (after probation). */
function sickLeavePaySplit(float $days, float $dailyWage = 0): array {
    $days = max(0.0, $days);
    $full = min($days, (float)uaeRule('sick_full_pay_days'));
    $half = min(max($days - $full, 0.0), (float)uaeRule('sick_half_pay_days'));
    $unpaid = min(max($days - $full - $half, 0.0), (float)uaeRule('sick_unpaid_days'));
    $beyond = max($days - $full - $half - $unpaid, 0.0);
    return [
        'full_days'=>$full, 'half_days'=>$half, 'unpaid_days'=>$unpaid, 'beyond_days'=>$beyond,
        'pay' => $dailyWage > 0 ? ($full * $dailyWage) + ($half * $dailyWage * 0.5) : null,
    ];
}
/** Maternity pay split: 45 days full pay + 15 days half pay (60 total). */
function maternityPaySplit(float $dailyWage = 0): array {
    $full = (float)uaeRule('maternity_full_pay_days');
    $half = (float)uaeRule('maternity_half_pay_days');
    return ['full_days'=>$full,'half_days'=>$half,'total_days'=>$full+$half,
        'pay' => $dailyWage > 0 ? ($full * $dailyWage) + ($half * $dailyWage * 0.5) : null];
}
/** Overtime pay: hourly basic × hours × (1 + premium%). Night = 10pm–4am, rest day or public holiday. */
function overtimePay(float $monthlyBasic, float $hours, bool $nightOrHoliday = false): array {
    $hourly = $monthlyBasic > 0 ? ($monthlyBasic / 30 / (float)uaeRule('work_hours_per_day')) : 0.0;
    $pct = (float)uaeRule($nightOrHoliday ? 'overtime_night_pct' : 'overtime_normal_pct');
    return ['hourly_basic'=>$hourly,'premium_pct'=>$pct,'hours'=>$hours,
        'pay'=>$hourly * $hours * (1 + $pct / 100)];
}
function probationEndDate($joinDate, int $months = 6): ?string {
    $join = $joinDate ? strtotime((string)$joinDate) : false;
    if (!$join) return null;
    if ($months <= 0) $months = 6;
    $months = max(1, min($months, (int)(uaeRule('probation_max_months') ?: 6)));
    return date('Y-m-d', strtotime('+'.$months.' months', $join));
}
function noticePeriodValid(int $days): bool {
    return $days >= (int)uaeRule('notice_min_days') && $days <= (int)uaeRule('notice_max_days');
}
/**
 * End-of-service gratuity (FDL 33/2021): 21 days' basic wage per year for
 * the first 5 years, 30 days per year after that, pro-rata for part years,
 * capped at 2 years' wage. Eligible after 1 year of continuous service.
 * Daily basic wage = monthly basic / 30.
 */
function eosGratuity(float $monthlyBasic, $joinDate, $endDate = null): array {
    $endDate = $endDate ?: date('Y-m-d');
    $s = serviceLength($joinDate, $endDate);
    $daily = $monthlyBasic > 0 ? $monthlyBasic / 30 : 0.0;
    $eligible = $s['fractional_years'] >= (float)uaeRule('eos_min_service_years') && $monthlyBasic > 0;
    $firstYears = min($s['fractional_years'], 5.0);
    $afterYears = max($s['fractional_years'] - 5.0, 0.0);
    $firstAmount = $firstYears * (float)uaeRule('eos_days_first5') * $daily;
    $afterAmount = $afterYears * (float)uaeRule('eos_days_after5') * $daily;
    $cap = $monthlyBasic * (float)uaeRule('eos_cap_months');
    $total = $eligible ? min($firstAmount + $afterAmount, $cap) : 0.0;
    return [
        'eligible'=>$eligible, 'service'=>$s, 'daily_basic'=>$daily,
        'first_years'=>$firstYears, 'after_years'=>$afterYears,
        'first_amount'=>$eligible ? $firstAmount : 0.0,
        'after_amount'=>$eligible ? $afterAmount : 0.0,
        'cap'=>$cap, 'capped'=>$eligible && ($firstAmount + $afterAmount) > $cap,
        'gratuity'=>$total,
        'final_dues_deadline'=>date('Y-m-d', strtotime((string)$endDate.' +'.(int)uaeRule('final_dues_days').' days')),
    ];
}
/** Statutory leave types HR can seed with one click (name => [days, paid, description]). */
function uaeLeaveTypeDefaults(): array {
    return [
        'Annual Leave'      => [(int)uaeRule('annual_leave_days'), 1, '30 calendar days/year after 1 year; 2 days/month at 6–12 months (FDL 33/2021).'],
        'Sick Leave'        => [(int)uaeRule('sick_leave_days'), 1, '90 days/year after probation: 15 full pay, 30 half pay, 45 unpaid.'],
        'Maternity Leave'   => [(int)uaeRule('maternity_leave_days'), 1, '60 days: 45 full pay + 15 half pay.'],
        'Parental Leave'    => [(int)uaeRule('parental_leave_days'), 1, '5 working days within 6 months of child birth (either parent).'],
        'Bereavement Leave' => [(int)uaeRule('bereavement_spouse_days'), 1, '5 days for spouse; 3 days for parent/child/sibling/grandparent/grandchild.'],
        'Emergency Leave'   => [5, 1, 'Company policy emergency leave.'],
        'Study / Exam Leave'=> [(int)uaeRule('study_leave_days'), 1, 'Paid study/exam leave (conditions apply).'],
        'Hajj Leave'        => [(int)uaeRule('hajj_leave_days'), 0, 'Unpaid Hajj leave, once during service (policy/approval).'],
    ];
}
/** Create/update the statutory leave types. Returns [created, updated]. */
function ensureUaeLeaveTypes(): array {
    $created = 0; $updated = 0;
    foreach (uaeLeaveTypeDefaults() as $name => [$days, $paid, $desc]) {
        $row = q1("SELECT id FROM leave_types WHERE LOWER(type_name)=LOWER(?) LIMIT 1", [$name]);
        $data = ['type_name'=>$name,'name'=>$name,'description'=>$desc,'requires_approval'=>1]
            + leaveTypeData((float)$days,(int)$paid); // writes real quota/paid columns (e.g. default_quota), skips generated compat columns
        if ($row) { updateDynamic('leave_types', (int)$row['id'], $data); fixLeavePaid((int)$row['id'],(int)$paid); $updated++; }
        else {
            $data['company_id'] = $_SESSION['company_id'] ?? 1;
            $nid=insertDynamic('leave_types', $data); if($nid) fixLeavePaid((int)$nid,(int)$paid); $created++;
        }
    }
    return [$created, $updated];
}
/**
 * Auto-allocate this year's leave balances for one employee by service
 * length: annual per entitlement helper, sick/maternity/parental/
 * bereavement at statutory days. Existing used days are preserved;
 * remaining is recalculated. Returns number of balance rows written.
 */
function allocateLeaveBalances(int $employeeId, ?int $year = null): int {
    $year = $year ?: (int)date('Y');
    $u = q1("SELECT * FROM users WHERE id=?", [$employeeId]);
    if (!$u) return 0;
    $join = rowFirst($u,['join_date','joining_date','date_of_joining','hire_date','employment_date','start_date']); // missing join date => full 30 annual days
    $written = 0;
    $totCol  = pickWritableCol('leave_balances', ['total_days','total','allocated_days','entitlement_days','balance']);
    $usedCol = pickWritableCol('leave_balances', ['used_days','used','used_leave','taken_days']);
    $remCol  = pickWritableCol('leave_balances', ['remaining_days','remaining','balance','remaining_leave']);
    foreach (q("SELECT * FROM leave_types") as $t) {
        $name = strtolower((string)($t['type_name'] ?? ''));
        if (str_contains($name, 'annual')) $total = annualLeaveEntitlement($join);
        elseif (str_contains($name, 'sick')) {
            // Art.31: paid sick leave only after probation.
            $probEnd = $join ? probationEndDate($join) : null;
            $total = ($probEnd && date('Y-m-d') < $probEnd) ? 0.0 : (float)uaeRule('sick_leave_days');
        }
        elseif (str_contains($name, 'maternity')) {
            $gender = strtolower((string)($u['gender'] ?? ''));
            $total = ($gender !== '' && !str_starts_with($gender,'f')) ? 0.0 : (float)uaeRule('maternity_leave_days');
        }
        elseif (str_contains($name, 'parental') || str_contains($name, 'paternity')) $total = (float)uaeRule('parental_leave_days');
        elseif (str_contains($name, 'bereavement')) $total = (float)uaeRule('bereavement_spouse_days');
        else $total = leaveTypeDays($t);
        $where = 'employee_id=? AND leave_type_id=?' . (hasCol('leave_balances','year') ? ' AND year=?' : '');
        $params = hasCol('leave_balances','year') ? [$employeeId, (int)$t['id'], $year] : [$employeeId, (int)$t['id']];
        $existing = q1("SELECT * FROM leave_balances WHERE $where LIMIT 1", $params);
        $used = $existing ? rowMaxNum($existing,['used_days','used','used_leave','taken_days']) : 0.0;
        $data = ['employee_id'=>$employeeId,'leave_type_id'=>(int)$t['id'],'year'=>$year,
            $totCol=>$total, $usedCol=>$used, $remCol=>max($total - $used, 0)];
        // Same value under every known alias; insertDynamic/updateDynamic keep writable ones.
        foreach (['total_days','total','allocated_days','entitlement_days','default_quota','quota'] as $c) if (!isset($data[$c])) $data[$c] = $total;
        foreach (['used_days','used','used_leave','taken_days'] as $c) if (!isset($data[$c])) $data[$c] = $used;
        foreach (['remaining_days','remaining','remaining_leave'] as $c) if (!isset($data[$c])) $data[$c] = max($total - $used, 0);
        if ($existing) updateDynamic('leave_balances', (int)$existing['id'], $data);
        else insertDynamic('leave_balances', $data);
        $written++;
    }
    return $written;
}
