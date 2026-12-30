<?php
declare(strict_types=1);
require_once __DIR__.'/crud.php';
/**
 * Registration / onboarding compliance, document scanning, profile photo,
 * ID-card QR pattern and bill-claim receipt helpers.
 * UAE required items are derived from the employee record + uploaded
 * documents; HR can also mark an item verified / not-applicable manually
 * (v2_onboarding), e.g. "contract signed" kept on paper file.
 */
function complianceItems(): array {
    return [
        'passport'    => ['label'=>'Passport copy','hint'=>'Passport number + scanned copy, expiry tracked','keywords'=>['passport']],
        'visa'        => ['label'=>'Residence visa','hint'=>'Visa number + copy, expiry tracked','keywords'=>['visa','residence']],
        'emirates_id' => ['label'=>'Emirates ID','hint'=>'Emirates ID number + front/back copy','keywords'=>['emirates','eid','identity']],
        'labour_card' => ['label'=>'Labour card / work permit','hint'=>'MoHRE labour card number + copy','keywords'=>['labour','labor','work permit','mohre']],
        'photo'       => ['label'=>'Profile photo','hint'=>'Recent passport-size photo for ID card','keywords'=>['photo','picture']],
        'iban'        => ['label'=>'Bank IBAN (WPS)','hint'=>'UAE IBAN for WPS salary transfer','keywords'=>['iban','bank']],
        'contract'    => ['label'=>'Contract signed','hint'=>'Signed MoHRE employment contract on file','keywords'=>['contract','offer letter','agreement']],
    ];
}
function ensureComplianceTables(): void {
    ensureV2Tables();
    $sql=[
      "CREATE TABLE IF NOT EXISTS v2_onboarding (id INT AUTO_INCREMENT PRIMARY KEY, company_id INT NULL, employee_id INT NOT NULL, item_key VARCHAR(40) NOT NULL, status VARCHAR(20) DEFAULT 'pending', note VARCHAR(255) NULL, verified_by INT NULL, verified_at DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_emp_item (employee_id,item_key))",
      "CREATE TABLE IF NOT EXISTS document_types (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
      "CREATE TABLE IF NOT EXISTS employee_documents (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, employee_id INT NULL, document_type_id INT NULL, file_path VARCHAR(255) NULL, issue_date DATE NULL, expiry_date DATE NULL, status VARCHAR(30) DEFAULT 'valid', notes VARCHAR(255) NULL, uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
    ];
    foreach($sql as $s){ try{ db()->exec($s); }catch(Throwable $e){} }
    // Bill-claim columns on expenses (added only if missing).
    foreach(['vendor VARCHAR(150) NULL','bill_number VARCHAR(80) NULL','approved_amount DECIMAL(12,2) NULL','approval_note VARCHAR(255) NULL','approved_at DATETIME NULL'] as $col){
        try{ db()->exec("ALTER TABLE v2_expenses ADD COLUMN $col"); }catch(Throwable $e){}
    }
    seedDocumentTypes();
}
function seedDocumentTypes(): void {
    try{
        if(!tableExists('document_types')) return;
        $names=['Passport','Residence Visa','Emirates ID','Labour Card','Photo','Bank IBAN / Cheque Leaf','Employment Contract','Medical Certificate','Education Certificate','Driving Licence','Other'];
        foreach($names as $n){
            $exists=(int)qv("SELECT COUNT(*) FROM document_types WHERE LOWER(name)=LOWER(?)",[$n]);
            if(!$exists) insertDynamic('document_types',['name'=>$n]);
        }
    }catch(Throwable $e){}
}
function docTypeOptions($selected=null): string {
    ensureComplianceTables();
    $h='<option value="">Select document type</option>';
    try{ foreach(q("SELECT * FROM document_types ORDER BY name") as $t)
        $h.='<option value="'.(int)$t['id'].'"'.((string)$selected===(string)$t['id']?' selected':'').'>'.e($t['name']??'').'</option>'; }catch(Throwable $e){}
    return $h;
}
/** All uploaded documents grouped by employee, with type name. */
function docsByEmployee(): array {
    $out=[];
    try{
        foreach(q("SELECT d.*,t.name AS type_name FROM employee_documents d LEFT JOIN document_types t ON t.id=d.document_type_id ORDER BY d.id DESC") as $d){
            $owner=(int)($d['user_id']??$d['employee_id']??0);
            if($owner) $out[$owner][]=$d;
        }
    }catch(Throwable $e){}
    return $out;
}
function manualCompliance(): array {
    $out=[];
    try{ foreach(q("SELECT * FROM v2_onboarding") as $r) $out[(int)$r['employee_id']][$r['item_key']]=$r; }catch(Throwable $e){}
    return $out;
}
function docMatches(array $docs,array $keywords): ?array {
    foreach($docs as $d){
        $hay=strtolower((string)($d['type_name']??'').' '.(string)($d['notes']??''));
        foreach($keywords as $k) if(str_contains($hay,$k)) return $d;
    }
    return null;
}
/**
 * Compliance checklist for one employee.
 * Returns ['items'=>[key=>['label','done','na','source','expiry','manual']], 'done','total','percent','missing'=>[labels]]
 */
function complianceFor(array $u,array $docs=[],array $manual=[]): array {
    $items=[]; $done=0; $total=0; $missing=[];
    foreach(complianceItems() as $key=>$def){
        $m=$manual[$key]??null;
        $na=$m && strtolower((string)$m['status'])==='na';
        $manualDone=$m && in_array(strtolower((string)$m['status']),['done','verified','complete'],true);
        $isDone=false; $source=''; $expiry=null;
        $doc=docMatches($docs,$def['keywords']);
        switch($key){
            case 'passport':    $isDone=!empty($u['passport_no'])||(bool)$doc; $expiry=$u['passport_expiry']??($doc['expiry_date']??null); $source=!empty($u['passport_no'])?'Number entered':($doc?'Copy uploaded':''); break;
            case 'visa':        $isDone=!empty($u['visa_no'])||(bool)$doc; $expiry=$u['visa_expiry']??($doc['expiry_date']??null); $source=!empty($u['visa_no'])?'Number entered':($doc?'Copy uploaded':''); break;
            case 'emirates_id': $isDone=!empty($u['emirates_id'])||(bool)$doc; $expiry=$doc['expiry_date']??null; $source=!empty($u['emirates_id'])?'Number entered':($doc?'Copy uploaded':''); break;
            case 'labour_card': $isDone=!empty($u['labour_card_no'])||(bool)$doc; $expiry=$u['labour_card_expiry']??($doc['expiry_date']??null); $source=!empty($u['labour_card_no'])?'Number entered':($doc?'Copy uploaded':''); break;
            case 'photo':       $isDone=!empty($u['profile_picture'])||(bool)$doc; $source=!empty($u['profile_picture'])?'Profile photo set':($doc?'Photo uploaded':''); break;
            case 'iban':        $isDone=!empty($u['iban'])||(bool)$doc; $source=!empty($u['iban'])?'IBAN entered':($doc?'Bank document uploaded':''); break;
            case 'contract':    $isDone=(bool)$doc; $source=$doc?'Contract uploaded':''; break;
        }
        if($manualDone){ $isDone=true; $source='Verified by HR'.(!empty($m['note'])?' · '.$m['note']:''); }
        if(!$na){ $total++; if($isDone) $done++; else $missing[]=$def['label']; }
        $items[$key]=['label'=>$def['label'],'hint'=>$def['hint'],'done'=>$isDone,'na'=>$na,'source'=>$source,'expiry'=>$expiry,'manual'=>$m];
    }
    return ['items'=>$items,'done'=>$done,'total'=>$total,'percent'=>$total?round($done*100/$total):100,'missing'=>$missing];
}
function complianceBadge(int $percent): string {
    if($percent>=100) return badge('100% Complete','green');
    if($percent>=70) return badge($percent.'%','amber');
    return badge($percent.'%','red');
}
function complianceBar(int $percent): string {
    $color=$percent>=100?'var(--teal)':($percent>=70?'#f59e0b':'#ef4444');
    return '<div class="kpi-meter" style="min-width:110px"><span style="width:'.$percent.'%;background:'.$color.'"></span></div>';
}
/** Validate + save an uploaded file (document scan / bill / photo). Returns stored relative path. */
function saveUpload(string $field,string $sub,array $exts,int $maxMb=8): ?string {
    if(empty($_FILES[$field])||($_FILES[$field]['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE) return null;
    $f=$_FILES[$field];
    if($f['error']!==UPLOAD_ERR_OK) throw new RuntimeException('Upload failed (error '.$f['error'].'). Please try again.');
    if($f['size']>$maxMb*1024*1024) throw new RuntimeException('File must be '.$maxMb.'MB or smaller.');
    $ext=strtolower(pathinfo((string)$f['name'],PATHINFO_EXTENSION));
    $mime=mime_content_type($f['tmp_name'])?:'';
    $mimeExt=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif','application/pdf'=>'pdf'];
    if(!isset($mimeExt[$mime])) throw new RuntimeException('Invalid file type. Allowed: '.strtoupper(implode(', ',$exts)).'.');
    $ext=$mimeExt[$mime]; // trust the real MIME, not the client filename
    if(!in_array($ext,$exts,true)&&!($ext==='jpg'&&in_array('jpeg',$exts,true)))
        throw new RuntimeException('Only '.strtoupper(implode(', ',$exts)).' files are allowed.');
    $dir=uploadDir($sub);
    $name=bin2hex(random_bytes(16)).'.'.$ext;
    if(!move_uploaded_file($f['tmp_name'],$dir.$name)) throw new RuntimeException('Could not save the uploaded file.');
    return 'uploads/'.trim($sub,'/').'/'.$name;
}
/** Save a base64 data-URL image (cropped profile photo from canvas). */
function saveDataUrlImage(string $dataUrl,string $sub): ?string {
    if(!preg_match('#^data:image/(jpeg|png|webp);base64,(.+)$#s',$dataUrl,$m)) return null;
    $bin=base64_decode(str_replace(' ','+',$m[2]),true);
    if($bin===false||strlen($bin)<100) throw new RuntimeException('Cropped photo could not be read. Please try again.');
    if(strlen($bin)>5*1024*1024) throw new RuntimeException('Photo must be 5MB or smaller.');
    $ext=$m[1]==='jpeg'?'jpg':$m[1];
    $dir=uploadDir($sub);
    $name=bin2hex(random_bytes(16)).'.'.$ext;
    if(file_put_contents($dir.$name,$bin)===false) throw new RuntimeException('Could not save the photo.');
    return 'uploads/'.trim($sub,'/').'/'.$name;
}
/** Set profile photo for a user (old file removed). Returns stored path. */
function setProfilePhoto(int $userId,string $path): void {
    $old=q1("SELECT profile_picture FROM users WHERE id=?",[$userId]);
    updateDynamic('users',$userId,['profile_picture'=>$path]);
    if($userId===uid()) $_SESSION['profile_picture']=$path;
    $rel=ltrim(str_replace('\\','/',(string)($old['profile_picture']??'')),'/');
    while(str_starts_with($rel,'../')) $rel=substr($rel,3);
    if($rel!==''&&$rel!==$path&&str_starts_with($rel,'uploads/')){
        foreach([webRootDir(),APP_ROOT_DIR] as $root){
            $f=realpath($root.'/'.$rel); $rr=realpath($root);
            if($f&&$rr&&str_starts_with($f,$rr.DIRECTORY_SEPARATOR)&&is_file($f)){ @unlink($f); break; }
        }
    }
}
/**
 * Deterministic QR-style SVG pattern encoding the employee code in its
 * module pattern (finder squares + hash modules). Printed under it is the
 * human-readable code; swap in a QR library later for camera scanning.
 */
function qrSvg(string $text,int $size=92): string {
    $n=25; $cell=$size/$n; $hash=hash('sha256',$text,true);
    $bit=function(int $i) use ($hash): bool { return (bool)((ord($hash[($i>>3)%32])>>($i&7))&1); };
    $finder=function(int $x,int $y) use ($n): ?bool {
        foreach([[0,0],[$n-7,0],[0,$n-7]] as [$fx,$fy]){
            $dx=$x-$fx; $dy=$y-$fy;
            if($dx>=0&&$dx<7&&$dy>=0&&$dy<7)
                return $dx===0||$dx===6||$dy===0||$dy===6||($dx>=2&&$dx<=4&&$dy>=2&&$dy<=4);
        }
        return null;
    };
    $rects=''; $i=0;
    for($y=0;$y<$n;$y++) for($x=0;$x<$n;$x++){
        $f=$finder($x,$y);
        $on=$f!==null?$f:$bit($i++);
        if($on) $rects.='<rect x="'.round($x*$cell,2).'" y="'.round($y*$cell,2).'" width="'.round($cell,2).'" height="'.round($cell,2).'"/>';
    }
    return '<svg width="'.$size.'" height="'.$size.'" viewBox="0 0 '.$size.' '.$size.'" role="img" aria-label="Employee code '.e($text).'" style="background:#fff"><g fill="#141138">'.$rects.'</g></svg>';
}
function employeeCode(array $u): string {
    $code=trim((string)($u['employee_id']??''));
    return $code!==''?$code:'EMP-'.str_pad((string)(int)$u['id'],4,'0',STR_PAD_LEFT);
}
