<?php
declare(strict_types=1);
// Optional Oracle integration test. All fixture inserts and counters roll back.
if (PHP_SAPI !== 'cli' || !getenv('HOSPITAL_CONFIG')) throw new RuntimeException('Set HOSPITAL_CONFIG in a CLI session.');
require __DIR__.'/../app/Oracle.php';
$db=new Oracle(require getenv('HOSPITAL_CONFIG'));
$counts=function()use($db){$n=[];foreach(HospitalIdentifiers::KEYS as $t=>$pk)$n[$t]=(int)$db->one("SELECT COUNT(*) AS N FROM $t")['N'];return $n;};
$before=$counts();$ids=[];
try {
 $now=new DateTimeImmutable();
 $patient=$db->insert('PATIENTS',['PATIENT_NAME'=>'ID POLICY VERIFY','BIRTH_DATE'=>new DateTimeImmutable('2000-01-01'),'GENDER'=>'남성','PHONE'=>'01000000000'],'PATIENT_ID');$ids['PATIENTS']=$patient;
 $dept=$db->insert('DEPARTMENTS',['DEPT_NAME'=>'ID POLICY VERIFY','LOCATION'=>'TEST'],'DEPT_ID');$ids['DEPARTMENTS']=$dept;
 $doctor=$db->insert('DOCTORS',['DEPT_ID'=>$dept,'DOC_NAME'=>'ID POLICY VERIFY','LICENSE_NO'=>'ID-VERIFY-'.bin2hex(random_bytes(6))],'DOCTOR_ID');$ids['DOCTORS']=$doctor;
 $visit=$db->insert('APPOINTMENTS',['PATIENT_ID'=>$patient,'DOCTOR_ID'=>$doctor,'RECEPT_DT'=>$now,'APPT_DT'=>$now->modify('+1 day'),'STATUS'=>'예약완료','APPT_TYPE'=>'일반진료'],'RECEPTION_ID');$ids['APPOINTMENTS']=$visit;
 $record=$db->insert('MEDICAL_RECORDS',['RECEPTION_ID'=>$visit,'TREATMENT_DT'=>$now,'SYMPTOM'=>'ID VERIFY','DIAGNOSIS'=>'ID VERIFY'],'RECORD_ID');$ids['MEDICAL_RECORDS']=$record;
 $code='T4D26-V'.strtoupper(bin2hex(random_bytes(4)));
 $db->insert('TEST_ITEMS',['TEST_CODE'=>$code,'TEST_NAME'=>'ID VERIFY','BASE_PRICE'=>'1.00']);$ids['TEST_ITEMS']=$code;
 $meds=[];for($i=0;$i<2;$i++)$meds[]=$db->insert('MEDICINES',['MED_NAME'=>'ID VERIFY','DOSAGE'=>'1','FORM'=>'TEST','UNIT_PRICE'=>'1.00'],'MED_ID');$ids['MEDICINES']=$meds[0];
 $room=$db->insert('ROOMS',['ROOM_NO'=>'V'.bin2hex(random_bytes(5)),'FLOOR'=>1,'STATUS'=>'운영','DAILY_RATE'=>'1.00'],'ROOM_ID');$ids['ROOMS']=$room;
 $bed=$db->insert('BEDS',['ROOM_ID'=>$room,'BED_NO'=>'1','STATUS'=>'운영'],'BED_ID');$ids['BEDS']=$bed;
 $tests=[];for($i=0;$i<2;$i++)$tests[]=$db->insert('TEST_RECORDS',['RECORD_ID'=>$record,'TEST_CODE'=>$code,'RSV_DT'=>$now,'STATUS'=>'검사대기'],'TEST_ID');$ids['TEST_RECORDS']=$tests[0];
 $rx=[];foreach($meds as $med)$rx[]=$db->insert('PRESCRIPTIONS',['RECORD_ID'=>$record,'MED_ID'=>$med,'DOSE_AMOUNT'=>'1','DAILY_COUNT'=>2,'TOTAL_DAYS'=>3],'PRES_ID');$ids['PRESCRIPTIONS']=$rx[0];
 $admit=$db->insert('ADMISSIONS',['RECORD_ID'=>$record,'BED_ID'=>$bed,'ADMIT_DT'=>$now,'REASON'=>'ID VERIFY'],'ADMIT_ID');$ids['ADMISSIONS']=$admit;
 $payment=$db->insert('PAYMENTS',['RECEPTION_ID'=>$visit,'TOTAL_AMT'=>'1.00','PATIENT_AMT'=>'1.00','PAID_AMT'=>'0.00','STATUS'=>'미수납'],'PAY_ID');$ids['PAYMENTS']=$payment;
 foreach($ids as $table=>$id)if(!HospitalIdentifiers::canonical($table,$id))throw new RuntimeException('Invalid actual ID: '.$table);
 if($tests[0]===$tests[1]||$rx[0]===$rx[1])throw new RuntimeException('Repeated clinical ID collision.');
 if($tests[1]!==$tests[0].'-02'||$rx[1]!==$rx[0].'-02')throw new RuntimeException('Repeated clinical suffix mismatch.');
 if($db->one('SELECT BED_NO FROM BEDS WHERE BED_ID=:id',['id'=>$bed])['BED_NO']!=='01')throw new RuntimeException('Bed number not normalized.');
 echo json_encode(['actual_ids'=>$ids,'repeat_tests'=>$tests,'multiple_prescriptions'=>$rx],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)."\n";
} finally {$db->rollback();}
if($before!==$counts())throw new RuntimeException('Counts changed after rollback.');
echo "PASS: all 13 table ID formats, repeated tests, multiple prescriptions, bed normalization and rollback counts.\n";
