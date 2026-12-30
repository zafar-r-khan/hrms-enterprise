<?php
declare(strict_types=1);
/**
 * Internal Job Portal + Training/Exams/Certificates + Broadcast helpers.
 * Tables are created IF NOT EXISTS (also from ensureV2Tables via the same
 * DDL list in helpers.php); existing recruitment/training data is preserved
 * and only missing columns are added.
 */
require_once __DIR__.'/layout.php';
require_once __DIR__.'/crud.php'; // statusSelect()/insertRow()/updateRow()/empOptions()

function portalAddCol(string $table,string $col,string $def): void {
    try{ if(tableExists($table)&&!hasCol($table,$col)) db()->exec("ALTER TABLE `$table` ADD COLUMN `$col` $def"); }catch(Throwable $e){}
}
function ensurePortalTables(): void {
    static $done=false; if($done) return; $done=true;
    ensureV2Tables();
    $sql=[
    "CREATE TABLE IF NOT EXISTS job_postings (id INT AUTO_INCREMENT PRIMARY KEY, company_id INT NULL, title VARCHAR(200) NOT NULL, department VARCHAR(150) NULL, location VARCHAR(150) NULL, description TEXT NULL, requirements TEXT NULL, salary_range VARCHAR(100) NULL, employment_type VARCHAR(50) DEFAULT 'Full-time', visibility VARCHAR(20) DEFAULT 'internal', openings INT DEFAULT 1, status VARCHAR(30) DEFAULT 'open', application_deadline DATE NULL, deadline DATE NULL, created_by INT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
    "CREATE TABLE IF NOT EXISTS job_applications (id INT AUTO_INCREMENT PRIMARY KEY, job_id INT NOT NULL, employee_id INT NULL, user_id INT NULL, name VARCHAR(150) NULL, candidate_name VARCHAR(150) NULL, email VARCHAR(190) NULL, phone VARCHAR(50) NULL, cover_letter TEXT NULL, source VARCHAR(30) DEFAULT 'external', status VARCHAR(30) DEFAULT 'pending', applied_at DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_job (job_id), INDEX idx_emp (employee_id))",
    "CREATE TABLE IF NOT EXISTS training_programs (id INT AUTO_INCREMENT PRIMARY KEY, company_id INT NULL, title VARCHAR(200) NOT NULL, name VARCHAR(200) NULL, description TEXT NULL, trainer VARCHAR(150) NULL, department VARCHAR(150) NULL, start_date DATE NULL, end_date DATE NULL, location VARCHAR(150) NULL, status VARCHAR(30) DEFAULT 'upcoming', created_by INT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
    "CREATE TABLE IF NOT EXISTS training_enrollments (id INT AUTO_INCREMENT PRIMARY KEY, program_id INT NOT NULL, training_id INT NULL, employee_id INT NOT NULL, user_id INT NULL, status VARCHAR(30) DEFAULT 'enrolled', enrolled_at DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_prog (program_id), INDEX idx_emp (employee_id))",
    "CREATE TABLE IF NOT EXISTS v2_training_materials (id INT AUTO_INCREMENT PRIMARY KEY, company_id INT NULL, program_id INT NULL, title VARCHAR(200) NOT NULL, description TEXT NULL, material_type VARCHAR(20) DEFAULT 'file', file_path VARCHAR(255) NULL, file_name VARCHAR(255) NULL, url VARCHAR(500) NULL, audience VARCHAR(20) DEFAULT 'all', department VARCHAR(150) NULL, uploaded_by INT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
    "CREATE TABLE IF NOT EXISTS v2_exams (id INT AUTO_INCREMENT PRIMARY KEY, company_id INT NULL, program_id INT NULL, title VARCHAR(200) NOT NULL, description TEXT NULL, pass_percent INT NOT NULL DEFAULT 60, duration_mins INT DEFAULT 30, audience VARCHAR(20) DEFAULT 'all', department VARCHAR(150) NULL, status VARCHAR(20) DEFAULT 'open', created_by INT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
    "CREATE TABLE IF NOT EXISTS v2_exam_questions (id INT AUTO_INCREMENT PRIMARY KEY, exam_id INT NOT NULL, question TEXT NOT NULL, option_a VARCHAR(500) NOT NULL, option_b VARCHAR(500) NOT NULL, option_c VARCHAR(500) NULL, option_d VARCHAR(500) NULL, correct_option CHAR(1) NOT NULL DEFAULT 'a', marks INT NOT NULL DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_exam (exam_id))",
    "CREATE TABLE IF NOT EXISTS v2_exam_attempts (id INT AUTO_INCREMENT PRIMARY KEY, exam_id INT NOT NULL, employee_id INT NOT NULL, score DECIMAL(8,2) NOT NULL DEFAULT 0, total_marks DECIMAL(8,2) NOT NULL DEFAULT 0, percent DECIMAL(6,2) NOT NULL DEFAULT 0, passed TINYINT NOT NULL DEFAULT 0, answers TEXT NULL, certificate_no VARCHAR(40) NULL, attempted_at DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_exam_emp (exam_id,employee_id))",
    "CREATE TABLE IF NOT EXISTS v2_training_attendance (id INT AUTO_INCREMENT PRIMARY KEY, program_id INT NOT NULL, employee_id INT NOT NULL, session_date DATE NOT NULL, status VARCHAR(20) DEFAULT 'present', marked_by INT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_prog_emp_date (program_id,employee_id,session_date))",
    "CREATE TABLE IF NOT EXISTS v2_broadcasts (id INT AUTO_INCREMENT PRIMARY KEY, company_id INT NULL, title VARCHAR(200) NOT NULL, message TEXT NOT NULL, audience_type VARCHAR(20) DEFAULT 'all', department VARCHAR(150) NULL, employee_id INT NULL, priority VARCHAR(20) DEFAULT 'normal', channels VARCHAR(100) DEFAULT 'dashboard', sent_by INT NULL, expires_at DATE NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
    "CREATE TABLE IF NOT EXISTS v2_broadcast_reads (id INT AUTO_INCREMENT PRIMARY KEY, broadcast_id INT NOT NULL, user_id INT NOT NULL, read_at DATETIME NULL, UNIQUE KEY uq_bc_user (broadcast_id,user_id))",
    "CREATE TABLE IF NOT EXISTS v2_assessments (id INT AUTO_INCREMENT PRIMARY KEY, company_id INT NULL, job_id INT NULL, title VARCHAR(200) NOT NULL, description TEXT NULL, pass_percent INT NOT NULL DEFAULT 60, status VARCHAR(20) DEFAULT 'open', created_by INT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
    "CREATE TABLE IF NOT EXISTS v2_assessment_questions (id INT AUTO_INCREMENT PRIMARY KEY, assessment_id INT NOT NULL, question TEXT NOT NULL, option_a VARCHAR(500) NOT NULL, option_b VARCHAR(500) NOT NULL, option_c VARCHAR(500) NULL, option_d VARCHAR(500) NULL, correct_option CHAR(1) NOT NULL DEFAULT 'a', marks INT NOT NULL DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_assess (assessment_id))",
    "CREATE TABLE IF NOT EXISTS v2_assessment_invites (id INT AUTO_INCREMENT PRIMARY KEY, assessment_id INT NOT NULL, application_id INT NULL, candidate_name VARCHAR(150) NOT NULL, candidate_email VARCHAR(190) NULL, candidate_phone VARCHAR(50) NULL, code VARCHAR(40) NOT NULL UNIQUE, status VARCHAR(20) DEFAULT 'invited', score DECIMAL(8,2) NULL, total_marks DECIMAL(8,2) NULL, percent DECIMAL(6,2) NULL, passed TINYINT NULL, answers TEXT NULL, expires_at DATE NULL, submitted_at DATETIME NULL, created_by INT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
    "CREATE TABLE IF NOT EXISTS v2_interviews (id INT AUTO_INCREMENT PRIMARY KEY, company_id INT NULL, application_id INT NULL, job_id INT NULL, assessment_invite_id INT NULL, candidate_name VARCHAR(150) NOT NULL, candidate_email VARCHAR(190) NULL, candidate_phone VARCHAR(50) NULL, scheduled_at DATETIME NULL, mode VARCHAR(30) DEFAULT 'in_person', location VARCHAR(255) NULL, interviewer_id INT NULL, interviewer_name VARCHAR(150) NULL, status VARCHAR(30) DEFAULT 'scheduled', score_communication INT NULL, score_technical INT NULL, score_experience INT NULL, score_attitude INT NULL, overall_score DECIMAL(5,2) NULL, recommendation VARCHAR(20) NULL, evaluation_notes TEXT NULL, evaluated_by INT NULL, evaluated_at DATETIME NULL, created_by INT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
    "CREATE TABLE IF NOT EXISTS announcements (id INT AUTO_INCREMENT PRIMARY KEY, company_id INT NULL, title VARCHAR(200) NOT NULL, content TEXT NULL, priority VARCHAR(20) DEFAULT 'normal', target_audience VARCHAR(50) DEFAULT 'all', created_by INT NULL, expires_at DATE NULL, is_active TINYINT DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
    "CREATE TABLE IF NOT EXISTS internal_messages (id INT AUTO_INCREMENT PRIMARY KEY, sender_id INT NOT NULL, recipient_id INT NOT NULL, receiver_id INT NULL, subject VARCHAR(255) NULL, message TEXT NULL, body TEXT NULL, is_read TINYINT DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
    ];
    foreach($sql as $s){ try{ db()->exec($s); }catch(Throwable $e){} }
    // Extend legacy tables in place (no data touched).
    foreach(['job_postings','jobs'] as $jt){
      portalAddCol($jt,'visibility',"VARCHAR(20) DEFAULT 'internal'");
      portalAddCol($jt,'application_deadline',"DATE NULL");
      portalAddCol($jt,'deadline',"DATE NULL");
      portalAddCol($jt,'openings',"INT DEFAULT 1");
      portalAddCol($jt,'created_by',"INT NULL");
      portalAddCol($jt,'salary_range',"VARCHAR(100) NULL");
      portalAddCol($jt,'employment_type',"VARCHAR(50) DEFAULT 'Full-time'");
      portalAddCol($jt,'requirements',"TEXT NULL");
      portalAddCol($jt,'location',"VARCHAR(150) NULL");
      portalAddCol($jt,'department',"VARCHAR(150) NULL");
      portalAddCol($jt,'status',"VARCHAR(30) DEFAULT 'open'");
    }
    portalAddCol('job_postings','openings',"INT DEFAULT 1");
    portalAddCol('job_postings','created_by',"INT NULL");
    portalAddCol('job_applications','resume_path',"VARCHAR(255) NULL");
    portalAddCol('applications','resume_path',"VARCHAR(255) NULL");
    portalAddCol('job_applications','employee_id',"INT NULL");
    portalAddCol('job_applications','cover_letter',"TEXT NULL");
    portalAddCol('job_applications','source',"VARCHAR(30) DEFAULT 'external'");
    portalAddCol('job_applications','applied_at',"DATETIME NULL");
    portalAddCol('job_applications','status',"VARCHAR(30) DEFAULT 'pending'");
    portalAddCol('applications','status',"VARCHAR(30) DEFAULT 'pending'");
    portalAddCol('job_applications','application_status',"VARCHAR(30) NULL");
    portalAddCol('applications','application_status',"VARCHAR(30) NULL");
    portalAddCol('training_programs','department',"VARCHAR(150) NULL");
    portalAddCol('v2_email_queue','kind',"VARCHAR(40) DEFAULT 'payslip'");
    // One-time: jobs HR already posted under the old 'internal' default go
    // public on careers.php (user asked HR-posted jobs to show there).
    // Future jobs keep whatever visibility HR chooses in recruitment.php.
    try{
      if(!getSetting('careers_public_migrated')){
        $jt=jobTable();
        if(tableExists($jt)&&hasCol($jt,'visibility')){
          $open=hasCol($jt,'status')?" AND LOWER(COALESCE(status,'open')) IN ('open','active','published','live','')":'';
          x("UPDATE `$jt` SET visibility='both' WHERE LOWER(COALESCE(visibility,'internal')) IN ('internal','')$open");
        }
        setSetting('careers_public_migrated','1');
      }
    }catch(Throwable $e){}
}

/** Live schema may use legacy `jobs` (or a view over it) instead of job_postings. */
function jobTable(): string {
    try{
      $type=qv("SELECT TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='job_postings'");
      if(tableExists('jobs') && (!tableExists('job_postings') || strtoupper((string)$type)==='VIEW')) return 'jobs';
    }catch(Throwable $e){}
    return 'job_postings';
}
function jobAppTable(): string { return tableExists('job_applications')?'job_applications':(tableExists('applications')?'applications':'job_applications'); }
function jobDeadlineCol(string $t): ?string { foreach(['application_deadline','deadline','closing_date','close_date','expiry_date','end_date','last_date','apply_by'] as $c) if(hasCol($t,$c)) return $c; return null; }
function jobDeadlineExpr(string $t,string $alias='j'): string { $c=jobDeadlineCol($t); return $c?"$alias.`$c`":'NULL'; }
function jobOpenWhere(string $t,string $alias='j'): string {
    if(hasCol($t,'status')) return "LOWER(COALESCE($alias.status,'open')) IN ('open','active','published','live','')";
    if(hasCol($t,'is_active')) return "COALESCE($alias.is_active,1)=1";
    return '1=1';
}
function jobTitle(array $j): string { return (string)rowFirst($j,['title','job_title','name','position','role'],'Job'); }
function jobDeadline(array $j) { return rowFirst($j,['_deadline','application_deadline','deadline','closing_date','close_date','expiry_date','end_date','last_date','apply_by']); }
/** Audience filter SQL fragment for materials/exams: staff see all. */
function portalAudienceWhere(string $alias=''): string {
    if(isStaff()) return '1=1';
    $dept=$_SESSION['department']??'';
    return "({$alias}audience='all' OR ({$alias}audience='department' AND {$alias}department=".db()->quote((string)$dept)."))";
}
function portalCanSee(array $row): bool {
    if(isStaff()) return true;
    if(($row['audience']??'all')==='all') return true;
    return ($row['department']??'')!=='' && ($row['department']??'')===($_SESSION['department']??null);
}
/** Save training material upload (PDF/video/office/zip/image), MIME-checked. */
function saveMaterialUpload(string $field): ?array {
    if(empty($_FILES[$field])||($_FILES[$field]['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE) return null;
    $f=$_FILES[$field];
    if($f['error']!==UPLOAD_ERR_OK) throw new RuntimeException('Upload failed (error '.$f['error'].').');
    if($f['size']>50*1024*1024) throw new RuntimeException('File must be 50MB or smaller.');
    $mime=mime_content_type($f['tmp_name'])?:'';
    $map=['application/pdf'=>'pdf','video/mp4'=>'mp4','video/webm'=>'webm','image/jpeg'=>'jpg','image/png'=>'png',
      'application/msword'=>'doc','application/vnd.openxmlformats-officedocument.wordprocessingml.document'=>'docx',
      'application/vnd.ms-powerpoint'=>'ppt','application/vnd.openxmlformats-officedocument.presentationml.presentation'=>'pptx',
      'application/vnd.ms-excel'=>'xls','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'=>'xlsx',
      'application/zip'=>'zip','text/plain'=>'txt'];
    if(!isset($map[$mime])) throw new RuntimeException('Allowed: PDF, MP4/WebM video, Word/PowerPoint/Excel, ZIP, image, TXT.');
    $dir=uploadDir('training'); $name=bin2hex(random_bytes(16)).'.'.$map[$mime];
    if(!move_uploaded_file($f['tmp_name'],$dir.$name)) throw new RuntimeException('Could not save uploaded file.');
    return ['path'=>'uploads/training/'.$name,'name'=>basename((string)$f['name'])];
}
function videoEmbedUrl(string $url): ?string {
    if(preg_match('#(?:youtube\.com/(?:watch\?v=|shorts/|embed/)|youtu\.be/)([A-Za-z0-9_-]{6,})#',$url,$m))
        return 'https://www.youtube.com/embed/'.$m[1];
    if(preg_match('#vimeo\.com/(\d+)#',$url,$m)) return 'https://player.vimeo.com/video/'.$m[1];
    return null;
}
/** Broadcasts targeted at the signed-in user (all / my department / me). */
function myBroadcasts(int $limit=5,bool $unreadOnly=false): array {
    ensurePortalTables();
    $dept=$_SESSION['department']??'';
    $sql="SELECT b.*,u.name sender,(r.id IS NOT NULL) is_read FROM v2_broadcasts b
          LEFT JOIN users u ON u.id=b.sent_by
          LEFT JOIN v2_broadcast_reads r ON r.broadcast_id=b.id AND r.user_id=?
          WHERE (b.expires_at IS NULL OR b.expires_at>=CURDATE())
            AND (b.audience_type='all' OR (b.audience_type='department' AND b.department=?)
                 OR (b.audience_type='employee' AND b.employee_id=?))";
    if($unreadOnly) $sql.=" AND r.id IS NULL";
    $sql.=" ORDER BY b.created_at DESC LIMIT ".max(1,$limit);
    try{ return q($sql,[uid(),(string)$dept,uid()]); }catch(Throwable $e){ return []; }
}
/** Dashboard banner for targeted broadcasts (unread first). */
function broadcastBanners(): void {
    $rows=myBroadcasts(3);
    if(!$rows) return;
    echo '<section aria-label="Broadcasts">';
    foreach($rows as $b){
        $pri=(string)($b['priority']??'normal');
        echo '<div class="card" style="border-left:5px solid '.($pri==='urgent'?'#dc2626':($pri==='high'?'#d97706':'var(--indigo)')).';padding:16px 20px;margin-bottom:14px">'
            .'<div class="flex between"><strong>'.icon('mega').' '.e($b['title']??null).'</strong>'
            .badge(ucfirst($pri),$pri==='urgent'?'red':($pri==='high'?'amber':'indigo')).'</div>'
            .'<p style="margin:8px 0">'.nl2br(e($b['message']??null)).'</p>'
            .'<small class="muted">'.e(($b['sender']??null)?:'HR').' · '.e(dtFmt($b['created_at']??null))
            .($b['audience_type']==='department'?' · '.e($b['department']??'').' department':($b['audience_type']==='employee'?' · For you':' · All staff')).'</small>'
            .(empty($b['is_read'])?' <form method="post" action="broadcast.php" style="display:inline">'.csrfField()
                .'<input type="hidden" name="action" value="mark_read"><input type="hidden" name="id" value="'.(int)$b['id'].'">'
                .'<button class="btn btn-outline btn-sm" type="submit">Mark read</button></form>':'')
            .'</div>';
    }
    echo '</section>';
}
/** Recipients for a broadcast audience. */
function broadcastRecipients(string $type,string $dept,int $empId): array {
    if($type==='employee') return q("SELECT id,name,email,department FROM users WHERE id=? AND status='active'",[$empId]);
    if($type==='department') return q("SELECT id,name,email,department FROM users WHERE status='active' AND department=? ORDER BY name",[$dept]);
    return q("SELECT id,name,email,department FROM users WHERE status='active' ORDER BY name");
}
if(!function_exists('empOptions')){
function empOptions($selected=null): string {
    $h='<option value="">Select employee</option>';
    foreach(q("SELECT id,name,department FROM users WHERE status='active' ORDER BY name") as $u)
        $h.='<option value="'.(int)$u['id'].'"'.((string)$selected===(string)$u['id']?' selected':'').'>'.e($u['name']??'').' · '.e($u['department']??'').'</option>';
    return $h;
}}
function certificateNo(int $attemptId): string {
    return 'CERT-'.date('Y').'-'.str_pad((string)$attemptId,6,'0',STR_PAD_LEFT);
}

/** Application status column(s): legacy schemas may use application_status/stage/state instead of status. */
function appStatusCols(string $t): array {
    $cols=array_values(array_filter(['status','application_status','stage','state','app_status'],fn($c)=>hasCol($t,$c)));
    return $cols?:['status'];
}
function normalizeAppStatus($v): string {
    $s=strtolower(trim((string)($v??'')));
    $s=str_replace([' ','-'],'_',$s);
    if(in_array($s,['withdraw','withdrawal','candidate_withdrawn','application_withdrawn','with_drawn'],true)) return 'withdrawn';
    return $s;
}
/** Overrides for statuses a legacy enum cannot store (e.g. no 'withdrawn'
 *  value: enumPick used to coerce it to 'pending', so a withdrawn
 *  application still displayed as Pending and could be withdrawn again). */
function appStatusOverrides(): array {
    static $cache=null; if($cache!==null) return $cache; $cache=[];
    try{ if(tableExists('v2_settings'))
        foreach(q("SELECT setting_key,setting_value FROM v2_settings WHERE setting_key LIKE 'app_status_%'") as $r)
            $cache[$r['setting_key']]=$r['setting_value'];
    }catch(Throwable $e){}
    return $cache;
}
function appStatusRaw(array $row): string {
    foreach(['status','application_status','stage','state','app_status'] as $c)
        if(isset($row[$c])&&trim((string)$row[$c])!=='') return normalizeAppStatus($row[$c]);
    return 'pending';
}
function appStatusOf(array $row): string {
    if(!empty($row['id'])){
        $ov=appStatusOverrides();
        foreach($ov as $k=>$v) if(str_ends_with($k,'_'.(int)$row['id'])) return normalizeAppStatus($v);
    }
    return appStatusRaw($row);
}
function appStatusData(string $t,string $status): array {
    $status=normalizeAppStatus($status); $d=[];
    foreach(appStatusCols($t) as $c){
        $vals=enumValues($t,$c);
        if($vals){
            // Only write enum columns that actually accept this status.
            // Writing a fallback ('pending') into one column while another
            // column holds 'withdrawn' made display read the wrong column.
            $hit=null; foreach($vals as $v) if(strcasecmp((string)$v,$status)===0) $hit=$v;
            if($hit!==null) $d[$c]=$hit;
        } else $d[$c]=$status;
    }
    return $d;
}
/** Update application status in every status-like column that accepts it.
 *  If no column can store it (legacy enum without 'withdrawn'), record an
 *  override so display/logic still show the real status. Returns 1 on
 *  success (stored or override), 0 if the row was not found/owned. */
function setAppStatus(string $t,int $id,string $status,?int $ownerId=null,?string $ownerCol=null): int {
    $status=normalizeAppStatus($status);
    $where="id=?"; $wp=[$id];
    if($ownerId!==null&&$ownerCol&&hasCol($t,$ownerCol)){$where.=" AND `$ownerCol`=?";$wp[]=$ownerId;}
    try{ $row=q1("SELECT * FROM `$t` WHERE $where",$wp); }catch(Throwable $e){ $row=null; }
    if(!$row) return 0;
    $data=appStatusData($t,$status);
    if($data){
        $sets=implode(',',array_map(fn($k)=>"`$k`=?",array_keys($data)));
        try{ $st=db()->prepare("UPDATE `$t` SET $sets WHERE $where"); $st->execute([...array_values($data),$id,...array_slice($wp,1)]); }
        catch(Throwable $e){}
    }
    $key='app_status_'.$t.'_'.$id;
    try{ $fresh=q1("SELECT * FROM `$t` WHERE id=?",[$id]); }catch(Throwable $e){ $fresh=null; }
    if($fresh&&appStatusRaw($fresh)===$status){
        try{ x("DELETE FROM v2_settings WHERE setting_key=?",[$key]); }catch(Throwable $e){}
    } else {
        try{ setSetting($key,$status); }catch(Throwable $e){ return 0; }
    }
    return 1;
}
