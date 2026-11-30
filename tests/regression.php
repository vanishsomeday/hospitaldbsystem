<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$db = new Oracle();
$app = new Hospital($db, 15000);
$bed = ['ADMIT_ID' => null, 'STATUS' => '운영', 'ROOM_STATUS' => '운영'];
check($app->bedOpen($bed), 'operating bed is available');
check($app->bedOpen(array_replace($bed, ['STATUS' => '사용가능'])), 'old available bed can still be assigned');
foreach (['사용중지','운영중지','사용중','unknown',null] as $status) {
    check(!$app->bedOpen(array_replace($bed, ['STATUS' => $status])), 'reject nonavailable bed ' . ($status ?? 'NULL'));
}
check(!$app->bedOpen(array_replace($bed, ['ADMIT_ID'=>'AD1'])), 'occupied bed excluded');
check(!$app->bedOpen(array_replace($bed, ['ROOM_STATUS'=>'운영중지'])), 'closed room excluded');
$configured = new Hospital($db, 15000, ['bed_open'=>'OPEN']);
check($configured->bedOpen(array_replace($bed,['STATUS'=>'OPEN'])), 'configured bed state');
$db->pdo->exec("ALTER TABLE BEDS ADD BED_NO TEXT; INSERT INTO ROOMS VALUES ('RM1','운영')");
$_POST = ['entity' => 'bed', 'room' => 'RM1', 'bed_no' => '1', 'section' => 'wards'];
$app->act('master_add', 'master');
$newBed = $db->one("SELECT BED_ID, STATUS FROM BEDS WHERE ROOM_ID = 'RM1' AND BED_NO = '1'");
check($newBed['STATUS'] === '운영', 'registering a bed explicitly stores the team operating status');
$bedId = $newBed['BED_ID'];
$readBedStatus = fn() => $db->one('SELECT STATUS FROM BEDS WHERE BED_ID = :id', ['id' => $bedId])['STATUS'];
$_POST = ['id' => $bedId];
$app->act('bed_toggle', 'master');
check($readBedStatus() === '운영중지', 'suspending the new bed stores the team closed status');
$app->act('bed_toggle', 'master');
check($readBedStatus() === '운영', 'reopening the new bed restores its operating status');
foreach (['사용가능' => '운영중지', '사용중지' => '운영'] as $previous => $expected) {
    $db->execute('UPDATE BEDS SET STATUS = :previous WHERE BED_ID = :id', ['previous' => $previous, 'id' => $bedId]);
    $app->act('bed_toggle', 'master');
    check($readBedStatus() === $expected, "old status $previous toggles to $expected");
}
$legacyConfig = new Hospital($db, 15000, ['bed_open' => '사용가능', 'bed_closed' => '사용중지']);
$_POST = ['entity' => 'bed', 'room' => 'RM1', 'bed_no' => '2', 'section' => 'wards'];
$legacyConfig->act('master_add', 'master');
$legacyBed = $db->one("SELECT BED_ID, STATUS FROM BEDS WHERE BED_NO = '2'");
check($legacyBed['STATUS'] === '사용가능', 'existing schema overrides still apply to new beds');
$_POST = ['id' => $legacyBed['BED_ID']];
$legacyConfig->act('bed_toggle', 'master');
check($db->one("SELECT STATUS FROM BEDS WHERE BED_NO = '2'")['STATUS'] === '사용중지', 'existing schema overrides apply when suspending a bed');
$db->execute("INSERT INTO ADMISSIONS (ADMIT_ID, BED_ID) VALUES ('AD1', :bed)", ['bed' => $bedId]);
$_POST = ['id' => $bedId];
rejected(fn() => $app->act('bed_toggle', 'master'), 'a stay with no discharge date blocks suspension');
check($readBedStatus() === '운영', 'rejected suspension preserves the stored bed status');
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
