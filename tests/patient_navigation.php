<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$db = new Oracle();
$app = new Hospital($db, 15000);
$_SESSION['csrf'] = 'navigation-test';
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
    ALTER TABLE ROOMS ADD FLOOR INTEGER;
    ALTER TABLE PAYMENTS ADD TOTAL_AMT NUMERIC;
    ALTER TABLE PAYMENTS ADD PAY_DT TEXT;
    ALTER TABLE PAYMENTS ADD PAY_METHOD TEXT;
    CREATE TABLE TEST_ITEMS (TEST_CODE TEXT, TEST_NAME TEXT, BASE_PRICE NUMERIC);
    CREATE TABLE TEST_RECORDS (TEST_ID TEXT, RECORD_ID TEXT, TEST_CODE TEXT, STATUS TEXT, RSV_DT TEXT, EXEC_DT TEXT, RESULT_VAL TEXT);
    INSERT INTO PATIENTS (PATIENT_ID, PATIENT_NAME) VALUES ('P1', '동명이인'), ('P2', '동명이인');
    INSERT INTO DEPARTMENTS VALUES ('D', '내과');
    INSERT INTO DOCTORS VALUES ('DR', '의사', 'D', 'LIC');
    INSERT INTO APPOINTMENTS VALUES ('R1', 'P1', 'DR', '검사대기', '일반진료', '2026-12-07 10:00', '2026-12-07 10:00');
    INSERT INTO APPOINTMENTS VALUES ('R2', 'P2', 'DR', '진료완료', '일반진료', '2026-12-07 11:00', '2026-12-07 11:00');
    INSERT INTO MEDICAL_RECORDS (RECORD_ID, RECEPTION_ID) VALUES ('M1', 'R1'), ('M2', 'R2');
    INSERT INTO ROOMS VALUES ('RM', '운영', '301', 3);
    INSERT INTO BEDS VALUES ('B', 'RM', '운영', '01');
    INSERT INTO ADMISSIONS VALUES ('A', 'B', NULL, 'M1', '관찰', '2026-12-07 10:30');
    INSERT INTO TEST_ITEMS VALUES ('T', '일반혈액검사', 1000);
    INSERT INTO TEST_RECORDS VALUES ('TEST', 'M1', 'T', '검사대기', '2026-12-07 10:00', NULL, NULL);
    INSERT INTO PAYMENTS VALUES ('PAY', 'R2', '부분수납', 5000, 1000, 6000, '2026-12-07 12:00', '신용카드');");
foreach (['tests' => $app->tests(), 'beds' => $app->beds(), 'stays' => $app->stays(), 'payments' => $app->payments()] as $label => $rows) {
    $expected = $label === 'payments' ? 'P2' : 'P1';
    check($rows[0]['PATIENT_ID'] === $expected, "$label exposes the existing patient ID without changing the schema");
    check(str_contains(html_entity_decode(patientLink($rows[0])), 'patient=' . $expected), "$label links to that specific patient");
}
$rows = $app->visits('reception');
check(count($rows) === 2 && $rows[0]['PATIENT_NAME'] === $rows[1]['PATIENT_NAME'], 'fixture contains identical names with distinct IDs');
foreach ($rows as $row) {
    $link = html_entity_decode(patientLink($row));
    check(str_contains($link, 'patient=' . $row['PATIENT_ID']), 'same-name patients resolve by ID: ' . $row['PATIENT_ID']);
}
ob_start();
visitTable($app, $rows, 'reception');
$html = ob_get_clean();
$dom = new DOMDocument();
@$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
$xpath = new DOMXPath($dom);
check($xpath->query('//tr[@data-patient-row]')->length === 2, 'both records offer a row navigation shortcut');
check($xpath->query('//td[@data-label="환자"]')->length === 2, 'mobile records retain patient column labels');
check($xpath->query('//form[input[@name="action" and @value="cancel"]]')->length === 0, 'ineligible statuses do not gain cancel controls');
check($xpath->query('//table[@role="table"]')->length === 1, 'responsive layout retains table accessibility semantics');
$unsafe = ['PATIENT_ID' => 'P&"<>', 'PATIENT_NAME' => '<img src=x onerror=alert(1)>'];
$link = patientLink($unsafe);
check(!str_contains($link, '<img') && str_contains($link, '&lt;img'), 'patient names are escaped in text and accessible labels');
check(str_contains(html_entity_decode($link), 'patient=P%26%22%3C%3E'), 'patient IDs are URL encoded');
check(!str_contains(patientLink(['PATIENT_NAME' => '이름만']), '<a'), 'missing identity never produces an incorrect patient link');
echo "All $checks patient navigation checks passed.\n";
