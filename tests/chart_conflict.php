<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$db = new Oracle();
$app = new Hospital($db, 15000);
$db->pdo->exec("INSERT INTO PATIENTS VALUES ('P1', '환자');
    INSERT INTO DOCTORS VALUES ('D1', '의사');
    INSERT INTO APPOINTMENTS VALUES ('R1', 'P1', 'D1', '진료중', '일반진료', NULL, NULL);
    ALTER TABLE PATIENTS ADD BIRTH_DATE TEXT;
    ALTER TABLE PATIENTS ADD PHONE TEXT;
    ALTER TABLE PATIENTS ADD MEDICAL_HISTORY TEXT;
    CREATE TABLE TEST_ITEMS (TEST_CODE TEXT, TEST_NAME TEXT, BASE_PRICE NUMERIC);
    CREATE TABLE TEST_RECORDS (TEST_ID TEXT, RECORD_ID TEXT, TEST_CODE TEXT, STATUS TEXT, RESULT_VAL TEXT, RSV_DT TEXT, EXEC_DT TEXT);
    CREATE TABLE MEDICINES (MED_ID TEXT, MED_NAME TEXT, STRENGTH TEXT, DOSAGE_FORM TEXT);
    CREATE TABLE PRESCRIPTIONS (PRES_ID TEXT, RECORD_ID TEXT, MED_ID TEXT, DOSE_AMOUNT NUMERIC, DAILY_COUNT INTEGER, TOTAL_DAYS INTEGER);");

$_SESSION['csrf'] = 'test-token';
$_GET = ['page' => 'chart', 'id' => 'R1'];
$render = function (?ChartConflict $conflict = null) use ($app): string {
    ob_start();
    chartView($app, $conflict);
    return ob_get_clean();
};
$snapshot = fn(): string => Hospital::chartVersion('R1', $app->visit('R1'));
$save = function (string $action, ?string $version, string $symptom, string $diagnosis) use ($app): void {
    $_POST = ['id' => 'R1', 'symptom' => $symptom, 'diagnosis' => $diagnosis];
    if ($version !== null) {
        $_POST['chart_version'] = $version;
    }
    $app->act($action, 'chart');
};

function expectChartConflict(callable $submit, string $description): ChartConflict
{
    try {
        $submit();
    } catch (ChartConflict $error) {
        check(true, $description);
        return $error;
    }
    throw new RuntimeException('FAIL: ' . $description);
}

$newChart = $snapshot();
check(str_contains($render(), 'name="chart_version" value="' . $newChart . '"'), 'empty chart form includes its version');
$save('save_chart', $newChart, '첫 증상', '첫 진단');
$conflict = expectChartConflict(fn() => $save('save_chart', $newChart, '<내 증상>', '내 진단'),
    'stale first-entry form cannot overwrite a newly created chart');
check($conflict->receptionId === 'R1' && $conflict->draft === ['SYMPTOM' => '<내 증상>', 'DIAGNOSIS' => '내 진단'],
    'conflict retains the draft for review');
check($app->visit('R1')['DIAGNOSIS'] === '첫 진단', 'first chart creation is preserved');

$oldVersion = $snapshot();
$html = $render($conflict);
check(str_contains($html, '<dd>&lt;내 증상&gt;</dd>') && str_contains($html, '<dd>내 진단</dd>'),
    'conflict page displays both escaped draft fields for review');
check(str_contains($html, '>첫 증상</textarea>') && str_contains($html, '>첫 진단</textarea>')
    && str_contains($html, 'name="chart_version" value="' . $oldVersion . '"'),
    'editable fields contain the latest saved chart and its current version');
$save('save_chart', $oldVersion, '첫 증상', '새 진단');
foreach (['save_chart', 'finish', 'refer'] as $action) {
    expectChartConflict(fn() => $save($action, $oldVersion, '오래된 증상', '오래된 진단'),
        "$action rejects a stale chart");
}
expectChartConflict(fn() => $save('save_chart', null, '이전 화면', '이전 화면'),
    'form opened before deployment must refresh');
$latest = $app->visit('R1');
check($latest['DIAGNOSIS'] === '새 진단' && $latest['STATUS'] === '진료중',
    'conflicting edits leave the chart and workflow untouched');

$save('finish', $snapshot(), '병합한 증상', '새 진단');
$latest = $app->visit('R1');
check($latest['SYMPTOM'] === '병합한 증상' && $latest['STATUS'] === '진료완료',
    'reviewed latest chart can be saved and finished');
$closed = expectChartConflict(fn() => $save('save_chart', $snapshot(), '늦은 입력', '늦은 입력'),
    'closed chart rejects edits even with unchanged chart text');
$html = $render($closed);
check(str_contains($html, '<dd>늦은 입력</dd>') && str_contains($html, '<dd>병합한 증상</dd>')
    && !str_contains($html, 'name="chart_version"') && !str_contains($html, '<textarea'),
    'finished chart shows the draft and latest saved text in read-only mode');
