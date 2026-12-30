<?php
declare(strict_types=1);
require_once __DIR__.'/helpers.php';
function uid(): int {
    // Current login sets user_id; legacy/other portals may only set id (or a
    // nested user record). Accept those fallbacks so actor FK columns never
    // receive 0 merely because the session key name differs.
    $candidates=[
        $_SESSION['user_id']??null,
        $_SESSION['id']??null,
        $_SESSION['uid']??null,
        $_SESSION['userId']??null,
        $_SESSION['employee_id']??null,
        is_array($_SESSION['user']??null)?($_SESSION['user']['user_id']??$_SESSION['user']['id']??null):null,
    ];
    foreach($candidates as $candidate){
        if(is_numeric($candidate) && (int)$candidate>0) return (int)$candidate;
    }
    return 0;
}
function isLoggedIn(): bool { return uid()>0; }
function role(): string { return (string)($_SESSION['role'] ?? 'employee'); }
function isAdmin(): bool { return in_array(role(),['super_admin','admin','hr'],true); }
function isManager(): bool { return role()==='manager'; }
function isStaff(): bool { return isAdmin() || isManager(); }
/** Fill session keys a legacy-site login may not have set (user_name etc.). */
function hydrateSession(): void {
    if (!isLoggedIn()) return;
    // Canonicalise legacy session keys for code that reads user_id directly.
    if(empty($_SESSION['user_id'])) $_SESSION['user_id']=uid();
    if(empty($_SESSION['id'])) $_SESSION['id']=uid();
    if (!empty($_SESSION['user_name'])) return;
    try {
        $u=q1("SELECT * FROM users WHERE id=?",[uid()]);
        if (!$u) return;
        $_SESSION['user_name']=$u['name']??displayName();
        $_SESSION['user_email']=$_SESSION['user_email']??($u['email']??null);
        $_SESSION['role']=$_SESSION['role']??($u['role']??'employee');
        $_SESSION['company_id']=$_SESSION['company_id']??($u['company_id']??null);
        $_SESSION['branch_id']=$_SESSION['branch_id']??($u['branch_id']??null);
        $_SESSION['department']=$_SESSION['department']??($u['department']??null);
        $_SESSION['designation']=$_SESSION['designation']??($u['designation']??null);
        $_SESSION['profile_picture']=$_SESSION['profile_picture']??($u['profile_picture']??null);
    } catch(Throwable $e) {}
}
function requireLogin(): void { if(!isLoggedIn()) redirect('index.php'); hydrateSession(); }
function requireAdmin(): void { requireLogin(); if(!isAdmin()){ flash('error','You do not have access to that page.'); redirect(isManager()?'dashboard.php':'my.php'); } ensureV2Tables(); }
function requireStaff(): void { requireLogin(); if(!isStaff()){ flash('error','You do not have access to that page.'); redirect('my.php'); } ensureV2Tables(); }
function homeForRole(): string { return isStaff() ? 'dashboard.php' : 'my.php'; }
function attemptLogin(string $email,string $password): bool {
    // Brute-force throttle: max 8 failed attempts / 15 min per email+IP
    // (file counter in temp dir; no DB table needed, fails open on IO error).
    $throttleFile=sys_get_temp_dir().'/hrms_login_'.hash('sha256',strtolower(trim($email)).'|'.($_SERVER['REMOTE_ADDR']??'')).'.json';
    $now=time(); $fails=[];
    try{ if(is_file($throttleFile)) $fails=array_filter((array)json_decode((string)file_get_contents($throttleFile),true),fn($ts)=>$ts>$now-900); }catch(Throwable $e){}
    if(count($fails)>=8) return false;
    $u=q1("SELECT * FROM users WHERE email=? AND status='active' LIMIT 1",[trim($email)]);
    if(!$u || empty($u['password']) || !password_verify($password,(string)$u['password'])){
        $fails[]=$now; @file_put_contents($throttleFile,json_encode(array_values($fails)),LOCK_EX);
        return false;
    }
    @unlink($throttleFile);
    session_regenerate_id(true);
    $_SESSION['user_id']=(int)$u['id']; $_SESSION['id']=(int)$u['id']; $_SESSION['user_name']=$u['name']??null; $_SESSION['user_email']=$u['email']??null;
    $_SESSION['role']=($u['role']??null)?:'employee'; $_SESSION['company_id']=$u['company_id']??null; $_SESSION['branch_id']=$u['branch_id']??null;
    $_SESSION['department']=$u['department']??null; $_SESSION['designation']=$u['designation']??null; $_SESSION['profile_picture']=$u['profile_picture']??null;
    $_SESSION['csrf']=bin2hex(random_bytes(32));
    logActivity('login','User signed in to HRMS v2');
    return true;
}
function currentUser(): ?array { return isLoggedIn()?q1("SELECT * FROM users WHERE id=?",[uid()]):null; }
