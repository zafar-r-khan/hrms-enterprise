<?php
declare(strict_types=1);
require_once __DIR__.'/layout.php';
if(!function_exists('insertRow')){
function insertRow(string $table,array $data): int { return insertDynamic($table,$data); }
}
if(!function_exists('updateRow')){
function updateRow(string $table,int $id,array $data): void { updateDynamic($table,$id,$data); }
}
if(!function_exists('empOptions')){
function empOptions($selected=null): string {
    $h='<option value="">Select employee</option>';
    foreach(q("SELECT id,name,department FROM users WHERE role='employee' AND status='active' ORDER BY name") as $u)
        $h.='<option value="'.(int)$u['id'].'"'.((string)$selected===(string)$u['id']?' selected':'').'>'.e($u['name']??'').' · '.e($u['department']??'').'</option>';
    return $h;
}
}
if(!function_exists('statusSelect')){
function statusSelect(array $opts,$cur=''): string { $h='';foreach($opts as $o)$h.='<option value="'.e($o).'"'.($cur===$o?' selected':'').'>'.e(ucwords(str_replace('_',' ',$o))).'</option>';return $h; }
}
