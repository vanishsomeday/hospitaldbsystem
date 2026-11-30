<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$db = new Oracle();
$app = new Hospital($db, 15000);
$_SESSION['csrf'] = 'fixture';
$db->pdo->exec("ALTER TABLE PATIENTS ADD BIRTH_DATE TEXT;
    ALTER TABLE PATIENTS ADD PHONE TEXT;
    ALTER TABLE PATIENTS ADD MEDICAL_HISTORY TEXT;
    ALTER TABLE DOCTORS ADD DEPT_ID TEXT;
    ALTER TABLE DOCTORS ADD LICENSE_NO TEXT;
    CREATE TABLE DEPARTMENTS (DEPT_ID TEXT, DEPT_NAME TEXT);
    ALTER TABLE ADMISSIONS ADD RECORD_ID TEXT;
    ALTER TABLE ADMISSIONS ADD REASON TEXT;
    ALTER TABLE ADMISSIONS ADD ADMIT_DT TEXT;
    ALTER TABLE BEDS ADD BED_NO TEXT;
    ALTER TABLE ROOMS ADD ROOM_NO TEXT;
    ALTER TABLE PAYMENTS ADD TOTAL_AMT NUMERIC;
    ALTER TABLE PAYMENTS ADD PAY_DT TEXT;
    ALTER TABLE PAYMENTS ADD PAY_METHOD TEXT;
    CREATE TABLE TEST_ITEMS (TEST_CODE TEXT, TEST_NAME TEXT, BASE_PRICE NUMERIC);
    CREATE TABLE TEST_RECORDS (TEST_ID TEXT, RECORD_ID TEXT, TEST_CODE TEXT, STATUS TEXT, RSV_DT TEXT, EXEC_DT TEXT, RESULT_VAL TEXT);
    CREATE TABLE MEDICINES (MED_ID TEXT, MED_NAME TEXT, STRENGTH TEXT);
    CREATE TABLE PRESCRIPTIONS (PRES_ID TEXT, RECORD_ID TEXT, MED_ID TEXT, DOSE_AMOUNT TEXT, DAILY_COUNT INTEGER, TOTAL_DAYS INTEGER);
    INSERT INTO DEPARTMENTS VALUES ('DEP', '내과');
    INSERT INTO DOCTORS VALUES ('D1', '김의사', 'DEP', 'L1'), ('D2', '박의사', 'DEP', 'L2');
    INSERT INTO ROOMS (ROOM_ID, ROOM_NO) VALUES ('RM', '201');
    INSERT INTO BEDS (BED_ID, ROOM_ID, BED_NO) VALUES ('B', 'RM', '1');
    INSERT INTO TEST_ITEMS VALUES ('T', '검사', 10);");
for ($i = 1; $i <= 151; $i++) {
    $n = str_pad((string)$i, 3, '0', STR_PAD_LEFT);
    $db->insert('PATIENTS', ['PATIENT_ID' => 'P' . $n, 'PATIENT_NAME' => '검색대상']);
    $db->insert('APPOINTMENTS', ['RECEPTION_ID' => 'R' . $n, 'PATIENT_ID' => 'P001', 'DOCTOR_ID' => 'D1', 'STATUS' => '대기중']);
    $db->insert('MEDICAL_RECORDS', ['RECORD_ID' => 'M' . $n, 'RECEPTION_ID' => 'R' . $n, 'TREATMENT_DT' => '2026-11-30']);
    $db->insert('ADMISSIONS', ['ADMIT_ID' => 'A' . $n, 'RECORD_ID' => 'M' . $n, 'BED_ID' => 'B', 'DISCHARGE_DT' => '2026-11-29']);
    $db->insert('PAYMENTS', ['PAY_ID' => 'Y' . $n, 'RECEPTION_ID' => 'R' . $n, 'STATUS' => '미수납', 'PATIENT_AMT' => 10, 'PAID_AMT' => 0]);
    foreach (['W' => '검사대기', 'H' => '검사완료'] as $prefix => $status) {
        $db->insert('TEST_RECORDS', ['TEST_ID' => $prefix . $n, 'RECORD_ID' => 'M001', 'TEST_CODE' => 'T', 'STATUS' => $status]);
    }
}
$db->insert('PATIENTS', ['PATIENT_ID' => 'P999', 'PATIENT_NAME' => '기타']);
$db->insert('APPOINTMENTS', ['RECEPTION_ID' => 'R999', 'PATIENT_ID' => 'P999', 'DOCTOR_ID' => 'D2', 'STATUS' => '대기중']);
$db->insert('TEST_RECORDS', ['TEST_ID' => 'X999', 'RECORD_ID' => 'M001', 'TEST_CODE' => 'T', 'STATUS' => '검사취소']);

$first = new ListPage();
$second = new ListPage(2);
$patients = $app->patients('검색대상', page: $first);
check(count($patients) === 150 && $patients[149]['PATIENT_ID'] === 'P150' && $first->hasNext, 'first patient page uses ID to break ties and hides the lookahead');
check(array_column($app->patients('검색대상', page: $second), 'PATIENT_ID') === ['P151'] && !$second->hasNext, 'last patient page keeps search filter');
check(array_column($app->visits('clinic', '검색대상', 'D1', $second), 'RECEPTION_ID') === ['R151'], 'clinic second page keeps search and doctor');
check(array_column($app->visits('reception', '검색대상', page: $second), 'RECEPTION_ID') === ['R151'], 'reception records after row 150 are reachable');
check($app->history('P001', 'R001', $second)[0]['RECORD_ID'] === 'M022', 'next chart history page excludes current visit and starts after 20 records');
check($app->stays(page: $second)[0]['ADMIT_ID'] === 'A101' && !$second->hasNext, 'stay history is reachable after row 100');
check($app->payments($second)[0]['PAY_ID'] === 'Y101' && !$second->hasNext, 'payment history is reachable after row 100');

$_GET = ['q' => '검색대상', 'doctor' => 'D1', 'list_page' => '2'];
ob_start();
clinicView($app);
$html = html_entity_decode(ob_get_clean());
check(str_contains($html, 'R151') && !str_contains($html, '>R150<'), 'clinic renders the requested page');
check(str_contains($html, url('clinic', ['list_page' => 1, 'q' => '검색대상', 'doctor' => 'D1']) . '#list_page'), 'clinic previous link preserves both filters');

$_GET = ['waiting_page' => '2', 'history_page' => '1'];
ob_start();
labView($app);
$html = html_entity_decode(ob_get_clean());
check(str_contains($html, 'value="W151"') && !str_contains($html, 'value="W150"') && str_contains($html, '검사완료'), 'second waiting page and first processed page render independently');
check(str_contains($html, url('lab', ['history_page' => 2, 'waiting_page' => 2]) . '#history_page'), 'processed tests next link retains waiting page');
check(array_column($app->tests(page: $second, waitingOnly: false), 'TEST_ID') === ['H151', 'X999'] && !$second->hasNext, 'completed and cancelled tests beyond row 150 are reachable');
check($app->bill('R001')['test_cost'] === 151 * 1000, 'bill includes every completed test across the list boundary');

$db->execute("UPDATE APPOINTMENTS SET STATUS = '입원대기' WHERE DOCTOR_ID = 'D1'");
check(array_column($app->visits('admissions', page: $second), 'RECEPTION_ID') === ['R151'], 'admission queue has a second page');
$db->execute("UPDATE APPOINTMENTS SET STATUS = '진료완료' WHERE DOCTOR_ID = 'D1'");
check(array_column($app->visits('billing', page: $second), 'RECEPTION_ID') === ['R151'], 'billing queue has a second page');
$db->execute("DELETE FROM PAYMENTS WHERE PAY_ID > 'Y100'");
check(count($app->payments($first)) === 100 && !$first->hasNext, 'exactly full last page hides next link');
foreach (['0', '-1', '1.5', ['2']] as $invalid) {
    $_GET = ['list_page' => $invalid];
    check(listPage('list_page')->number === 1, 'invalid page input returns to page one');
}
echo "All $checks pagination checks passed.\n";
