<?php
declare(strict_types=1);
// Execute application SQL against isolated SQLite fixtures. Oracle locking,
// OCI8 and server CHECK constraints require a separate Oracle smoke test.
final class Oracle
{
    public PDO $pdo;
    public function __construct()
    {
        $this->pdo = class_exists('Pdo\\Sqlite') ? new \Pdo\Sqlite('sqlite::memory:') : new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        if (method_exists($this->pdo, 'createFunction')) {
            $this->pdo->createFunction('TO_CHAR', fn($value, $format) => $value, 2);
        } else {
            $this->pdo->sqliteCreateFunction('TO_CHAR', fn($value, $format) => $value, 2);
        }
        $this->pdo->exec('CREATE TABLE PATIENTS (PATIENT_ID TEXT PRIMARY KEY, PATIENT_NAME TEXT);
            CREATE TABLE DOCTORS (DOCTOR_ID TEXT PRIMARY KEY, DOC_NAME TEXT);
            CREATE TABLE APPOINTMENTS (RECEPTION_ID TEXT PRIMARY KEY, PATIENT_ID TEXT REFERENCES PATIENTS, DOCTOR_ID TEXT, STATUS TEXT, APPT_TYPE TEXT, APPT_DT TEXT, RECEPT_DT TEXT);
            CREATE TABLE MEDICAL_RECORDS (RECORD_ID TEXT, RECEPTION_ID TEXT, SYMPTOM TEXT, DIAGNOSIS TEXT);
            CREATE TABLE PAYMENTS (PAY_ID TEXT, RECEPTION_ID TEXT, STATUS TEXT, PATIENT_AMT NUMERIC, PAID_AMT NUMERIC);
            CREATE TABLE ROOMS (ROOM_ID TEXT, STATUS TEXT);
            CREATE TABLE BEDS (BED_ID TEXT, ROOM_ID TEXT, STATUS TEXT);
            CREATE TABLE ADMISSIONS (ADMIT_ID TEXT, BED_ID TEXT, DISCHARGE_DT TEXT);
            PRAGMA foreign_keys = ON;');
    }
    private function run(string $sql, array $bind): PDOStatement
    {
        $sql = str_replace(['{ROOMS.STATUS}', ' FOR UPDATE'], ['STATUS', ''], $sql);
        $sql = preg_replace('/FETCH FIRST (\d+) ROWS? ONLY/', 'LIMIT $1', $sql);
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($bind);
        return $stmt;
    }
    public function all(string $sql, array $bind = []): array { return $this->run($sql, $bind)->fetchAll(PDO::FETCH_ASSOC); }
    public function one(string $sql, array $bind = []): ?array { return $this->run($sql, $bind)->fetch(PDO::FETCH_ASSOC) ?: null; }
    public function execute(string $sql, array $bind = []): int { return $this->run($sql, $bind)->rowCount(); }
}
require __DIR__ . '/../app/Hospital.php';
require __DIR__ . '/../app/http.php';
require __DIR__ . '/../app/views.php';
$checks = 0;
function check(bool $condition, string $label): void {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    $checks++;
    echo "PASS: $label\n";
}
function rejected(callable $action, string $label): void {
    try { $action(); } catch (InputError $e) { check(true, $label); return; }
    check(false, $label);
}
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
