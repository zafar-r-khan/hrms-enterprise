<?php
declare(strict_types=1);
// Production: never show PHP warnings/notices to users; log them instead.
error_reporting(E_ALL);
ini_set('display_errors','0');
ini_set('display_startup_errors','0');
ini_set('log_errors','1');
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax','secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off']);
    session_start();
}
if(!headers_sent() && php_sapi_name()!=='cli'){
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(self), microphone=(), geolocation=()');
}
/** Neutralise spreadsheet formula injection in CSV cells. */
function csvSafe($v){ $s=is_scalar($v)?(string)$v:json_encode($v); return preg_match('/^[=+\-@\t\r]/',$s)?"'".$s:$s; }
// NOTE: do NOT require the legacy db.php here -- it also defines a db()
// function, which fatals with "Cannot redeclare db()". Load only the legacy
// config (DB_* constants) and create our own PDO on the same database.
// Works both at web root (htdocs/, app files beside config.php) and in a
// subfolder (htdocs/v2/, config.php one level up): first existing wins.
define('APP_ROOT_DIR', dirname(__DIR__));
$GLOBALS['__hrms_config_path'] = null;
if (!defined('DB_HOST')) {
    $candidates = [
        __DIR__.'/../../config.php',          // htdocs/v2/inc -> htdocs/config.php
        __DIR__.'/../config.php',             // htdocs/inc    -> htdocs/config.php
        dirname(__DIR__).'/config.php',       // app root (same as above, explicit)
        APP_ROOT_DIR.'/config.php',
        __DIR__.'/config.php',                // inc/config.php (fallback)
        './config.php',                       // cwd-relative (last resort)
        (getcwd() ?: '.').'/config.php',
    ];
    $seen = [];
    foreach ($candidates as $cfg) {
        $real = realpath($cfg);
        if ($real === false || isset($seen[$real])) continue;
        $seen[$real] = true;
        if (is_file($real)) {
            $GLOBALS['__hrms_config_path'] = $real;
            require_once $real;
            break;
        }
    }
} else {
    // DB constants already defined (e.g. included by legacy code): still
    // locate config.php so web-root-relative paths below resolve correctly.
    foreach ([__DIR__.'/../../config.php', __DIR__.'/../config.php', dirname(__DIR__).'/config.php'] as $cfg) {
        $real = realpath($cfg);
        if ($real !== false && is_file($real)) { $GLOBALS['__hrms_config_path'] = $real; break; }
    }
}
/** Filesystem dir of the web root (where config.php + uploads/ live). */
function webRootDir(): string {
    $cfg = $GLOBALS['__hrms_config_path'] ?? null;
    return $cfg ? dirname($cfg) : APP_ROOT_DIR;
}
/** URL prefix from this app's pages back to the web root: '' at root, '../' in /v2/. */
function webRootPrefix(): string {
    $app = realpath(APP_ROOT_DIR) ?: APP_ROOT_DIR;
    $web = realpath(webRootDir()) ?: webRootDir();
    if ($app === $web) return '';
    if (dirname($app) === $web) return '../';
    return '';
}
/** Filesystem upload dir under web-root uploads/, created if needed. */
function uploadDir(string $sub = 'documents'): string {
    $dir = webRootDir().'/uploads/'.trim($sub, '/').'/';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    return $dir;
}
/**
 * Browser URL for a stored file path (e.g. 'uploads/documents/x.pdf',
 * '../uploads/...', '/uploads/...'), correct at root and in /v2/.
 * Absolute URLs / data URIs pass through unchanged.
 */
function fileUrl($path): string {
    $p = trim((string)($path ?? ''));
    if ($p === '') return '';
    if (preg_match('#^(https?:)?//#i', $p) || str_starts_with($p, 'data:')) return $p;
    $p = ltrim(str_replace('\\', '/', $p), '/');
    while (str_starts_with($p, '../') || str_starts_with($p, './')) $p = substr($p, strpos($p, '/') + 1);
    return webRootPrefix().$p;
}
// Company timezone: UAE by default (hosting server clock is not UAE time, which
// made the dashboard greet "Good morning" in the Dubai evening). A timezone
// saved in Settings (v2_settings.timezone, else companies.timezone) overrides
// this in appTimezone() below, which runs at the end of this bootstrap.
date_default_timezone_set('Asia/Dubai');
function db(): PDO {
    static $pdo=null;
    if ($pdo instanceof PDO) return $pdo;
    $host=defined('DB_HOST')?DB_HOST:'localhost';
    $name=defined('DB_NAME')?DB_NAME:'';
    $user=defined('DB_USER')?DB_USER:'';
    $pass=defined('DB_PASS')?DB_PASS:'';
    $pdo=new PDO("mysql:host=$host;dbname=$name;charset=utf8mb4",$user,$pass,[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES=>false,
    ]);
    // Store/retrieve timestamps in UTC; dtFmt() displays Asia/Dubai.
    try{ $pdo->exec("SET time_zone='+00:00'"); }catch(Throwable $e){}
    return $pdo;
}
function e($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function q(string $sql, array $p=[]): array { $s=db()->prepare($sql); $s->execute($p); return $s->fetchAll(PDO::FETCH_ASSOC); }
function q1(string $sql, array $p=[]): ?array { $r=q($sql,$p); return $r[0] ?? null; }
function qv(string $sql, array $p=[]) { $s=db()->prepare($sql); $s->execute($p); $v=$s->fetchColumn(); return $v===false?0:$v; }
function x(string $sql, array $p=[]): bool { $s=db()->prepare($sql); return $s->execute($p); }
/**
 * Single source of truth for the employee headcount shown on the dashboard
 * (hero, Total Employees card, department distribution, percentages).
 * An "employee" is role='employee' AND status='active' -- super_admin,
 * admin and hr accounts are never counted. Every dashboard figure that
 * describes the workforce must use this definition so the numbers on one
 * screen can never disagree with each other.
 */
function activeEmployeeWhere(string $alias=''): string {
    $p=$alias!==''?$alias.'.':'';
    return $p."role='employee' AND ".$p."status='active'";
}
function activeEmployeeCount(): int {
    static $count=null; // one value per request: hero and card always match
    if($count===null) $count=(int)qv("SELECT COUNT(*) FROM users WHERE ".activeEmployeeWhere());
    return $count;
}
function tableExists(string $t): bool { try { return (int)qv("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?",[$t])>0; } catch(Throwable $e){ return false; } }
function columnInfo(string $t): array {
    static $cache=[];
    if (isset($cache[$t])) return $cache[$t];
    try { $cache[$t]=q("SHOW FULL COLUMNS FROM `$t`"); } catch(Throwable $e){ $cache[$t]=[]; }
    return $cache[$t];
}
function columns(string $t): array { return array_column(columnInfo($t),'Field'); }
function hasCol(string $t,string $c): bool { return in_array($c,columns($t),true); }
/** Columns that may appear in INSERT/UPDATE (excludes generated/virtual/stored compat columns). */
function writableColumns(string $t): array {
    $out=[];
    foreach (columnInfo($t) as $c) {
        $extra=strtoupper((string)($c['Extra']??''));
        if (str_contains($extra,'GENERATED')||str_contains($extra,'VIRTUAL')||str_contains($extra,'STORED')) continue;
        $out[]=$c['Field'];
    }
    return $out;
}
/** First candidate column that exists (real schema name first), else the first candidate. */
function pickCol(string $t,array $candidates): string {
    $cols=columns($t);
    foreach ($candidates as $c) if (in_array($c,$cols,true)) return $c;
    return $candidates[0];
}
/** Like pickCol but only writable columns (for INSERT/UPDATE targets). */
function pickWritableCol(string $t,array $candidates): string {
    $cols=writableColumns($t);
    foreach ($candidates as $c) if (in_array($c,$cols,true)) return $c;
    return pickCol($t,$candidates);
}
/**
 * Insert only writable, existing columns. Alias pairs are de-duplicated so a
 * generated compatibility column (e.g. leave_requests.user_id) is never written
 * when the real column (employee_id) is present.
 */
function insertDynamic(string $table,array $data): int {
    $writable=writableColumns($table);
    foreach ([['employee_id','user_id'],['program_id','training_id'],['type_name','name'],
              ['recipient_id','receiver_id'],['uploaded_at','created_at']] as [$real,$alias]) {
        if (array_key_exists($real,$data) && array_key_exists($alias,$data)
            && in_array($real,$writable,true) && !in_array($alias,$writable,true)) unset($data[$alias]);
        elseif (array_key_exists($real,$data) && array_key_exists($alias,$data)
            && in_array($real,$writable,true) && in_array($alias,$writable,true)
            && $table!=='users') unset($data[$alias]); // prefer the real column name
    }
    $data=array_intersect_key($data,array_flip($writable));
    $data=array_filter($data,fn($v)=>$v!==''&&$v!==null);
    if(!$data) return 0;
    $c=implode(',',array_map(fn($k)=>"`$k`",array_keys($data)));
    $ph=implode(',',array_fill(0,count($data),'?'));
    x("INSERT INTO `$table`($c) VALUES($ph)",array_values($data));
    return (int)db()->lastInsertId();
}
function updateDynamic(string $table,int $id,array $data): void {
    $writable=writableColumns($table);
    $data=array_intersect_key($data,array_flip($writable));
    unset($data['id']);
    if(!$data) return;
    $sets=implode(',',array_map(fn($k)=>"`$k`=?",array_keys($data)));
    x("UPDATE `$table` SET $sets WHERE id=?",[...array_values($data),$id]);
}

/** Enum/set values of a column, [] if not enum. */
function enumValues(string $table,string $col): array {
    foreach(columnInfo($table) as $c) if($c['Field']===$col){
        if(preg_match_all("/'((?:[^']|'')*)'/",(string)$c['Type'],$m)) return array_map(fn($v)=>str_replace("''","'",$v),$m[1]);
        return [];
    }
    return [];
}
function columnType(string $table,string $col): string {
    foreach(columnInfo($table) as $c) if($c['Field']===$col) return strtolower((string)$c['Type']);
    return '';
}
/** Pick a representation of $wanted that an enum column actually accepts. */
function enumPick(string $table,string $col,array $wanted){
    $vals=enumValues($table,$col); if(!$vals) return $wanted[0]??null;
    foreach($wanted as $w) foreach($vals as $v) if(strcasecmp((string)$v,(string)$w)===0) return $v;
    return $vals[0];
}
function truthyVal($v): bool {
    if(is_bool($v)) return $v; if(is_numeric($v)) return (float)$v!=0.0;
    return in_array(strtolower(trim((string)$v)),['1','yes','true','paid','y','on','active'],true);
}
/**
 * Raw insert: only writable existing columns, NO alias de-duplication and
 * 0/'0'/false are kept (insertDynamic drops them and may drop the real
 * owner column when a compat alias is also writable — that silently broke
 * clock-in / device add on the live schema).
 */
function insertRaw(string $table,array $data): int {
    $data=array_intersect_key($data,array_flip(writableColumns($table)));
    $data=array_filter($data,fn($v)=>$v!==null&&$v!=='');
    if(!$data){ x("INSERT INTO `$table` () VALUES ()"); return (int)db()->lastInsertId(); }
    $c=implode(',',array_map(fn($k)=>"`$k`",array_keys($data)));
    $ph=implode(',',array_fill(0,count($data),'?'));
    x("INSERT INTO `$table`($c) VALUES($ph)",array_values($data));
    return (int)db()->lastInsertId();
}
function updateRaw(string $table,int $id,array $data): void {
    $data=array_intersect_key($data,array_flip(writableColumns($table)));
    unset($data['id']); if(!$data) return;
    $sets=implode(',',array_map(fn($k)=>"`$k`=?",array_keys($data)));
    x("UPDATE `$table` SET $sets WHERE id=?",[...array_values($data),$id]);
}
/** Try insert attempts in order (full -> minimal). Returns [newId, lastError]. */
function insertProgressive(string $table,array $attempts): array {
    $err='';
    foreach($attempts as $data){
        try{ $id=insertRaw($table,$data); if($id) return [$id,'']; }
        catch(Throwable $e){ $err=$e->getMessage(); }
    }
    return [0,$err];
}
/** Fill NOT NULL/no-default columns with sane guesses so a minimal insert can succeed. */
function fillRequired(string $table,array $data,array $hints=[]): array {
    foreach(columnInfo($table) as $c){
        $f=$c['Field']; $extra=strtoupper((string)($c['Extra']??''));
        if($f==='id'||str_contains($extra,'AUTO_INCREMENT')||str_contains($extra,'GENERATED')) continue;
        if(array_key_exists($f,$data)&&$data[$f]!==null&&$data[$f]!=='') continue;
        if(strtoupper((string)($c['Null']??''))!=='NO'||($c['Default']??null)!==null) continue;
        if(array_key_exists($f,$hints)){ $data[$f]=$hints[$f]; continue; }
        $t=strtolower((string)$c['Type']);
        if(str_starts_with($t,'enum')||str_starts_with($t,'set')){ $v=enumValues($table,$f); $data[$f]=$v[0]??''; }
        elseif(str_contains($t,'datetime')||str_contains($t,'timestamp')) $data[$f]=gmdate('Y-m-d H:i:s');
        elseif(str_contains($t,'date')) $data[$f]=date('Y-m-d');
        elseif(str_contains($t,'time')) $data[$f]=date('H:i:s');
        elseif(preg_match('/int|decimal|float|double|year/',$t)) $data[$f]=preg_match('/company|branch/',$f)?1:0;
        elseif(preg_match('/allowance|deduction|json|breakdown/',$f)||str_contains($t,'json')) $data[$f]='{}'; // longtext CHECK json_valid NOT NULL
        else $data[$f]='-';
    }
    return $data;
}

/** First non-empty value among candidate keys in a row. */
function rowFirst(array $row,array $candidates,$default=null){
    foreach($candidates as $c) if(array_key_exists($c,$row)&&$row[$c]!==null&&$row[$c]!==''&&$row[$c]!=='0000-00-00') return $row[$c];
    return $default;
}
/** Largest numeric value among candidate keys (generated compat columns often read 0 and shadow the real quota column). */
function rowMaxNum(array $row,array $candidates): float{
    $m=0.0; foreach($candidates as $c) if(isset($row[$c])&&is_numeric($row[$c])) $m=max($m,(float)$row[$c]); return $m;
}
function leaveDaysCols(): array { return ['days_per_year','allocated_days','default_days','default_quota','quota','total_days','entitlement_days','days','leave_days','annual_days']; }
/** Candidate day-count columns on leave_requests (real name varies by schema). */
function leaveRequestDaysCols(): array { return ['total_days','days','duration_days','duration','leave_days','number_of_days','no_of_days','days_count','total_day','requested_days']; }
/**
 * Days for a leave request row. The live table may store the count under a
 * different column name (or not at all for legacy rows), so reading only
 * total_days showed a blank Days cell. Fall back to the inclusive
 * start_date..end_date span, which is always present.
 */
function leaveRequestDays(array $r): float {
    $v=rowMaxNum($r,leaveRequestDaysCols());
    if($v>0) return $v;
    $s=strtotime(substr((string)($r['start_date']??''),0,10));
    $e=strtotime(substr((string)($r['end_date']??''),0,10));
    if($s&&$e&&$e>=$s) return (float)((int)(($e-$s)/86400)+1);
    return 0.0;
}
/** Display form: '3' not '3.0', '—' only when truly unknown. */
function leaveRequestDaysFmt(array $r): string {
    $d=leaveRequestDays($r);
    if($d<=0) return '—';
    return rtrim(rtrim(number_format($d,1,'.',''),'0'),'.');
}
/** Day count under every candidate column; insertDynamic keeps only writable ones. */
function leaveRequestDaysData(float $days): array {
    $d=[]; foreach(leaveRequestDaysCols() as $c) $d[$c]=$days; return $d;
}
function leavePaidCols(): array { return ['is_paid','paid','paid_leave','is_paid_leave','payment_type','pay_type','paid_status','is_paid_type']; }
function leaveTypeDays(array $t): float { return rowMaxNum($t,leaveDaysCols()); }
function leaveTypePaid(array $t): bool {
    // Explicit admin override (set when the DB column refuses every representation).
    if(!empty($t['id'])){ $ov=getSetting('leave_paid_'.(int)$t['id']); if($ov!==null&&$ov!=='') return truthyVal($ov); }
    foreach($t as $k=>$v){
        if($v===null||$v==='') continue;
        $lk=strtolower((string)$k);
        if(in_array($lk,leavePaidCols(),true)||preg_match('/paid|pay_type|payment/',$lk)){
            if(truthyVal($v)) return true;
            if(strtolower(trim((string)$v))==='paid') return true;
        }
        // A type/category column literally storing 'paid'.
        if(in_array($lk,['type','category','leave_category'],true)&&strtolower(trim((string)$v))==='paid') return true;
    }
    // UAE statutory types are Paid (Hajj is the unpaid exception) even if a
    // legacy paid column stored a value we cannot read.
    $nm=strtolower(trim((string)($t['type_name']??$t['name']??'')));
    if($nm!=='' && !str_contains($nm,'hajj') && preg_match('/annual|sick|maternity|parental|paternity|bereavement|emergency|study|exam/', $nm)) return true;
    return false;
}
/** Correct representation of paid/unpaid for one specific column (enum-aware). */
function paidValueFor(string $col,int $paid){
    $vals=enumValues('leave_types',$col);
    if($vals) return enumPick('leave_types',$col,$paid?['paid','Paid','yes','Yes','1','true','Y']:['unpaid','Unpaid','no','No','0','false','N']);
    $t=columnType('leave_types',$col);
    if(preg_match('/int|decimal|float|double|bit/',$t)) return $paid?1:0;
    if(preg_match('/payment|pay_type|category|^type$/',$col)) return $paid?'paid':'unpaid';
    return $paid?'yes':'no';
}
/**
 * Days under every candidate column; paid under every writable paid-ish
 * column in the representation that column accepts (enum 'paid', tinyint 1,
 * varchar 'yes'...). Previously int 1 was written everywhere, which an
 * enum('paid','unpaid')/varchar column silently stored as ''/'0', so every
 * type displayed Unpaid despite editing.
 */
function leaveTypeData(float $days,int $paid): array {
    $d=[]; foreach(leaveDaysCols() as $c) $d[$c]=$days;
    $writable=writableColumns('leave_types');
    foreach($writable as $c){
        $lc=strtolower($c);
        if(in_array($lc,leavePaidCols(),true)||preg_match('/paid|pay_type|payment/',$lc)) $d[$c]=paidValueFor($c,$paid);
    }
    foreach(leavePaidCols() as $c) if(!array_key_exists($c,$d)) $d[$c]=$paid?1:0;
    return $d;
}
/**
 * After add/edit/seed: re-read the row; if paid still does not match, try
 * each paid column individually with alternative representations, and as a
 * last resort record an explicit override so display/edit always match
 * what the admin chose. Returns true when the stored row reads correctly.
 */
function fixLeavePaid(int $typeId,int $paid): bool {
    $row=q1("SELECT * FROM leave_types WHERE id=?",[$typeId]);
    if(!$row) return false;
    // Clear any stale override first so we judge the real column.
    try{ x("DELETE FROM v2_settings WHERE setting_key=?",['leave_paid_'.$typeId]); }catch(Throwable $e){}
    if(leaveTypePaid($row)===(bool)$paid) return true;
    foreach(writableColumns('leave_types') as $c){
        $lc=strtolower($c);
        if(!(in_array($lc,leavePaidCols(),true)||preg_match('/paid|pay_type|payment/',$lc))) continue;
        foreach(array_unique([paidValueFor($c,$paid),$paid?1:0,$paid?'paid':'unpaid',$paid?'yes':'no',(string)($paid?1:0)],SORT_REGULAR) as $v){
            try{ updateRaw('leave_types',$typeId,[$c=>$v]); }catch(Throwable $e){ continue; }
            $row=q1("SELECT * FROM leave_types WHERE id=?",[$typeId]);
            if($row&&leaveTypePaid($row)===(bool)$paid) return true;
        }
    }
    try{ setSetting('leave_paid_'.$typeId,(string)$paid); }catch(Throwable $e){}
    $row=q1("SELECT * FROM leave_types WHERE id=?",[$typeId]);
    return $row&&leaveTypePaid($row)===(bool)$paid;
}
/** SQL expression = greatest of existing candidate columns (for balance totals shadowed by a 0 compat column). */
function greatestColExpr(string $table,array $candidates,string $prefix=''): string {
    $cols=array_values(array_intersect($candidates,columns($table)));
    if(!$cols) return '0';
    $parts=array_map(fn($c)=>"COALESCE({$prefix}`$c`,0)",$cols);
    return count($parts)===1?$parts[0]:'GREATEST('.implode(',',$parts).')';
}
/**
 * Display a stored DB timestamp in company timezone (Asia/Dubai default).
 * DB CURRENT_TIMESTAMP values are stored in server time (UTC on this host),
 * so naive values are interpreted as UTC and converted; previously they
 * were shown raw, e.g. 02:15 PM UTC instead of 06:15 PM Dubai.
 */
function dtFmt($v,string $format='d M Y, h:i A'): string {
    if(!$v||$v==='0000-00-00 00:00:00'||$v==='0000-00-00') return '—';
    try{
        $dt=new DateTime((string)$v,new DateTimeZone('UTC'));
        $dt->setTimezone(new DateTimeZone(appTimezone()));
        return $dt->format($format);
    }catch(Throwable $e){ return (string)$v; }
}
/** Attendance owner/date/check-in column names that actually exist. */
function attOwnerCol(): string { return pickCol('attendance',['employee_id','user_id']); }
function attDateCol(): string { return pickCol('attendance',['attendance_date','date','att_date','work_date']); }
function attInCol(): string { return pickCol('attendance',['check_in','clock_in','in_time','time_in','checkin']); }
function attOutCol(): string { return pickCol('attendance',['check_out','clock_out','out_time','time_out','checkout']); }
function attRowVal(array $r,array $cands,$def=null){ return rowFirst($r,$cands,$def); }
function csrf(): string { if(empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function csrfField(): string { return '<input type="hidden" name="csrf" value="'.e(csrf()).'">'; }
function csrfCheck(): void { if(($_SERVER['REQUEST_METHOD']??'')==='POST' && !hash_equals($_SESSION['csrf']??'', $_POST['csrf']??'')){ http_response_code(419); exit(t('Invalid security token. Please go back and try again.')); } }
function flash(string $type,string $msg): void { $_SESSION['flash'][]=['type'=>$type,'msg'=>$msg]; }
function redirect(string $url): void { header('Location: '.$url); exit; }
function money($v): string { return 'AED '.number_format(allowanceAmount($v),2); }
/** Numeric amount from a plain number OR a JSON/text allowances value.
 *  Some live schemas store allowances as JSON ({"housing":1000,...} /
 *  {"total":1500}) or text; (float) on that reads 0, so parse it. */
function allowanceAmount($v): float {
    if(is_numeric($v)) return (float)$v;
    if(is_array($v)){ if(isset($v['total'])&&is_numeric($v['total'])) return (float)$v['total'];
        $sum=0.0; foreach($v as $x) $sum+=allowanceAmount($x); return $sum; }
    $t=trim((string)($v??'')); if($t==='') return 0.0;
    $j=json_decode($t,true); if(is_array($j)) return allowanceAmount($j);
    if(is_numeric($j)) return (float)$j;
    return is_numeric(str_replace([',','AED',' '],'',$t))?(float)str_replace([',','AED',' '],'',$t):0.0;
}
function dFmt($d): string { if(!$d || $d==='0000-00-00') return '—'; $t=strtotime((string)$d); return $t?date('d M Y',$t):e($d); }
function initials(?string $name): string { $p=preg_split('/\s+/',trim((string)$name))?:[]; $s=''; foreach(array_slice($p,0,2) as $w) $s.=strtoupper(substr((string)$w,0,1)); return $s?:'U'; }
function badge(string $text,string $kind='indigo'): string { return '<span class="badge badge-'.e($kind).'">'.e($text).'</span>'; }
function statusBadge($s): string { $s=strtolower(trim((string)($s??''))); $s=str_replace([' ','-'],'_',$s); if(in_array($s,['withdraw','withdrawal','candidate_withdrawn','application_withdrawn','with_drawn'],true)) $s='withdrawn'; $map=['active'=>'green','approved'=>'green','present'=>'green','paid'=>'green','valid'=>'green','completed'=>'green','pending'=>'amber','late'=>'amber','expiring_soon'=>'amber','processing'=>'amber','in_progress'=>'amber','rejected'=>'red','absent'=>'red','expired'=>'red','inactive'=>'grey','cancelled'=>'grey','draft'=>'grey','open'=>'indigo','closed'=>'grey','hired'=>'green','shortlisted'=>'amber','interview'=>'indigo','selected'=>'green','submitted'=>'amber','invited'=>'indigo','scheduled'=>'amber','withdrawn'=>'grey']; return badge(t(ucwords(str_replace('_',' ',$s?:'—'))), $map[$s]??'indigo'); }
function expiryBadge($date): string { if(!$date) return badge(t('Not set'),'grey'); $days=(int)floor((strtotime((string)$date)-strtotime(date('Y-m-d')))/86400); if($days<0) return badge(translateText('Expired '.abs($days).'d ago'),'red'); if($days<=30) return badge(translateText('Expires in '.$days.'d'),'amber'); if($days<=90) return badge(translateText('Expires in '.$days.'d'),'indigo'); return badge(t('Valid'),'green'); }
function avatar(array $u,string $cls='avatar'): string { if(!empty($u['profile_picture'])) return '<img class="'.e($cls).'" src="'.e(fileUrl($u['profile_picture'])).'" alt="">'; return '<span class="'.e($cls).' avatar-fallback">'.e(initials($u['name']??null)).'</span>'; }
function emptyState(string $title,string $msg=''): string { $ic='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5M8.5 11h5"/></svg>'; return '<div class="empty"><div class="empty-icon">'.$ic.'</div><h3>'.e(t($title)).'</h3>'.($msg?'<p>'.e(t($msg)).'</p>':'').'</div>'; }
function post(string $k,$def='') { return $_POST[$k] ?? $def; }
function get(string $k,$def='') { return $_GET[$k] ?? $def; }
/** Display name for the signed-in user, tolerant of legacy-site sessions. */
function displayName(): string {
    $n=$_SESSION['user_name']??$_SESSION['name']??null;
    if ($n===null || trim((string)$n)==='') {
        $email=(string)($_SESSION['user_email']??$_SESSION['email']??'');
        $n=$email!==''?explode('@',$email)[0]:'User';
    }
    return (string)$n;
}
function timezoneOptions(): array {
    return ['Asia/Dubai'=>'Asia/Dubai (UAE, UTC+4)','Asia/Muscat'=>'Asia/Muscat (Oman, UTC+4)',
      'Asia/Riyadh'=>'Asia/Riyadh (Saudi Arabia, UTC+3)','Asia/Qatar'=>'Asia/Qatar (UTC+3)',
      'Asia/Karachi'=>'Asia/Karachi (Pakistan, UTC+5)','Asia/Kolkata'=>'Asia/Kolkata (India, UTC+5:30)',
      'Asia/Dhaka'=>'Asia/Dhaka (Bangladesh, UTC+6)','Asia/Manila'=>'Asia/Manila (Philippines, UTC+8)',
      'Europe/London'=>'Europe/London','UTC'=>'UTC'];
}
function isValidTimezone($tz): bool { return is_string($tz) && $tz!=='' && in_array($tz, timezone_identifiers_list(), true); }
function getSetting(string $key, $default=null) {
    try {
        if (!tableExists('v2_settings')) return $default;
        $v=qv("SELECT setting_value FROM v2_settings WHERE setting_key=?",[$key]);
        return ($v===0||$v===null||$v==='') ? $default : $v;
    } catch(Throwable $e){ return $default; }
}
function setSetting(string $key, string $value): void {
    ensureV2Tables();
    x("INSERT INTO v2_settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)",[$key,$value]);
}
/** Saved company timezone (Settings), else companies.timezone, else Asia/Dubai. Also applies it. */
function appTimezone(): string {
    static $tz=null;
    if ($tz!==null) return $tz;
    $tz='Asia/Dubai';
    $saved=getSetting('timezone');
    if (isValidTimezone($saved)) $tz=$saved;
    else {
        try {
            if (hasCol('companies','timezone')) {
                $c=qv("SELECT timezone FROM companies ORDER BY id LIMIT 1");
                if (isValidTimezone($c)) $tz=$c;
            }
        } catch(Throwable $e){}
    }
    date_default_timezone_set($tz);
    return $tz;
}
function greeting(): string {
    appTimezone();
    $hour=(int)date('H');
    return t($hour<12 ? 'Good morning' : ($hour<17 ? 'Good afternoon' : 'Good evening'));
}
function ensureV2Tables(): void {
    static $done=false; if($done) return; $done=true;
    $sql=[
    "CREATE TABLE IF NOT EXISTS v2_holidays (id INT AUTO_INCREMENT PRIMARY KEY, company_id INT NULL, name VARCHAR(150) NOT NULL, holiday_date DATE NOT NULL, type VARCHAR(50) DEFAULT 'Public', description TEXT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
    "CREATE TABLE IF NOT EXISTS v2_tasks (id INT AUTO_INCREMENT PRIMARY KEY, company_id INT NULL, title VARCHAR(200) NOT NULL, description TEXT NULL, assigned_to INT NOT NULL, assigned_by INT NULL, priority VARCHAR(20) DEFAULT 'medium', status VARCHAR(30) DEFAULT 'pending', due_date DATE NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)",
    "CREATE TABLE IF NOT EXISTS v2_expenses (id INT AUTO_INCREMENT PRIMARY KEY, company_id INT NULL, user_id INT NOT NULL, category VARCHAR(80) NOT NULL, amount DECIMAL(12,2) NOT NULL DEFAULT 0, expense_date DATE NULL, description TEXT NULL, receipt_path VARCHAR(255) NULL, status VARCHAR(30) DEFAULT 'pending', approved_by INT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
    "CREATE TABLE IF NOT EXISTS v2_loans (id INT AUTO_INCREMENT PRIMARY KEY, company_id INT NULL, user_id INT NOT NULL, amount DECIMAL(12,2) NOT NULL DEFAULT 0, monthly_deduction DECIMAL(12,2) NOT NULL DEFAULT 0, start_date DATE NULL, reason TEXT NULL, status VARCHAR(30) DEFAULT 'pending', approved_by INT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
    "CREATE TABLE IF NOT EXISTS v2_grievances (id INT AUTO_INCREMENT PRIMARY KEY, company_id INT NULL, user_id INT NOT NULL, category VARCHAR(80) DEFAULT 'General', subject VARCHAR(200) NOT NULL, description TEXT NULL, priority VARCHAR(20) DEFAULT 'medium', status VARCHAR(30) DEFAULT 'open', assigned_to INT NULL, resolution TEXT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)",
    "CREATE TABLE IF NOT EXISTS v2_settings (id INT AUTO_INCREMENT PRIMARY KEY, setting_key VARCHAR(120) NOT NULL UNIQUE, setting_value TEXT NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)",
    "CREATE TABLE IF NOT EXISTS biometric_devices (id INT AUTO_INCREMENT PRIMARY KEY, company_id INT NULL, branch_id INT NULL, device_name VARCHAR(150) NOT NULL, name VARCHAR(150) NULL, ip_address VARCHAR(64) NULL, port INT NOT NULL DEFAULT 4370, serial_no VARCHAR(100) NULL, serial_number VARCHAR(100) NULL, device_type VARCHAR(50) DEFAULT 'ZKTeco', type VARCHAR(50) NULL, location VARCHAR(150) NULL, status VARCHAR(30) DEFAULT 'active', last_sync DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)",
    "CREATE TABLE IF NOT EXISTS biometric_punches (id INT AUTO_INCREMENT PRIMARY KEY, company_id INT NULL, device_id INT NULL, device_sn VARCHAR(100) NULL, pin VARCHAR(50) NOT NULL, employee_id INT NULL, user_id INT NULL, punch_time DATETIME NOT NULL, punch_type VARCHAR(30) NULL, status VARCHAR(30) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_pin_time (pin,punch_time))",
    "CREATE TABLE IF NOT EXISTS v2_email_templates (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, subject VARCHAR(200) NULL, body TEXT NULL, is_active TINYINT DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
    "CREATE TABLE IF NOT EXISTS v2_salary_history (id INT AUTO_INCREMENT PRIMARY KEY, company_id INT NULL, employee_id INT NOT NULL, user_id INT NULL, basic_salary DECIMAL(12,2) NOT NULL DEFAULT 0, housing_allowance DECIMAL(12,2) NOT NULL DEFAULT 0, transport_allowance DECIMAL(12,2) NOT NULL DEFAULT 0, other_allowances DECIMAL(12,2) NOT NULL DEFAULT 0, allowances DECIMAL(12,2) NOT NULL DEFAULT 0, gross_salary DECIMAL(12,2) NOT NULL DEFAULT 0, fixed_deductions DECIMAL(12,2) NOT NULL DEFAULT 0, net_salary DECIMAL(12,2) NOT NULL DEFAULT 0, old_gross DECIMAL(12,2) NOT NULL DEFAULT 0, increment_amount DECIMAL(12,2) NOT NULL DEFAULT 0, increment_percent DECIMAL(8,2) NOT NULL DEFAULT 0, change_type VARCHAR(30) DEFAULT 'increment', effective_date DATE NOT NULL, reason VARCHAR(255) NULL, created_by INT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_emp_eff (employee_id,effective_date))",
    "CREATE TABLE IF NOT EXISTS v2_deductions (id INT AUTO_INCREMENT PRIMARY KEY, company_id INT NULL, employee_id INT NOT NULL, user_id INT NULL, deduction_type VARCHAR(80) DEFAULT 'Other', amount DECIMAL(12,2) NOT NULL DEFAULT 0, deduction_date DATE NOT NULL, reason VARCHAR(255) NULL, status VARCHAR(30) DEFAULT 'pending', created_by INT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_emp_date (employee_id,deduction_date))",
    "CREATE TABLE IF NOT EXISTS v2_transfers (id INT AUTO_INCREMENT PRIMARY KEY, company_id INT NULL, employee_id INT NOT NULL, user_id INT NULL, change_type VARCHAR(30) DEFAULT 'transfer', from_branch_id INT NULL, to_branch_id INT NULL, from_branch VARCHAR(150) NULL, to_branch VARCHAR(150) NULL, from_department VARCHAR(150) NULL, to_department VARCHAR(150) NULL, from_designation VARCHAR(150) NULL, to_designation VARCHAR(150) NULL, effective_date DATE NOT NULL, reason VARCHAR(255) NULL, created_by INT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_emp_eff (employee_id,effective_date))",
    "CREATE TABLE IF NOT EXISTS v2_clearance (id INT AUTO_INCREMENT PRIMARY KEY, company_id INT NULL, employee_id INT NOT NULL, item_key VARCHAR(60) NOT NULL, status VARCHAR(20) DEFAULT 'pending', note VARCHAR(255) NULL, done_by INT NULL, done_at DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_emp_item (employee_id,item_key))",
    "CREATE TABLE IF NOT EXISTS asset_assignments (id INT AUTO_INCREMENT PRIMARY KEY, asset_id INT NOT NULL, employee_id INT NOT NULL, user_id INT NULL, assigned_date DATE NULL, assigned_by INT NULL, return_date DATE NULL, condition_notes VARCHAR(255) NULL, status VARCHAR(30) DEFAULT 'assigned', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
    "CREATE TABLE IF NOT EXISTS company_assets (id INT AUTO_INCREMENT PRIMARY KEY, company_id INT NULL, name VARCHAR(150) NOT NULL, asset_name VARCHAR(150) NULL, category VARCHAR(80) NULL, serial_number VARCHAR(100) NULL, purchase_date DATE NULL, purchase_cost DECIMAL(12,2) NULL, status VARCHAR(30) DEFAULT 'available', location VARCHAR(150) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
    "CREATE TABLE IF NOT EXISTS v2_payslip_runs (id INT AUTO_INCREMENT PRIMARY KEY, month INT NOT NULL, year INT NOT NULL, generated INT DEFAULT 0, skipped INT DEFAULT 0, total_net DECIMAL(14,2) DEFAULT 0, overwrite TINYINT DEFAULT 0, source VARCHAR(30) DEFAULT 'manual', run_by INT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
    "CREATE TABLE IF NOT EXISTS v2_email_queue (id INT AUTO_INCREMENT PRIMARY KEY, employee_id INT NULL, month INT NULL, year INT NULL, kind VARCHAR(40) DEFAULT 'payslip', to_email VARCHAR(190) NOT NULL, subject VARCHAR(255) NULL, body TEXT NULL, status VARCHAR(20) DEFAULT 'queued', attempts INT DEFAULT 0, error VARCHAR(255) NULL, sent_at DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_status (status))",
    "CREATE TABLE IF NOT EXISTS processed_salary (id INT AUTO_INCREMENT PRIMARY KEY, employee_id INT NOT NULL, month INT NOT NULL, year INT NOT NULL, basic_salary DECIMAL(12,2) DEFAULT 0, allowances LONGTEXT NOT NULL, overtime DECIMAL(12,2) DEFAULT 0, deductions LONGTEXT NOT NULL, net_salary DECIMAL(12,2) DEFAULT 0, status VARCHAR(30) DEFAULT 'processed', processed_by INT NULL, processed_at DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_emp_month_year (employee_id,month,year), CONSTRAINT chk_ps_allow_json CHECK (JSON_VALID(allowances)), CONSTRAINT chk_ps_ded_json CHECK (JSON_VALID(deductions)))",
    "CREATE TABLE IF NOT EXISTS payslips (id INT AUTO_INCREMENT PRIMARY KEY, payroll_id INT NOT NULL, employee_id INT NOT NULL, month INT NOT NULL, year INT NOT NULL, basic_salary DECIMAL(12,2) DEFAULT 0, allowances LONGTEXT NOT NULL, overtime DECIMAL(12,2) DEFAULT 0, deductions LONGTEXT NOT NULL, net_salary DECIMAL(12,2) DEFAULT 0, status VARCHAR(30) DEFAULT 'generated', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_emp_month_year (employee_id,month,year), CONSTRAINT chk_sl_allow_json CHECK (JSON_VALID(allowances)), CONSTRAINT chk_sl_ded_json CHECK (JSON_VALID(deductions)), CONSTRAINT fk_payslips_payroll FOREIGN KEY (payroll_id) REFERENCES processed_salary(id) ON DELETE CASCADE)",
    ];
    foreach($sql as $s){ try{ db()->exec($s); }catch(Throwable $e){} }
    seedUaeHolidays2026();
}
function seedUaeHolidays2026(): void {
    try{
        if(getSetting('seeded_holidays_2026')==='1') return;
        $tent='Tentative — subject to moon sighting / official announcement.';
        $rows=[
          ['New Year\'s Day','2026-01-01','Public','UAE public holiday.'],
          ['Eid Al Fitr','2026-03-20','Public',$tent],['Eid Al Fitr','2026-03-21','Public',$tent],['Eid Al Fitr','2026-03-22','Public',$tent],
          ['Arafat Day','2026-05-26','Public',$tent],
          ['Eid Al Adha','2026-05-27','Public',$tent],['Eid Al Adha','2026-05-28','Public',$tent],['Eid Al Adha','2026-05-29','Public',$tent],
          ['Islamic New Year','2026-06-16','Public',$tent],
          ['Prophet Muhammad\'s Birthday','2026-08-25','Public',$tent],
          ['UAE National Day','2026-12-02','Public','UAE public holiday.'],['UAE National Day','2026-12-03','Public','UAE public holiday.'],
        ];
        foreach($rows as [$name,$date,$type,$desc]){
            x("INSERT INTO v2_holidays (company_id,name,holiday_date,type,description) SELECT 1,?,?,?,? WHERE NOT EXISTS (SELECT 1 FROM v2_holidays WHERE name=? AND holiday_date=?)",
              [$name,$date,$type,$desc,$name,$date]);
        }
        // Mark seeded so holidays an admin later deletes are not re-added.
        x("INSERT INTO v2_settings (setting_key,setting_value) VALUES ('seeded_holidays_2026','1') ON DUPLICATE KEY UPDATE setting_value='1'");
    }catch(Throwable $e){}
}
function logActivity(string $action,string $desc=''): void {
    $GLOBALS['__activity_logged']=true;
    try{ insertDynamic('activity_logs',['user_id'=>$_SESSION['user_id']??null,'employee_id'=>$_SESSION['user_id']??null,'company_id'=>$_SESSION['company_id']??null,'action'=>$action,'description'=>$desc,'details'=>$desc,'ip_address'=>$_SERVER['REMOTE_ADDR']??'','ip'=>$_SERVER['REMOTE_ADDR']??'','user_agent'=>substr($_SERVER['HTTP_USER_AGENT']??'',0,255),'created_at'=>gmdate('Y-m-d H:i:s')]); }catch(Throwable $e){}
}
// Central audit capture: any POST action not explicitly logActivity()-logged
// (create/update/delete, leave, payroll, broadcast, exam, clock, claims...)
// is recorded automatically at shutdown. No passwords/values are stored.
if(!($GLOBALS['__auto_activity']??false)){
 $GLOBALS['__auto_activity']=true;
 register_shutdown_function(function(){
  try{
   if(($_SERVER['REQUEST_METHOD']??'')!=='POST') return;
   if(!empty($GLOBALS['__activity_logged'])) return;
   if(empty($_SESSION['user_id']) && empty($_SESSION['id'])) return;
   $page=basename((string)($_SERVER['SCRIPT_NAME']??'page'),'.php');
   if(in_array($page,['index','login','cron_payslip'],true)) return;
   $act=preg_replace('/[^a-z0-9_]+/','_',strtolower((string)($_POST['action']??'submit')));
   logActivity($page.'_'.$act, ucwords(str_replace('_',' ',$page)).' action: '.str_replace('_',' ',$act));
  }catch(Throwable $e){}
 });
}
require_once __DIR__.'/brand.php'; // site-wide branding (logo/name/colours)
require_once __DIR__.'/i18n.php'; // EN/AR language layer (English default)
i18nInit();
appTimezone(); // apply saved company timezone (default Asia/Dubai) for all date/time output
