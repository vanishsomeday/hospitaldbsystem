<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$db = new Oracle();
$app = new Hospital($db, 15000);
$db->pdo->exec("INSERT INTO PATIENTS (PATIENT_ID, PATIENT_NAME) VALUES ('P1','첫 환자'), ('P2','둘째 환자');
    INSERT INTO DOCTORS (DOCTOR_ID, DOC_NAME) VALUES ('D1','첫 의사'), ('D2','둘째 의사');
    CREATE TABLE PRESCRIPTIONS (PRES_ID TEXT PRIMARY KEY, RECORD_ID TEXT, MED_ID TEXT,
        DOSE_AMOUNT NUMERIC, DAILY_COUNT INTEGER, TOTAL_DAYS INTEGER, UNIQUE (RECORD_ID, MED_ID));");

$slot = new DateTimeImmutable('tomorrow 10:00');
$book = function (string $patient, string $doctor, DateTimeImmutable $time) use ($app): void {
    $_POST = ['patient' => $patient, 'doctor' => $doctor, 'kind' => 'scheduled', 'appointment' => $time->format('Y-m-d\TH:i')];
    $app->act('book', 'reception');
};
$book('P1', 'D1', $slot);
$visit = $db->one('SELECT RECEPTION_ID FROM APPOINTMENTS')['RECEPTION_ID'];
// Older appointments can include seconds even though the booking form selects a minute.
$db->execute('UPDATE APPOINTMENTS SET APPT_DT = :time WHERE RECEPTION_ID = :id',
    ['time' => $slot->modify('+35 seconds')->format('Y-m-d H:i:s'), 'id' => $visit]);
rejected(fn() => $book('P1', 'D2', $slot), 'patient cannot book another doctor in the same minute');
rejected(fn() => $book('P2', 'D1', $slot), 'doctor cannot accept another patient in the same minute');
check((int)$db->one('SELECT COUNT(*) AS N FROM APPOINTMENTS')['N'] === 1, 'rejected bookings create no visit');
$book('P2', 'D2', $slot);
$book('P1', 'D1', $slot->modify('+1 minute'));
$_POST = ['id' => $visit];
$app->act('cancel', 'reception');
$book('P1', 'D1', $slot);
check((int)$db->one('SELECT COUNT(*) AS N FROM APPOINTMENTS')['N'] === 4,
    'unrelated patient/doctor, next minute, and reuse after cancellation are accepted');

$prescribe = function (string $visitId, string $medicine, string $dose = '1') use ($app): void {
    $_POST = ['id' => $visitId, 'medicine' => $medicine, 'dose' => $dose, 'daily' => '2', 'days' => '5'];
    $app->act('prescribe', 'chart');
};
$db->execute('UPDATE APPOINTMENTS SET STATUS = :treating WHERE STATUS = :booked',
    ['treating' => $app->term('treating'), 'booked' => $app->term('booked')]);
$visits = $db->all('SELECT RECEPTION_ID FROM APPOINTMENTS WHERE STATUS = :status ORDER BY RECEPTION_ID',
    ['status' => $app->term('treating')]);
[$first, $second] = array_column($visits, 'RECEPTION_ID');
$db->execute("INSERT INTO MEDICAL_RECORDS (RECORD_ID, RECEPTION_ID) VALUES ('M1', :first), ('M2', :second)",
    ['first' => $first, 'second' => $second]);
$prescribe($first, 'DR1');
rejected(fn() => $prescribe($first, 'DR1', '2'), 'changing the dose does not allow a duplicate medicine');
$prescribe($first, 'DR2');
$prescribe($second, 'DR1');
check((int)$db->one('SELECT COUNT(*) AS N FROM PRESCRIPTIONS')['N'] === 3, 'a different medicine or record is accepted');
check((float)$db->one("SELECT DOSE_AMOUNT FROM PRESCRIPTIONS WHERE RECORD_ID = 'M1' AND MED_ID = 'DR1'")['DOSE_AMOUNT'] === 1.0,
    'duplicate request preserves the original prescription');
echo "All $checks duplicate checks passed.\n";
