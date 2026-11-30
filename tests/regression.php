<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$db = new Oracle();
$app = new Hospital($db, 15000);
$bed = ['ADMIT_ID' => null, 'STATUS' => '사용가능', 'ROOM_STATUS' => '운영'];
check($app->bedOpen($bed), 'standard available bed');
check($app->bedOpen(array_replace($bed, ['STATUS' => '운영'])), 'legacy operating bed');
foreach (['사용중지','운영중지','사용중','unknown',null] as $status) {
    check(!$app->bedOpen(array_replace($bed, ['STATUS' => $status])), 'reject nonavailable bed ' . ($status ?? 'NULL'));
}
check(!$app->bedOpen(array_replace($bed, ['ADMIT_ID'=>'AD1'])), 'occupied legacy bed excluded');
check(!$app->bedOpen(array_replace($bed, ['ROOM_STATUS'=>'운영중지'])), 'closed room excluded');
$configured = new Hospital($db, 15000, ['bed_open'=>'OPEN']);
check($configured->bedOpen(array_replace($bed,['STATUS'=>'OPEN'])), 'configured bed state');
$db->pdo->exec("INSERT INTO ROOMS VALUES ('RM1','운영'); INSERT INTO BEDS VALUES ('B1','RM1','운영');");
$_POST = ['id'=>'B1'];
$app->act('bed_toggle','master');
check($db->one("SELECT STATUS FROM BEDS WHERE BED_ID='B1'")['STATUS']==='운영중지','legacy toggle closes with compatible value');
$app->act('bed_toggle','master');
check($db->one("SELECT STATUS FROM BEDS WHERE BED_ID='B1'")['STATUS']==='운영','legacy toggle reopens');
$db->pdo->exec("UPDATE BEDS SET STATUS='사용가능' WHERE BED_ID='B1'");
$app->act('bed_toggle','master');
check($db->one("SELECT STATUS FROM BEDS WHERE BED_ID='B1'")['STATUS']==='사용중지','standard toggle closes');
$app->act('bed_toggle','master');
check($db->one("SELECT STATUS FROM BEDS WHERE BED_ID='B1'")['STATUS']==='사용가능','standard toggle reopens');
$db->pdo->exec("INSERT INTO PATIENTS VALUES ('P1','시연환자'); INSERT INTO PATIENTS VALUES ('P2','이력환자');
INSERT INTO DOCTORS VALUES ('D1','의사');
INSERT INTO APPOINTMENTS VALUES ('R1','P2','D1','예약취소','일반진료','2026-11-30','2026-11-30');");
$_POST = ['id'=>'P1'];
rejected(fn()=>$app->act('patient_delete','patients'), 'deletion requires explicit confirmation');
check($db->one("SELECT * FROM PATIENTS WHERE PATIENT_ID='P1'")!==null,'unconfirmed patient retained');
$_POST = ['id'=>'P1','confirm_delete'=>'yes'];
$result = $app->act('patient_delete','patients');
check($result[0]==='patients' && $result[1]===[], 'delete returns unselected patient list');
check($db->one("SELECT * FROM PATIENTS WHERE PATIENT_ID='P1'")===null,'unlinked patient deleted and requery empty');
rejected(fn()=>$app->act('patient_delete','patients'),'missing patient rejected');
$_POST = ['id'=>'P2','confirm_delete'=>'yes'];
rejected(fn()=>$app->act('patient_delete','patients'),'cancelled appointment history prevents deletion');
check($db->one("SELECT * FROM PATIENTS WHERE PATIENT_ID='P2'")!==null,'linked patient retained');
$db->pdo->exec('DELETE FROM APPOINTMENTS');
foreach ([['R_UNBILLED',null,100,0],['R_UNPAID','미수납',100,0],['R_PARTIAL','부분수납',100,30],['R_PAID','완납',100,100],['R_ZERO','완납',0,0]] as [$id,$status,$share,$paid]) {
    $db->execute("INSERT INTO APPOINTMENTS VALUES (:id,'P2','D1','진료완료','일반진료','2026-11-30','2026-11-30')",['id'=>$id]);
    if ($status!==null) $db->execute('INSERT INTO PAYMENTS VALUES (:id,:id,:status,:share,:paid)',compact('id','status','share','paid'));
}
$ids = array_column($app->visits('billing'),'RECEPTION_ID'); sort($ids);
check($ids===['R_PARTIAL','R_UNBILLED','R_UNPAID'], 'billing shows unbilled and outstanding balances only');
check(count($app->visits('reception'))===5, 'billing fix preserves general visit list');
check(count($app->visits('billing','R_PARTIAL'))===1, 'billing text search preserved');
check(count($app->visits('billing','','D1'))===3, 'billing doctor filter preserved');
echo "All $checks regression checks passed.\n";
