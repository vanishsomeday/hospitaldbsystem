<?php
declare(strict_types=1);

const PAGE_NAMES = [
    'dashboard' => '대시보드', 'patients' => '환자 관리', 'reception' => '예약 · 접수', 'clinic' => '진료실',
    'chart' => '진료 차트', 'lab' => '검사실', 'wards' => '입원 · 병상', 'billing' => '수납',
    'bill' => '진료비 상세', 'master' => '기초정보',
];

function renderPage(Hospital $hospital, string $page, string $dashboardDay): void
{
    match ($page) {
        'dashboard' => dashboardView($hospital, $dashboardDay),
        'patients' => patientsView($hospital),
        'reception' => receptionView($hospital),
        'clinic' => clinicView($hospital),
        'chart' => chartView($hospital),
        'lab' => labView($hospital),
        'wards' => wardsView($hospital),
        'billing' => billingView($hospital),
        'bill' => billView($hospital),
        'master' => masterView($hospital),
    };
}

function htmlHead(string $title): void
{
    $assetRoot = __DIR__ . '/../public/assets/';
    ?>
<!doctype html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | 병원 관리 시스템</title>
<link rel="stylesheet" href="assets/style.css?v=<?= e(filemtime($assetRoot . 'style.css')) ?>">
<script src="assets/app.js?v=<?= e(filemtime($assetRoot . 'app.js')) ?>" defer></script>
</head>
<body>
<?php
}

function notice(): void
{
    if (isset($_SESSION['notice'])) {
        $notice = $_SESSION['notice'];
        unset($_SESSION['notice']);
        ?><div class="notice <?= e($notice['type']) ?>" role="status"><?= e($notice['message']) ?></div><?php
    }
}

function layout(string $page, string $content): void
{
    htmlHead(PAGE_NAMES[$page]);
    $active = ['chart' => 'clinic', 'bill' => 'billing'][$page] ?? $page;
    ?>
<div class="shell">
    <a class="skip-link" href="#main-content">본문으로 이동</a>
    <aside class="sidebar">
        <a class="brand" href="<?= e(url('dashboard')) ?>"><span class="symbol">+</span><span>병원 관리 시스템</span></a>
        <button type="button" class="menu-toggle" aria-controls="sidebar-navigation" aria-expanded="false" aria-label="주 메뉴 열기" hidden>
            <span class="menu-icon" aria-hidden="true"></span>
        </button>
        <div class="sidebar-navigation" id="sidebar-navigation">
            <nav aria-label="주 메뉴">
            <?php foreach (PAGE_NAMES as $key => $label):
                if (in_array($key, ['chart', 'bill'], true)) {
                    continue;
                } ?>
                <a href="<?= e(url($key)) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
            <?php endforeach ?>
            </nav>
            <div class="sidebar-footer">
                <?php form('dashboard', 'logout') ?>
                <?= button('로그아웃', 'logout') ?></form>
            </div>
        </div>
    </aside>
    <main class="main main-<?= e($page) ?>" id="main-content" tabindex="-1">
        <header class="page-header"><h1><?= e(PAGE_NAMES[$page]) ?></h1><time datetime="<?= e(date('Y-m-d')) ?>"><?= e(date('Y년 m월 d일')) ?></time></header>
        <?php notice() ?>
        <?= $content ?>
    </main>
</div>
</body>
</html>
<?php
}

function authScreen(string $title, string $message, bool $enabled): void
{
    htmlHead($title);
    ?>
<main class="auth-wrap">
    <div class="auth-card">
        <header class="auth-brand">
            <span class="symbol" aria-hidden="true">+</span>
            <div>
                <p class="auth-brand-title">병원 관리 시스템</p>
                <p class="auth-brand-course">데이터베이스 및 실습 · 4조</p>
            </div>
        </header>
        <section class="auth" aria-labelledby="auth-title">
            <h1 id="auth-title"><?= e($title) ?></h1>
            <?php notice() ?>
            <?php if ($message !== ''): ?><p class="auth-message"><?= e($message) ?></p><?php endif ?>
            <?php if ($enabled): ?>
                <?php form('dashboard', 'login', [], 'stack auth-form') ?>
                <?php input('account', '아이디', 'text', '', true, 'autocomplete="username" autocapitalize="none" spellcheck="false"') ?>
                <?php input('password', '비밀번호', 'password', '', true, 'autocomplete="current-password"') ?>
                <?= button('로그인') ?>
                </form>
            <?php else: ?>
                <?= linkButton('다시 열기', 'dashboard') ?>
            <?php endif ?>
        </section>
    </div>
</main>
</body>
</html>
<?php
}

function input(string $name, string $label, string $type = 'text', mixed $value = '', bool $required = true, string $attrs = ''): void
{
    ?><label class="field"><span><?= e($label) ?></span><input name="<?= e($name) ?>" type="<?= e($type) ?>" value="<?= e($value) ?>" <?= $required ? 'required' : '' ?> <?= $attrs ?>></label><?php
}

function textarea(string $name, string $label, mixed $value = '', bool $required = false): void
{
    ?><label class="field"><span><?= e($label) ?></span><textarea name="<?= e($name) ?>" rows="3" maxlength="1000" <?= $required ? 'required' : '' ?>><?= e($value) ?></textarea></label><?php
}

function selectField(string $name, string $label, array $options, string $selected = '', bool $required = true, string $emptyLabel = '전체'): void
{
    ?><label class="field"><span><?= e($label) ?></span><select name="<?= e($name) ?>" <?= $required ? 'required' : '' ?>>
    <option value=""><?= $required ? '선택' : e($emptyLabel) ?></option>
    <?php foreach ($options as $key => $title): ?>
        <option value="<?= e($key) ?>" <?= (string)$key === $selected ? 'selected' : '' ?>><?= e($title) ?></option>
    <?php endforeach ?></select></label><?php
}

function options(array $rows, string $key, string $label): array
{
    return array_column($rows, $label, $key);
}

function patientDetailUrl(array $row, array $params = []): string
{
    return url('patients', ['patient' => $row['PATIENT_ID']] + $params) . '#patient-inspector';
}

function patientLink(array $row, array $params = []): string
{
    $name = e($row['PATIENT_NAME'] ?? '—');
    if (!isset($row['PATIENT_ID']) || (string)$row['PATIENT_ID'] === '') return $name;
    return '<a class="patient-link patient-open" href="' . e(patientDetailUrl($row, $params))
        . '" aria-label="' . e(($row['PATIENT_NAME'] ?? '') . ' 환자 정보') . '">' . $name . '</a>';
}

function table(array $headings, array $rows, callable $cells, string $scrollLabel = ''): void
{
    if (!$rows) {
        echo '<p class="empty">표시할 내역이 없습니다.</p>';
        return;
    }
    $first = reset($rows);
    $records = isset($first['PATIENT_ID'], $first['PATIENT_NAME']);
    ?><div class="table-wrap<?= $scrollLabel === '' ? '' : ' table-scroll' ?><?= $records ? ' record-list' : '' ?>"<?php if ($scrollLabel !== ''): ?> role="region" aria-label="<?= e($scrollLabel) ?>" tabindex="0"<?php endif ?>>
    <table role="table"><thead role="rowgroup"><tr role="row"><?php foreach ($headings as $heading): ?><th scope="col" role="columnheader"><?= e($heading) ?></th><?php endforeach ?></tr></thead><tbody role="rowgroup">
    <?php foreach ($rows as $row): ?><tr role="row"<?= isset($row['PATIENT_ID'], $row['PATIENT_NAME']) ? ' data-patient-row' : '' ?>><?php
        ob_start();
        try { $cells($row); $markup = ob_get_clean(); }
        catch (Throwable $error) { ob_end_clean(); throw $error; }
        $column = 0;
        echo preg_replace_callback('/<td\b([^>]*)>/i', function (array $match) use (&$column, $headings): string {
            $label = $headings[$column++] ?? '';
            return '<td' . $match[1] . ' role="cell" data-label="' . e($label) . '">';
        }, $markup);
    ?></tr><?php endforeach ?>
    </tbody></table></div><?php
}

function cells(array $row, array $keys): void
{
    foreach ($keys as $key) {
        $class = match ($key) {
            'PATIENT_NAME' => ' class="cell-name"',
            'TEST_NAME', 'MED_NAME', 'REASON', 'RESULT_VAL', 'SYMPTOM', 'DIAGNOSIS' => ' class="cell-text"',
            'DOC_NAME' => ' class="cell-person"',
            'PATIENT_ID', 'RECEPTION_ID', 'DOB', 'PHONE', 'RSV_TIME', 'EXEC_TIME', 'ADMIT_TIME', 'DISCHARGE_TIME', 'PAID_TIME', 'TREATED' => ' class="cell-reference"',
            default => '',
        };
        echo '<td' . $class . '>' . ($key === 'PATIENT_NAME' ? patientLink($row) : e($row[$key] ?? '—')) . '</td>';
    }
}

function badge(string $text): string
{
    $style = match ($text) {
        '완료', '진료완료', '검사완료', '수납완료', '결제완료', '사용가능', '운영' => 'green',
        '대기중', '검사대기', '입원대기', '퇴원수납대기', '미수납', '부분수납' => 'amber',
        '예약', '예약완료', '진료중', '입원중', '사용중' => 'blue',
        '취소', '예약취소', '검사취소', '접수취소' => 'red',
        default => 'neutral',
    };
    return '<span class="badge ' . $style . '">' . e($text) . '</span>';
}

function linkButton(string $text, string $page, array $params = [], string $class = 'button secondary'): string
{
    return '<a class="' . e($class) . '" href="' . e(url($page, $params)) . '">' . e($text) . '</a>';
}

function listPage(string $key): ListPage
{
    $number = filter_var($_GET[$key] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return new ListPage($number === false ? 1 : $number, param($key . '_sort', 30));
}

function pager(string $route, string $key, string $label, ListPage $page, array $params = []): void
{
    foreach (['list_page', 'waiting_page', 'history_page'] as $sortKey) {
        $sortValue = param($sortKey . '_sort', 30);
        if ($sortValue !== '') $params[$sortKey . '_sort'] = $sortValue;
    }
    $target = fn(int $number) => e(url($route, [$key => $number] + $params) . '#' . $key);
    $first = max(1, $page->number - ($page->hasNext ? 1 : 2));
    $last = $page->number + ($page->hasNext ? 1 : 0);
    if ($page->number === 1 && $page->hasNextAfterNext) {
        $last = 3;
    }
    ?>
    <nav class="pagination" aria-label="<?= e($label) ?> 페이지" data-sort-key="<?= e($key) ?>" data-sort-options="<?= e(json_encode($page->sortOptions, JSON_UNESCAPED_UNICODE)) ?>" data-sort-value="<?= e($page->sort) ?>">
        <?php if ($page->number > 1): ?><a class="button secondary compact" href="<?= $target($page->number - 1) ?>">이전</a><?php else: ?><span class="pagination-disabled" aria-disabled="true">이전</span><?php endif ?>
        <?php for ($n = $first; $n <= $last; $n++): ?>
            <?php if ($n === $page->number): ?><span class="pagination-current" aria-current="page"><?= e($n) ?></span><?php else: ?><a class="button secondary compact" href="<?= $target($n) ?>"><?= e($n) ?></a><?php endif ?>
        <?php endfor ?>
        <?php if ($page->hasNext): ?><a class="button secondary compact" href="<?= $target($page->number + 1) ?>">다음</a><?php else: ?><span class="pagination-disabled" aria-disabled="true">다음</span><?php endif ?>
    </nav>
    <?php
}

function visitTable(Hospital $hospital, array $rows, string $page, array $query = []): void
{
    $label = match ($page) {
        'dashboard' => '진료 일정 표', 'reception' => '예약 및 접수 표',
        'clinic' => '진료 대기열 표', 'billing' => '수납 대기 표',
        default => '',
    };
    table(['접수 ID', '환자', '담당 의사', '일시', '상태', '처리'], $rows, function (array $row) use ($page, $hospital, $query): void {
        $id = $row['RECEPTION_ID'];
        $status = $row['STATUS'];
        $booked = $hospital->visitHasStatus($status, 'booked');
        cells($row, ['RECEPTION_ID', 'PATIENT_NAME', 'DOC_NAME']);
        $time = $booked || $page === 'dashboard'
            ? ($row['APPT_TIME'] ?? $row['RECEPT_TIME'])
            : ($row['RECEPT_TIME'] ?? $row['APPT_TIME']);
        echo '<td class="cell-reference">' . e($time ?? '—') . '</td><td>' . badge($status) . '</td><td class="actions">';
        if ($page === 'dashboard' || $page === 'reception') {
            if ($booked) {
                actionButton($page, 'check_in', $id, '내원 확인', 'button compact', $query);
            }
            if ($hospital->visitHasStatus($status, 'booked', 'waiting')) {
                actionButton($page, 'cancel', $id, '취소', 'button secondary compact', $query);
            }
        }
        if ($page === 'dashboard' || $page === 'clinic') {
            if ($hospital->visitHasStatus($status, 'waiting', 'tested')) {
                actionButton($page, 'start', $id, '진료 시작', 'button compact', $query);
            } elseif ($page === 'clinic' || $row['RECORD_ID'] !== null || $hospital->visitHasStatus($status, 'treating')) {
                echo linkButton('차트 열기', 'chart', ['id' => $id], 'button secondary compact');
            }
        }
        if ($page === 'billing') {
            echo linkButton($row['PAY_ID'] === null ? '청구하기' : '수납하기', 'bill', ['id' => $id], 'button secondary compact');
        }
        echo '</td>';
    }, $label);
}

function dashboardView(Hospital $hospital, string $day): void
{
    $stats = $hospital->dashboard($day);
    $rows = $hospital->scheduledVisits($day);
    ?>
<form class="toolbar date-toolbar" method="get" aria-label="진료 일정 날짜 선택">
    <input type="hidden" name="page" value="dashboard">
    <?php input('date', '조회 날짜', 'date', $day, true, 'min="0001-01-01" max="9999-12-31"') ?>
    <?= button('조회') ?>
    <?= linkButton('오늘', 'dashboard') ?>
</form>
<div class="stats">
    <?php foreach (['BOOKED' => '예약', 'WAITING' => '진료 대기', 'BUSY' => '진료 · 검사 중', 'DONE' => '진료 완료'] as $key => $label): ?>
        <article class="stat" data-state="<?= e(strtolower($key)) ?>"><span><?= e($label) ?></span><strong><?= e(number_format((int)($stats[$key] ?? 0))) ?></strong></article>
    <?php endforeach ?>
</div>
<section class="panel">
    <header class="panel-head"><h2><time datetime="<?= e($day) ?>"><?= e($day) ?></time> 진료 일정</h2><?= linkButton('예약 · 접수', 'reception') ?></header>
    <?php if ($rows): ?>
        <?php visitTable($hospital, $rows, 'dashboard', ['date' => $day]) ?>
    <?php else: ?>
        <p class="empty">선택한 날짜에 진료 일정이 없습니다.</p>
    <?php endif ?>
</section>
<?php
}

function searchForm(string $page, string $query, string $placeholder): void
{
    ?>
<form method="get" class="toolbar"><input type="hidden" name="page" value="<?= e($page) ?>">
    <?php $sort = param('list_page_sort', 30); if ($sort !== ''): ?><input type="hidden" name="list_page_sort" value="<?= e($sort) ?>"><?php endif ?>
    <input type="search" name="q" aria-label="<?= e($placeholder) ?> 검색" value="<?= e($query) ?>" placeholder="<?= e($placeholder) ?>" maxlength="100">
    <?= button('검색', 'button secondary') ?>
    <?php if ($query !== ''): ?><?= linkButton('초기화', $page, [], 'button ghost') ?><?php endif ?>
</form>
<?php
}

function patientsView(Hospital $hospital): void
{
    $query = param('q');
    $page = listPage('list_page');
    $listParams = ['q' => $query, 'list_page' => $page->number, 'list_page_sort' => $page->sort];
    $id = param('patient', 50);
    $patient = $id === '' ? [] : ($hospital->patients('', $id)[0] ?? throw new InputError('환자를 찾을 수 없습니다.'));
    ?>
<div class="two-cols patient-workspace<?= $patient ? ' has-patient' : '' ?>">
<section class="panel patient-list">
    <header class="panel-head" id="list_page"><h2>환자 목록</h2><?php if ($id !== '') echo linkButton('신규 환자', 'patients', $listParams); ?></header>
    <?php searchForm('patients', $query, '성명 · 전화번호 · 환자 ID') ?>
    <?php table(['환자 ID', '성명', '생년월일', '전화번호', '편집'], $hospital->patients($query, page: $page), function (array $row) use ($listParams, $id): void {
        cells($row, ['PATIENT_ID']);
        echo '<td class="cell-name">' . patientLink($row, $listParams) . '<span class="patient-mobile-meta">'
            . '<span><span class="visually-hidden">생년월일 </span>' . e($row['DOB'] ?? '—') . '</span>'
            . '<span><span class="visually-hidden">전화번호 </span>' . e($row['PHONE'] ?? '—') . '</span></span></td>';
        cells($row, ['DOB', 'PHONE']);
        $detail = e(url('patients', ['patient' => $row['PATIENT_ID']] + $listParams));
        echo '<td><a class="button secondary compact patient-open" href="' . $detail . '"'
            . ($id === $row['PATIENT_ID'] ? ' aria-current="true"' : '') . '>편집</a></td>';
    }, '환자 목록 표'); ?>
    <?php pager('patients', 'list_page', '환자 목록', $page, ['q' => $query, 'patient' => $id]) ?>
</section>
<section class="panel patient-inspector" id="patient-inspector">
    <header class="panel-head"><h2><?= $patient ? '환자 정보 수정' : '신규 환자 등록' ?></h2><?php if ($patient) echo linkButton('닫기', 'patients', $listParams, 'button secondary compact patient-close'); ?></header>
    <?php form('patients', 'patient_save', ['id' => $patient['PATIENT_ID'] ?? ''], 'stack') ?>
    <?php input('name', '성명', 'text', $patient['PATIENT_NAME'] ?? '', true, 'maxlength="100"') ?>
    <?php input('birth', '생년월일', 'date', $patient['DOB'] ?? '') ?>
    <?php input('phone', '전화번호', 'tel', $patient['PHONE'] ?? '', true, 'maxlength="30"') ?>
    <?php if ($hospital->hasGender()):
        $gender = $patient['GENDER'] ?? '';
        $genders = [$hospital->term('gender_m') => '남성', $hospital->term('gender_f') => '여성'];
        if ($gender !== '' && !isset($genders[$gender])) {
            $genders[$gender] = $gender;
        }
        selectField('gender', '성별', $genders, $gender, $hospital->needsGender(), '선택 안 함');
    endif; ?>
    <?php textarea('history', '과거 이력', $patient['HISTORY'] ?? '') ?>
    <?= button($patient ? '변경 저장' : '환자 등록') ?></form>
    <?php if ($patient): ?>
        <?= linkButton('이 환자로 접수', 'reception', ['patient' => $patient['PATIENT_ID']], 'button ghost') ?>
        <?php if ($hospital->patientHasHistory((string)$patient['PATIENT_ID'])): ?>
            <div class="stack spaced">
                <p id="patient-delete-reason" role="status">이 환자는 예약·접수 이력이 있어 삭제할 수 없습니다. 취소된 예약도 이력에 포함됩니다. 삭제 확인란과 버튼은 이력이 없는 환자에게만 활성화됩니다.</p>
                <label class="confirm-label"><input type="checkbox" disabled aria-describedby="patient-delete-reason"><span>이 환자의 정보를 삭제하는 데 동의합니다.</span></label>
                <button type="button" class="button secondary" disabled>환자 삭제</button>
            </div>
        <?php else: ?>
            <?php form('patients', 'patient_delete', ['id' => $patient['PATIENT_ID']], 'stack spaced') ?>
            <p>예약·접수 이력이 없는 환자입니다. 삭제 후에는 복구할 수 없습니다.</p>
            <label class="confirm-label"><input type="checkbox" name="confirm_delete" value="yes" required><span>이 환자의 정보를 삭제하는 데 동의합니다.</span></label>
            <?= button('환자 삭제', 'button danger') ?></form>
        <?php endif ?>
    <?php endif ?>
</section>
</div>
<?php
}

function receptionView(Hospital $hospital): void
{
    $query = param('q');
    $page = listPage('list_page');
    $selected = param('patient', 50);
    $patients = $hospital->patientChoices();
    $selectedPatient = '';
    foreach ($patients as $patient) {
        if ((string)$patient['PATIENT_ID'] === $selected) {
            $selectedPatient = $patient['PATIENT_NAME'] . ' · ' . $patient['PATIENT_ID'];
        }
    }
    $doctorChoice = [];
    foreach ($hospital->doctors() as $doctor) {
        $doctorChoice[$doctor['DOCTOR_ID']] = $doctor['DEPT_NAME'] . ' · ' . $doctor['DOC_NAME'];
    }
    ?>
<div class="reception-sticky">
<section class="panel">
    <header class="panel-head"><h2>예약 · 접수 등록</h2><?= linkButton('환자 검색 · 등록', 'patients') ?></header>
    <?php form('reception', 'book', [], 'form-grid reception-form') ?>
    <?php input('patient', '환자', 'text', $selectedPatient, true,
        'list="patient-options" maxlength="160" placeholder="환자 이름 또는 ID 검색" autocomplete="off"') ?>
    <datalist id="patient-options">
        <?php foreach ($patients as $patient): ?>
            <option value="<?= e($patient['PATIENT_NAME'] . ' · ' . $patient['PATIENT_ID']) ?>"></option>
        <?php endforeach ?>
    </datalist>
    <?php selectField('doctor', '담당 의사', $doctorChoice) ?>
    <?php selectField('kind', '분류', ['scheduled' => '사전 예약', 'walk_in' => '당일 접수'], 'scheduled') ?>
    <?php input('appointment', '예약 일시', 'datetime-local', '', false) ?>
    <div class="form-end"><?= button('예약 · 접수 등록') ?></div></form>
</section>
<section class="panel reception-search">
    <header class="panel-head" id="list_page"><h2>요청 및 진행 현황</h2></header>
    <?php searchForm('reception', $query, '환자 · 의사 · 접수 ID') ?>
</section>
</div>
<section class="panel reception-results" aria-label="요청 및 진행 현황 목록">
    <?php visitTable($hospital, $hospital->visits('reception', $query, page: $page), 'reception') ?>
    <?php pager('reception', 'list_page', '요청 및 진행 현황', $page, ['q' => $query, 'patient' => $selected]) ?>
</section>
<?php
}

function clinicView(Hospital $hospital): void
{
    $query = param('q');
    $page = listPage('list_page');
    $doctor = param('doctor', 50);
    ?>
<section class="panel">
    <header class="panel-head" id="list_page"><h2>진료 대기열</h2></header>
    <form method="get" class="toolbar">
        <input type="hidden" name="page" value="clinic">
        <input type="search" name="q" aria-label="환자 또는 접수 ID 검색" placeholder="환자 · 접수 ID" value="<?= e($query) ?>" maxlength="100">
        <?php selectField('doctor', '담당 의사', options($hospital->doctors(), 'DOCTOR_ID', 'DOC_NAME'), $doctor, false) ?>
        <?php if ($page->sort !== ''): ?><input type="hidden" name="list_page_sort" value="<?= e($page->sort) ?>"><?php endif ?>
        <?= button('검색', 'button secondary') ?>
    </form>
    <?php visitTable($hospital, $hospital->visits('clinic', $query, $doctor, $page), 'clinic') ?>
    <?php pager('clinic', 'list_page', '진료 대기열', $page, ['q' => $query, 'doctor' => $doctor]) ?>
</section>
<?php
}

function chartView(Hospital $hospital, ?ChartConflict $conflict = null): void
{
    $id = $conflict?->receptionId ?? param('id', 50);
    $visit = $hospital->visit($id);
    $record = $visit['RECORD_ID'];
    $patient = $hospital->patients('', $visit['PATIENT_ID'])[0] ?? [];
    $editable = in_array($visit['STATUS'], [$hospital->term('treating'), $hospital->term('tested')], true);
    $tests = $record === null ? [] : $hospital->tests($record);
    $prescriptions = $record === null ? [] : $hospital->prescriptions($record);
    ?>
<section class="panel">
    <header class="panel-head"><h2><?= patientLink($visit) ?> · <?= e($visit['DOC_NAME']) ?></h2><?= badge($visit['STATUS']) ?></header>
    <dl class="details"><div><dt>접수 ID</dt><dd><?= e($id) ?></dd></div>
        <div><dt>생년월일</dt><dd><?= e($patient['DOB'] ?? '—') ?></dd></div>
        <div><dt>과거 이력</dt><dd><?= e($patient['HISTORY'] ?? '—') ?></dd></div>
    </dl>
    <?php if ($conflict !== null): ?>
        <p class="notice error" role="alert"><?= e($conflict->getMessage()) ?>
            <?= $editable ? '아래의 최신 차트에 필요한 내용을 반영한 뒤 다시 저장하세요.' : '현재 진료 상태에서는 차트를 수정할 수 없습니다.' ?></p>
        <h3>이 탭에서 작성한 내용</h3>
        <dl class="details"><div><dt>증상</dt><dd><?= e($conflict->draft['SYMPTOM']) ?></dd></div>
            <div><dt>진단 내용</dt><dd><?= e($conflict->draft['DIAGNOSIS']) ?></dd></div></dl>
        <h3>최신 차트</h3>
    <?php endif ?>
    <?php if ($editable): ?>
        <?php form('chart', 'save_chart', ['id' => $id, 'chart_version' => Hospital::chartVersion($id, $visit)], 'stack', ['id' => $id]) ?>
        <?php textarea('symptom', '증상', $visit['SYMPTOM']); textarea('diagnosis', '진단 내용', $visit['DIAGNOSIS']); ?>
        <div class="actions"><?= button('차트 저장') ?><?= button('입원 의뢰', 'button secondary', 'refer') ?><?= button('진료 완료', 'button secondary', 'finish') ?></div>
        </form>
    <?php else: ?>
        <dl class="details"><div><dt>증상</dt><dd><?= e($visit['SYMPTOM'] ?? '—') ?></dd></div>
            <div><dt>진단 내용</dt><dd><?= e($visit['DIAGNOSIS'] ?? '—') ?></dd></div></dl>
    <?php endif ?>
</section>
<?php if ($editable && $record === null): ?>
    <p class="notice">차트를 저장하면 검사와 처방을 등록할 수 있습니다.</p>
<?php endif ?>
<div class="even-cols">
<section class="panel">
    <header class="panel-head"><h2>검사</h2><?= linkButton('검사실', 'lab') ?></header>
    <?php table(['검사', '상태', '실시 일시', '결과'], $tests, function (array $row): void {
        cells($row, ['TEST_NAME']);
        echo '<td>' . badge($row['STATUS']) . '</td>';
        cells($row, ['EXEC_TIME', 'RESULT_VAL']);
    }); ?>
    <?php if ($editable && $record !== null): ?>
        <?php form('chart', 'test_order', ['id' => $id], 'stack spaced') ?>
        <?php $catalog = $hospital->testCatalog(); ?>
        <?php if ($catalog): ?>
            <fieldset><legend>검사 오더</legend><div class="checks">
                <?php foreach ($catalog as $row): ?>
                    <label><input type="checkbox" name="tests[]" value="<?= e($row['TEST_CODE']) ?>"> <?= e($row['TEST_NAME']) ?></label>
                <?php endforeach ?>
            </div></fieldset>
            <?php input('scheduled', '검사 예약 일시', 'datetime-local', '', false) ?>
            <?= button('검사 요청') ?>
        <?php else: ?><p class="empty">기초정보에서 검사 항목을 등록하세요.</p><?php endif ?></form>
    <?php endif ?>
</section>
<section class="panel">
    <header class="panel-head"><h2>처방</h2></header>
    <?php prescriptionTable($prescriptions) ?>
    <?php if ($editable && $record !== null): ?>
        <?php form('chart', 'prescribe', ['id' => $id], 'form-grid spaced') ?>
        <?php selectField('medicine', '약품', options($hospital->medicineCatalog(), 'MED_ID', 'MED_NAME')) ?>
        <?php input('dose', '1회 투여량', 'number', '', true, 'step="0.001" min="0.001"') ?>
        <?php input('daily', '하루 복용 횟수', 'number', '', true, 'min="1" max="999"') ?>
        <?php input('days', '투여 일수', 'number', '', true, 'min="1" max="99999"') ?>
        <div class="form-end"><?= button('처방 추가') ?></div></form>
    <?php endif ?>
</section>
</div>
<section class="panel">
    <header class="panel-head" id="history_page"><h2>과거 진료 기록</h2></header>
    <?php $historyPage = listPage('history_page');
    table(['진료 일시', '담당 의사', '증상', '진단', '차트'], $hospital->history($visit['PATIENT_ID'], $id, $historyPage), function (array $row): void {
        cells($row, ['TREATED', 'DOC_NAME', 'SYMPTOM', 'DIAGNOSIS']);
        echo '<td>' . linkButton('열기', 'chart', ['id' => $row['RECEPTION_ID']], 'button secondary compact') . '</td>';
    }, '과거 진료 기록 표'); ?>
    <?php pager('chart', 'history_page', '과거 진료 기록', $historyPage, ['id' => $id]) ?>
</section>
<?php
}

function prescriptionTable(array $rows): void
{
    table(['약품', '함량', '1회 투여량', '하루 횟수', '투여 일수'], $rows, fn(array $row) => cells($row,
        ['MED_NAME', 'STRENGTH', 'DOSE_AMOUNT', 'DAILY_COUNT', 'TOTAL_DAYS']));
}

function labView(Hospital $hospital): void
{
    $waitingPage = listPage('waiting_page');
    $historyPage = listPage('history_page');
    ?>
<nav class="tabs workflow-tabs" aria-label="검사실 업무"><button type="button" class="button secondary" data-workflow-tab="0" aria-pressed="true">검사 대기열</button><button type="button" class="button secondary" data-workflow-tab="1" aria-pressed="false">검사 처리 내역</button></nav>
<section class="panel workflow-panel" data-workflow-panel="0">
    <header class="panel-head" id="waiting_page"><h2>검사 대기열</h2></header>
    <?php table(['환자', '검사', '예약 일시', '결과 입력'], $hospital->tests(page: $waitingPage, waitingOnly: true), function (array $row): void {
        cells($row, ['PATIENT_NAME', 'TEST_NAME', 'RSV_TIME']);
        echo '<td>';
        form('lab', 'save_result', ['id' => $row['TEST_ID']], 'toolbar');
        input('result', '검사 결과', 'text', '', false, 'maxlength="1000"');
        echo button('결과 저장', 'button compact') . button('검사 취소', 'button ghost compact', 'cancel_test') . '</form></td>';
    }, '검사 대기열 표'); ?>
    <?php pager('lab', 'waiting_page', '검사 대기열', $waitingPage, ['history_page' => $historyPage->number]) ?>
</section>
<section class="panel workflow-panel" data-workflow-panel="1">
    <header class="panel-head" id="history_page"><h2>검사 처리 내역</h2></header>
    <?php table(['환자', '검사', '상태', '실시 일시', '결과', '차트'], $hospital->tests(page: $historyPage, waitingOnly: false), function (array $row): void {
        cells($row, ['PATIENT_NAME', 'TEST_NAME']);
        echo '<td>' . badge($row['STATUS'] ?? '미지정') . '</td>';
        cells($row, ['EXEC_TIME', 'RESULT_VAL']);
        echo '<td>' . linkButton('열기', 'chart', ['id' => $row['RECEPTION_ID']], 'button secondary compact') . '</td>';
    }, '검사 처리 내역 표'); ?>
    <?php pager('lab', 'history_page', '검사 처리 내역', $historyPage, ['waiting_page' => $waitingPage->number]) ?>
</section>
<?php
}

function wardsView(Hospital $hospital): void
{
    $rooms = [];
    $floors = [];
    $available = [];
    $counts = ['available' => 0, 'occupied' => 0, 'closed' => 0];
    $states = ['available' => '사용 가능', 'occupied' => '재원 중', 'closed' => '운영 중지'];
    foreach ($hospital->beds() as $bed) {
        $floor = $bed['FLOOR'] ?? '';
        $room = ($floor === '' ? '' : $floor . '층 / ') . $bed['ROOM_NO'] . '호';
        $state = $bed['ADMIT_ID'] !== null ? 'occupied' : ($hospital->bedOpen($bed) ? 'available' : 'closed');
        $rooms[$room][] = $bed + ['DISPLAY_STATE' => $state];
        $floors[(string)$floor] = true;
        $counts[$state]++;
        if ($state === 'available') {
            $available[$bed['BED_ID']] = $room . ' / ' . $bed['BED_NO'] . '번 병상';
        }
    }
    $waitingPage = listPage('waiting_page');
    $historyPage = listPage('history_page');
    ?>
<nav class="tabs workflow-tabs" aria-label="업무 메뉴"><button type="button" class="button secondary" data-workflow-tab="0" aria-pressed="true">병상 현황</button><button type="button" class="button secondary" data-workflow-tab="1" aria-pressed="false">입원 대기</button><button type="button" class="button secondary" data-workflow-tab="2" aria-pressed="false">입원 · 퇴원 내역</button></nav>
<section class="panel workflow-panel" data-workflow-panel="0">
    <header class="panel-head"><h2>병상 현황</h2><?= linkButton('병실 · 병상 등록', 'master', ['section' => 'wards']) ?></header>
    <?php if (!$rooms): ?><p class="empty">등록된 병상이 없습니다.</p><?php else: ?>
    <ul class="ward-summary" aria-label="전체 병상 집계">
        <li>전체 <strong><?= e(number_format(array_sum($counts))) ?></strong></li>
        <?php foreach ($states as $state => $label): ?>
            <li class="<?= e($state) ?>"><?= e($label) ?> <strong><?= e(number_format($counts[$state])) ?></strong></li>
        <?php endforeach ?>
    </ul>
    <nav class="tabs floor-tabs" aria-label="층별 병상">
        <button type="button" class="button secondary" data-floor-filter="all" aria-pressed="true">전체 층</button>
        <?php foreach (array_keys($floors) as $floor): ?>
            <button type="button" class="button secondary" data-floor-filter="<?= e($floor) ?>" aria-pressed="false"><?= e($floor === '' ? '층 미지정' : $floor . '층') ?></button>
        <?php endforeach ?>
    </nav>
    <?php endif ?>
    <div class="room-grid">
    <?php foreach ($rooms as $room => $beds): ?>
        <article class="room" data-room-floor="<?= e($beds[0]['FLOOR']) ?>"><h3><?= e($room) ?></h3><div class="beds">
        <?php foreach ($beds as $bed): $state = $bed['DISPLAY_STATE']; ?>
            <div class="bed <?= e($state) ?>">
                <strong><?= e($bed['BED_NO']) ?>번</strong><span><?= e($states[$state]) ?></span>
                <?php if ($bed['PATIENT_NAME'] !== null): ?><span class="bed-patient"><?= patientLink($bed) ?></span><?php endif ?>
            </div>
        <?php endforeach ?></div></article>
    <?php endforeach ?></div>
</section>
<section class="panel workflow-panel" data-workflow-panel="1">
    <header class="panel-head" id="waiting_page"><h2>입원 대기</h2></header>
    <?php table(['환자', '담당 의사', '병상 배정'], $hospital->visits('admissions', page: $waitingPage), function (array $row) use ($available): void {
        cells($row, ['PATIENT_NAME', 'DOC_NAME']);
        echo '<td>';
        if ($available) {
            form('wards', 'admit', ['id' => $row['RECEPTION_ID']], 'toolbar');
            selectField('bed', '병상', $available);
            input('reason', '입원 사유', 'text', '', true, 'maxlength="1000"');
            echo button('입원', 'button compact') . '</form>';
        } else {
            echo '사용 가능한 병상이 없습니다.';
        }
        echo '</td>';
    }, '입원 대기 표'); ?>
    <?php pager('wards', 'waiting_page', '입원 대기', $waitingPage, ['history_page' => $historyPage->number]) ?>
</section>
<section class="panel workflow-panel" data-workflow-panel="2">
    <header class="panel-head" id="history_page"><h2>입원 · 퇴원 내역</h2></header>
    <?php table(['환자', '병실', '병상', '입원 일시', '퇴원 일시', '사유', '처리'], $hospital->stays(page: $historyPage), function (array $row): void {
        cells($row, ['PATIENT_NAME', 'ROOM_NO', 'BED_NO', 'ADMIT_TIME', 'DISCHARGE_TIME', 'REASON']);
        echo '<td>';
        if ($row['DISCHARGE_TIME'] === null) {
            actionButton('wards', 'discharge', $row['RECEPTION_ID'], '퇴원 처리', 'button secondary compact');
        }
        echo '</td>';
    }, '입원 및 퇴원 내역 표'); ?>
    <?php pager('wards', 'history_page', '입원 · 퇴원 내역', $historyPage, ['waiting_page' => $waitingPage->number]) ?>
</section>
<?php
}

function billingView(Hospital $hospital): void
{
    $waitingPage = listPage('waiting_page');
    $historyPage = listPage('history_page');
    ?>
<nav class="tabs workflow-tabs" aria-label="업무 메뉴"><button type="button" class="button secondary" data-workflow-tab="0" aria-pressed="true">수납 대기</button><button type="button" class="button secondary" data-workflow-tab="1" aria-pressed="false">청구 · 수납 내역</button></nav>
<section class="panel workflow-panel" data-workflow-panel="0">
    <header class="panel-head" id="waiting_page"><h2>수납 대기</h2></header>
    <?php visitTable($hospital, $hospital->visits('billing', page: $waitingPage), 'billing') ?>
    <?php pager('billing', 'waiting_page', '수납 대기', $waitingPage, ['history_page' => $historyPage->number]) ?>
</section>
<section class="panel workflow-panel" data-workflow-panel="1">
    <header class="panel-head" id="history_page"><h2>청구 · 수납 내역</h2></header>
    <?php table(['환자', '총 청구금액', '환자 부담금', '수납 금액', '상태', '수납 일시', '상세'], $hospital->payments($historyPage), function (array $row): void {
        cells($row, ['PATIENT_NAME']);
        foreach (['TOTAL_AMT', 'PATIENT_AMT', 'PAID_AMT'] as $column) {
            echo '<td class="cell-amount">' . e(won(cents((string)$row[$column]))) . '</td>';
        }
        echo '<td>' . badge($row['STATUS']) . '</td>';
        cells($row, ['PAID_TIME']);
        echo '<td>' . linkButton('보기', 'bill', ['id' => $row['RECEPTION_ID']], 'button secondary compact') . '</td>';
    }, '청구 및 수납 내역 표'); ?>
    <?php pager('billing', 'history_page', '청구 · 수납 내역', $historyPage, ['waiting_page' => $waitingPage->number]) ?>
</section>
<?php
}

function billView(Hospital $hospital): void
{
    $id = param('id', 50);
    $bill = $hospital->bill($id);
    $visit = $bill['visit'];
    $payment = $bill['payment'];
    $open = in_array($visit['STATUS'], [$hospital->term('treated'), $hospital->term('discharged')], true);
    $stay = $bill['stay'];
    ?>
<div class="even-cols">
<section class="panel">
    <header class="panel-head"><h2><?= patientLink($visit) ?> · 진료비</h2><?= badge($payment['STATUS'] ?? $visit['STATUS']) ?></header>
    <dl class="details">
    <div><dt>접수 ID</dt><dd><?= e($id) ?></dd></div>
    <div><dt>담당 의사</dt><dd><?= e($visit['DOC_NAME']) ?></dd></div>
    </dl>
    <?php if ($payment === null && $open): ?>
        <dl class="amounts"><div><dt>기본 진찰료</dt><dd><?= e(won($bill['fee'])) ?></dd></div>
            <div><dt>완료된 검사비</dt><dd><?= e(won($bill['test_cost'])) ?></dd></div>
        </dl>
        <?php form('bill', 'invoice', ['id' => $id], 'stack') ?>
        <?php if ($bill['prescriptions']) input('drug_fee', '약품비 합계', 'number', '0', true, 'min="0" step="0.01"'); ?>
        <?php if ($stay && $stay['DISCHARGE_TIME'] !== null) input('room_fee', '입원비 합계', 'number', '0', true, 'min="0" step="0.01"'); ?>
        <?php input('patient_charge', '환자 부담금', 'number', moneyNumber($bill['fee'] + $bill['test_cost']), true, 'min="0" step="0.01"') ?>
        <?= button('청구 확정') ?></form>
    <?php elseif ($payment):
        $paid = cents((string)$payment['PAID_AMT']);
        $balance = cents((string)$payment['PATIENT_AMT']) - $paid; ?>
        <dl class="amounts">
            <div><dt>총 청구금액</dt><dd><?= e(won(cents((string)$payment['TOTAL_AMT']))) ?></dd></div>
            <div><dt>환자 부담금</dt><dd><?= e(won(cents((string)$payment['PATIENT_AMT']))) ?></dd></div>
            <div><dt>누적 수납금액</dt><dd><?= e(won($paid)) ?></dd></div>
            <div><dt>남은 금액</dt><dd><?= e(won($balance)) ?></dd></div>
            <div><dt>최근 결제수단</dt><dd><?= e($payment['PAY_METHOD'] ?? '—') ?></dd></div>
            <div><dt>최근 수납 일시</dt><dd><?= e($payment['PAID_TIME'] ?? '—') ?></dd></div>
        </dl>
        <?php if ($open && $balance > 0): ?>
            <?php form('bill', 'collect', ['id' => $id, 'previous' => moneyNumber($paid)], 'stack') ?>
            <?php input('amount', '이번 수납액', 'number', moneyNumber($balance), true, 'min="0.01" step="0.01"') ?>
            <?php selectField('method', '결제수단', ['card' => '신용카드', 'cash' => '현금', 'transfer' => '계좌이체'], 'card') ?>
            <?= button('수납 기록') ?></form>
        <?php endif ?>
    <?php else: ?><p class="empty">진료 또는 퇴원이 끝나면 청구할 수 있습니다.</p><?php endif ?>
</section>
<section class="panel">
    <header class="panel-head"><h2>진료비 근거</h2><?= linkButton('진료 차트', 'chart', ['id' => $id]) ?></header>
    <h3>완료된 검사</h3>
    <?php table(['검사', '기본단가'], $bill['tests'], function (array $row): void {
        cells($row, ['TEST_NAME']);
        echo '<td>' . e(won(cents((string)$row['BASE_PRICE']))) . '</td>';
    }); ?>
    <h3>처방</h3><?php prescriptionTable($bill['prescriptions']) ?>
    <?php if ($stay): ?>
        <h3>입원</h3><p><?= e($stay['ROOM_NO'] . '호 ' . $stay['BED_NO'] . '번 병상') ?><br>
        <?= e($stay['ADMIT_TIME'] . ' ~ ' . ($stay['DISCHARGE_TIME'] ?? '재원 중')) ?></p>
    <?php endif ?>
</section>
</div>
<?php
}

function masterView(Hospital $hospital): void
{
    $section = param('section', 20) ?: 'staff';
    $tabs = ['staff' => '진료과 · 의사', 'catalog' => '검사 항목 · 약품', 'wards' => '병실 · 병상'];
    if (!isset($tabs[$section])) {
        throw new InputError('기초정보 메뉴를 다시 선택하세요.');
    }
    $data = $hospital->master();
    ?>
<nav class="tabs" aria-label="기초정보 메뉴"><?php foreach ($tabs as $key => $name): ?>
    <a href="<?= e(url('master', ['section' => $key])) ?>"<?= $key === $section ? ' aria-current="page"' : '' ?>><?= e($name) ?></a>
<?php endforeach ?></nav>
<div class="even-cols">
<?php if ($section === 'staff'): ?>
    <section class="panel"><header class="panel-head"><h2>진료과</h2><button type="button" class="button" data-open-dialog="department-dialog">+ 진료과 등록</button></header>
        <?php table(['코드', '진료과명', '위치'], $data['departments'], fn(array $r) => cells($r, ['DEPT_ID', 'DEPT_NAME', 'LOCATION'])) ?>
        <dialog class="registration-dialog" id="department-dialog" aria-labelledby="department-title"><header class="panel-head"><h2 id="department-title">진료과 등록</h2><button type="button" class="button secondary compact" data-close-registration>닫기</button></header>
        <?php masterForm('department', $section) ?>
        <?php input('name', '진료과명'); input('location', '위치'); ?>
        <div class="form-end"><?= button('진료과 등록') ?></div></form></dialog>
    </section>
    <section class="panel"><header class="panel-head"><h2>의사</h2><button type="button" class="button" data-open-dialog="doctor-dialog">+ 의사 등록</button></header>
        <?php table(['성명', '진료과', '면허번호'], $data['doctors'], fn(array $r) => cells($r, ['DOC_NAME', 'DEPT_NAME', 'LICENSE_NO'])) ?>
        <dialog class="registration-dialog" id="doctor-dialog" aria-labelledby="doctor-title"><header class="panel-head"><h2 id="doctor-title">의사 등록</h2><button type="button" class="button secondary compact" data-close-registration>닫기</button></header>
        <?php masterForm('doctor', $section) ?>
        <?php input('name', '의사명'); selectField('department', '진료과', options($data['departments'], 'DEPT_ID', 'DEPT_NAME')); input('license', '면허번호'); ?>
        <div class="form-end"><?= button('의사 등록') ?></div></form></dialog>
    </section>
<?php elseif ($section === 'catalog'): ?>
    <section class="panel"><header class="panel-head"><h2>검사 항목</h2></header>
        <?php table(['코드', '검사명', '기본단가'], $data['tests'], function (array $r): void {
            cells($r, ['TEST_CODE', 'TEST_NAME']);
            echo '<td>' . e(won(cents((string)$r['BASE_PRICE']))) . '</td>';
        }); ?>
        <?php masterForm('test', $section) ?>
        <?php input('code', '검사 코드'); input('name', '검사명'); input('price', '기본단가', 'number', '0', true, 'min="0" step="0.01"'); ?>
        <div class="form-end"><?= button('검사 항목 등록') ?></div></form>
    </section>
    <section class="panel"><header class="panel-head"><h2>약품</h2></header>
        <?php table(['약품명', '함량', '제형'], $data['medicines'], fn(array $r) => cells($r, ['MED_NAME', 'STRENGTH', 'DOSAGE_FORM'])) ?>
        <?php masterForm('medicine', $section) ?>
        <?php input('name', '약품명'); input('strength', '함량', 'text', '', true, 'placeholder="예: 500 mg"'); input('form', '제형'); ?>
        <div class="form-end"><?= button('약품 등록') ?></div></form>
    </section>
<?php else: ?>
    <section class="panel"><header class="panel-head"><h2>병실</h2></header>
        <?php table(['병실 번호', '층', '운영 상태', '변경'], $data['rooms'], function (array $r) use ($hospital): void {
            cells($r, ['ROOM_NO', 'FLOOR']);
            echo '<td>' . badge($r['STATUS']) . '</td><td>';
            form('master', 'room_toggle', ['id' => $r['ROOM_ID'], 'section' => 'wards'], 'inline');
            echo button($r['STATUS'] === $hospital->term('room_open') ? '중지' : '운영', 'button secondary compact') . '</form></td>';
        }); ?>
        <?php masterForm('room', $section) ?>
        <?php input('room_no', '병실 번호'); input('floor', '층', 'number', '', true, 'min="-10" max="99"'); ?>
        <div class="form-end"><?= button('병실 등록') ?></div></form>
    </section>
    <section class="panel"><header class="panel-head"><h2>병상</h2></header>
        <?php table(['병실 번호', '병상번호', '상태', '변경'], $data['beds'], function (array $r) use ($hospital): void {
            cells($r, ['ROOM_NO', 'BED_NO']);
            echo '<td>' . badge($r['STATUS']) . '</td><td>';
            if ($r['ADMIT_ID'] === null) {
                form('master', 'bed_toggle', ['id' => $r['BED_ID'], 'section' => 'wards'], 'inline');
                echo button($hospital->bedOperational($r['STATUS']) ? '중지' : '운영', 'button secondary compact') . '</form>';
            }
            echo '</td>';
        }); ?>
        <?php masterForm('bed', $section) ?>
        <?php selectField('room', '병실', options($data['rooms'], 'ROOM_ID', 'ROOM_NO')); input('bed_no', '병상번호'); ?>
        <div class="form-end"><?= button('병상 등록') ?></div></form>
    </section>
<?php endif ?></div>
<?php
}

function masterForm(string $entity, string $section): void
{
    form('master', 'master_add', ['entity' => $entity, 'section' => $section], 'form-grid spaced');
}
