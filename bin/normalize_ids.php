<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../app/Oracle.php';
$mode=$argv[1] ?? 'audit';
if (!in_array($mode,['setup','audit','preview','verify','apply'],true)) throw new RuntimeException('Use setup, audit, preview, verify or apply.');
$configFile=getenv('HOSPITAL_CONFIG') ?: dirname(__DIR__).'/hospital.local.php';
$config=require $configFile;
$db=new Oracle($config);
$keys=HospitalIdentifiers::KEYS;
$refs=['DOCTORS'=>['DEPT_ID'=>'DEPARTMENTS'],'APPOINTMENTS'=>['PATIENT_ID'=>'PATIENTS','DOCTOR_ID'=>'DOCTORS'],
 'MEDICAL_RECORDS'=>['RECEPTION_ID'=>'APPOINTMENTS'],'BEDS'=>['ROOM_ID'=>'ROOMS'],
 'TEST_RECORDS'=>['RECORD_ID'=>'MEDICAL_RECORDS','TEST_CODE'=>'TEST_ITEMS'],
 'PRESCRIPTIONS'=>['RECORD_ID'=>'MEDICAL_RECORDS','MED_ID'=>'MEDICINES'],
 'ADMISSIONS'=>['RECORD_ID'=>'MEDICAL_RECORDS','BED_ID'=>'BEDS'],'PAYMENTS'=>['RECEPTION_ID'=>'APPOINTMENTS']];
$columns=[];
foreach ($keys as $table=>$pk) {
 $columns[$table]=$db->all('SELECT COLUMN_NAME,DATA_TYPE FROM USER_TAB_COLUMNS WHERE TABLE_NAME=:t ORDER BY COLUMN_ID',['t'=>$table]);
 foreach($columns[$table] as $c) if(!preg_match('/^[A-Z][A-Z0-9_]*$/D',$c['COLUMN_NAME'])) throw new RuntimeException('Unsupported column identifier.');
}
$snapshot=function() use($db,$keys,$columns): array {
 $result=[];
 foreach($keys as $table=>$pk) {
  $select=[];
  foreach($columns[$table] as $c) {
   $name=$c['COLUMN_NAME'];$type=$c['DATA_TYPE'];
   $select[]=$type==='DATE'?"TO_CHAR($name,'YYYY-MM-DD HH24:MI:SS') AS $name":$name;
   if(str_starts_with($type,'TIMESTAMP')) throw new RuntimeException('Review timestamp snapshot precision before migration.');
  }
  $result[$table]=$db->all('SELECT '.implode(',',$select)." FROM $table ORDER BY $pk");
 }
 return $result;
};
$clone=function(string $table,string $old,string $new,array $overrides=[]) use($db,$keys,$columns): void {
 $pk=$keys[$table];$names=array_column($columns[$table],'COLUMN_NAME');$bind=['old'=>$old,'new'=>$new];$select=[];
 foreach($names as $name) {
  if($name===$pk) $select[]=':new';
  elseif(array_key_exists($name,$overrides)) {$token='v'.count($bind);$bind[$token]=$overrides[$name];$select[]=':'.$token;}
  else $select[]=$name;
 }
 $n=$db->execute("INSERT INTO $table (".implode(',',$names).') SELECT '.implode(',',$select)." FROM $table WHERE $pk=:old",$bind);
 if($n!==1) throw new RuntimeException("Clone count mismatch: $table");
};
try {
 if($mode==='setup') {
  if((int)$db->one("SELECT COUNT(*) AS N FROM USER_TABLES WHERE TABLE_NAME='HOSP_ID_COUNTERS'")['N']===0) {
   $db->execute('CREATE TABLE HOSP_ID_COUNTERS (SERIES_KEY VARCHAR2(100 CHAR) PRIMARY KEY, LAST_VALUE NUMBER(15,0) DEFAULT 0 NOT NULL CHECK (LAST_VALUE >= 0))');
  }
  echo "ID counter infrastructure ready.\n";exit;
 }
 if($mode!=='audit') $db->execute('LOCK TABLE '.implode(',',array_keys($keys)).' IN EXCLUSIVE MODE NOWAIT');
 $before=$snapshot();$counts=array_map('count',$before);$bad=[];
 foreach($before as $table=>$rows) {
  $bad[$table]=array_values(array_filter(array_column($rows,$keys[$table]),fn($id)=>!HospitalIdentifiers::canonical($table,$id)));
 }
 echo json_encode(['counts'=>$counts,'nonstandard'=>$bad],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)."\n";
 if($mode==='audit') {$db->rollback();exit;}
 $triggers=$db->all("SELECT TABLE_NAME,TRIGGER_NAME FROM USER_TRIGGERS WHERE STATUS='ENABLED'");
 foreach($triggers as $trigger)if(isset($keys[$trigger['TABLE_NAME']]))throw new RuntimeException('Review enabled table triggers before migration.');
 $allowed=['PATIENTS','APPOINTMENTS','MEDICAL_RECORDS','ADMISSIONS','PAYMENTS'];
 foreach($bad as $table=>$ids) if($ids && !in_array($table,$allowed,true)) throw new RuntimeException("Manual review required for $table before changing any IDs.");
 // Refuse schema drift. We never disable, drop or defer a live FK.
 $actual=$db->all("SELECT c.TABLE_NAME,cc.COLUMN_NAME,p.TABLE_NAME AS PARENT_TABLE FROM USER_CONSTRAINTS c JOIN USER_CONS_COLUMNS cc ON cc.CONSTRAINT_NAME=c.CONSTRAINT_NAME JOIN USER_CONSTRAINTS p ON p.CONSTRAINT_NAME=c.R_CONSTRAINT_NAME WHERE c.CONSTRAINT_TYPE='R'");
 $expected=[];foreach($refs as $t=>$fields)foreach($fields as $f=>$parent)$expected[]="$t.$f:$parent";
 $found=[];foreach($actual as $r)if(isset($keys[$r['TABLE_NAME']])||isset($keys[$r['PARENT_TABLE']]))$found[]=$r['TABLE_NAME'].'.'.$r['COLUMN_NAME'].':'.$r['PARENT_TABLE'];
 sort($expected);sort($found);if($expected!==$found)throw new RuntimeException('Unexpected FK graph; stop before migration.');
 $map=[];
 foreach($allowed as $table) foreach($before[$table] as $row) {
  $old=$row[$keys[$table]];if(!in_array($old,$bad[$table],true))continue;
  foreach($refs[$table]??[] as $column=>$parent)$row[$column]=$map[$parent][$row[$column]]??$row[$column];
  $map[$table][$old]=$db->newIdentifier($table,$row);
 }
 echo json_encode(['mapping'=>$map],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)."\n";
 if($mode==='preview') {$db->rollback();echo "PREVIEW ONLY: all reservations rolled back.\n";exit;}
 // The school's HOME is inside Apache's document root: never back up there.
 $backupRoot='/var/tmp/hospital-id-backups-'.substr(hash('sha256',$configFile),0,12);
 $backup=null;
 if($mode==='apply') {
  if(!is_dir($backupRoot)&&!mkdir($backupRoot,0700,true))throw new RuntimeException('Cannot create private backup directory.');
  chmod($backupRoot,0700);
  $backup=$backupRoot.'/ids-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(3)).'.json';
  $backupData=['created_at'=>gmdate('c'),'mapping'=>$map,'tables'=>$before];
  if(file_put_contents($backup,json_encode($backupData,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),LOCK_EX)===false)throw new RuntimeException('Cannot write backup.');
  chmod($backup,0600);
 }
 foreach($map['PATIENTS']??[] as $old=>$new) {
  $clone('PATIENTS',$old,$new);
  $db->execute('UPDATE APPOINTMENTS SET PATIENT_ID=:new WHERE PATIENT_ID=:old',['new'=>$new,'old'=>$old]);
  if($db->execute('DELETE FROM PATIENTS WHERE PATIENT_ID=:old',['old'=>$old])!==1)throw new RuntimeException('Patient count mismatch.');
 }
 foreach($map['APPOINTMENTS']??[] as $old=>$new) {
  $clone('APPOINTMENTS',$old,$new);
  foreach(['MEDICAL_RECORDS','PAYMENTS'] as $t)$db->execute("UPDATE $t SET RECEPTION_ID=:new WHERE RECEPTION_ID=:old",['new'=>$new,'old'=>$old]);
  if($db->execute('DELETE FROM APPOINTMENTS WHERE RECEPTION_ID=:old',['old'=>$old])!==1)throw new RuntimeException('Appointment count mismatch.');
 }
 $temp=0;
 foreach($map['MEDICAL_RECORDS']??[] as $old=>$new) {
  $reception=$db->one('SELECT RECEPTION_ID FROM MEDICAL_RECORDS WHERE RECORD_ID=:id',['id'=>$old])['RECEPTION_ID'];
  do {$temporary='MIG-TEMP-'.str_pad((string)++$temp,6,'0',STR_PAD_LEFT);}while($db->one('SELECT RECEPTION_ID FROM APPOINTMENTS WHERE RECEPTION_ID=:id',['id'=>$temporary]));
  // A temporary parent frees the UNIQUE reception FK without disabling it.
  $clone('APPOINTMENTS',$reception,$temporary);
  $db->execute('UPDATE MEDICAL_RECORDS SET RECEPTION_ID=:temp WHERE RECORD_ID=:old',['temp'=>$temporary,'old'=>$old]);
  $clone('MEDICAL_RECORDS',$old,$new,['RECEPTION_ID'=>$reception]);
  foreach(['TEST_RECORDS','PRESCRIPTIONS','ADMISSIONS'] as $t)$db->execute("UPDATE $t SET RECORD_ID=:new WHERE RECORD_ID=:old",['new'=>$new,'old'=>$old]);
  if($db->execute('DELETE FROM MEDICAL_RECORDS WHERE RECORD_ID=:old',['old'=>$old])!==1)throw new RuntimeException('Record count mismatch.');
  if($db->execute('DELETE FROM APPOINTMENTS WHERE RECEPTION_ID=:id',['id'=>$temporary])!==1)throw new RuntimeException('Temporary parent cleanup failed.');
 }
 foreach(['ADMISSIONS','PAYMENTS'] as $table)foreach($map[$table]??[] as $old=>$new) {
  $pk=$keys[$table];if($db->execute("UPDATE $table SET $pk=:new WHERE $pk=:old",['new'=>$new,'old'=>$old])!==1)throw new RuntimeException('Leaf count mismatch.');
 }
 $after=$snapshot();$reverse=[];foreach($map as $t=>$pairs)$reverse[$t]=array_flip($pairs);
 $restored=$after;
 foreach($restored as $table=>&$rows) {
  foreach($rows as &$row) {
   $pk=$keys[$table];$row[$pk]=$reverse[$table][$row[$pk]]??$row[$pk];
   foreach($refs[$table]??[] as $column=>$parent)$row[$column]=$reverse[$parent][$row[$column]]??$row[$column];
  }unset($row);
  usort($rows,fn($a,$b)=>strcmp($a[$keys[$table]],$b[$keys[$table]]));
 }unset($rows);
 if($restored!==$before)throw new RuntimeException('Full row comparison failed; rollback.');
 foreach($after as $table=>$rows)foreach($rows as $row)if(!HospitalIdentifiers::canonical($table,$row[$keys[$table]]))throw new RuntimeException('A nonstandard ID remains.');
 foreach($refs as $table=>$fields)foreach($fields as $column=>$parent) {
  $pk=$keys[$parent];$n=$db->one("SELECT COUNT(*) AS N FROM $table c WHERE c.$column IS NOT NULL AND NOT EXISTS (SELECT 1 FROM $parent p WHERE p.$pk=c.$column)")['N'];
  if((int)$n!==0)throw new RuntimeException("Orphan FK in $table.$column");
 }
 if($mode==='verify') {$db->rollback();echo "VERIFIED: full migration, row comparison and FK checks passed; all changes rolled back.\n";exit;}
 $db->commit();echo json_encode(['result'=>'COMMITTED','changed_ids'=>array_sum(array_map('count',$map)),'counts'=>$counts,'backup'=>$backup,'full_row_comparison'=>'identical except mapped PK/FK values'],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)."\n";
} catch(Throwable $e) {$db->rollback();fwrite(STDERR,$e->getMessage()."\nROLLED BACK\n");exit(1);}
