<?php
declare(strict_types=1);

$appDir = getenv('HOSPITAL_APP_DIR') ?: dirname(__DIR__);
if (!is_file($appDir . '/app/http.php')) {
    http_response_code(503);
    exit('병원 관리 시스템의 HOSPITAL_APP_DIR 경로를 확인하세요.');
}
require $appDir . '/app/Oracle.php';
require $appDir . '/app/Hospital.php';
require $appDir . '/app/http.php';
require $appDir . '/app/views.php';

date_default_timezone_set('Asia/Seoul');
session_name('HOSPITAL_TEAM4');
session_set_cookie_params([
    'path' => rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/') . '/',
    'httponly' => true, 'samesite' => 'Lax',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
header('Referrer-Policy: no-referrer');

$configFile = getenv('HOSPITAL_CONFIG') ?: $appDir . '/hospital.local.php';
$config = is_file($configFile) ? require $configFile : [];
if (empty($config['app_user']) || empty($config['app_password'])) {
    http_response_code(503);
    authScreen('초기 설정', 'hospital.local.example.php를 복사해 Oracle 접속 정보와 웹 로그인 계정을 입력하세요.', false);
    exit;
}

$post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
if ($post && (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf']))) {
    http_response_code(403);
    authScreen('요청이 만료되었습니다', '화면을 다시 열고 제출하세요.', false);
    exit;
}

if ($post && ($_POST['action'] ?? '') === 'logout') {
    $_SESSION = [];
    session_regenerate_id(true);
    redirectTo('dashboard');
}
if (($_SESSION['account'] ?? null) !== $config['app_user']) {
    if ($post && ($_POST['action'] ?? '') === 'login') {
        $account = $_POST['account'] ?? '';
        $password = $_POST['password'] ?? '';
        if (is_string($account) && is_string($password) && hash_equals($config['app_user'], $account)
            && hash_equals($config['app_password'], $password)) {
            session_regenerate_id(true);
            $_SESSION['account'] = $account;
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            redirectTo('dashboard');
        }
        flash('error', '아이디 또는 비밀번호를 확인하세요.');
        redirectTo('dashboard');
    }
    authScreen('로그인', '', true);
    exit;
}

$page = 'dashboard';
$dashboardDay = '';
$db = null;
try {
    $page = param('page', 20) ?: 'dashboard';
    if (!isset(PAGE_NAMES[$page])) {
        http_response_code(404);
        throw new InputError('페이지를 찾을 수 없습니다.');
    }
    if ($page === 'dashboard') {
        $requestedDay = param('date', 10);
        $dashboardDay = $requestedDay === '' ? date('Y-m-d') : parseDate($requestedDay, 'Y-m-d')->format('Y-m-d');
    }
    $db = new Oracle($config);
    $fee = (int)($config['visit_fee'] ?? 15000);
    if ($fee < 0 || $fee > 9999999999) {
        throw new RuntimeException('visit_fee는 0 이상의 진찰료로 입력하세요.');
    }
    $hospital = new Hospital($db, $fee, $config['terms'] ?? [], (bool)($config['sync_legacy_bed_status'] ?? false));

    $chartConflict = null;
    if ($post) {
        $action = field('submit_action', 25, false) ?: field('action', 25);
        try {
            [$nextPage, $params, $message] = $hospital->act($action, $page);
            $db->commit();
            flash('success', $message);
            if ($nextPage === 'dashboard' && $dashboardDay !== '') {
                $params['date'] = $dashboardDay;
            }
            redirectTo($nextPage, $params);
        } catch (ChartConflict $error) {
            $db->rollback();
            http_response_code(409);
            $chartConflict = $error;
            $page = 'chart';
        }
    }

    ob_start();
    try {
        if ($chartConflict !== null) {
            chartView($hospital, $chartConflict);
        } else {
            renderPage($hospital, $page, $dashboardDay);
        }
        $content = ob_get_clean();
    } catch (Throwable $error) {
        ob_end_clean();
        throw $error;
    }
    layout($page, $content);
} catch (Throwable $error) {
    $db?->rollback();
    if ($error instanceof OracleError) {
        error_log('[Hospital] ' . $error->getMessage());
        $message = match ($error->getCode()) {
            1 => '이미 등록된 ID 또는 중복된 관계입니다. 목록을 다시 확인하세요.',
            1400, 2290 => '입력값이나 Oracle 제약조건을 확인하세요.',
            2292 => '연결된 이력이 있어 삭제할 수 없습니다. 관련 기록은 보존됩니다.',
            2291 => '선택한 환자, 의사 또는 등록 항목이 존재하지 않습니다.',
            12899 => '입력값이 Oracle 컬럼의 길이 제한을 넘었습니다.',
            1017, 12154, 12170, 12514, 12541, 28000 => 'Oracle 접속 정보 또는 서버 상태를 확인하세요.',
            20041 => '해당 병상에 입원 기간이 겹치는 환자가 있습니다.',
            default => 'Oracle 처리 중 오류가 발생했습니다.' . ($error->getCode() > 0 ? sprintf(' (ORA-%05d)', $error->getCode()) : ''),
        };
    } elseif ($error instanceof RuntimeException) {
        $message = $error->getMessage();
    } else {
        error_log('[Hospital] ' . $error->getMessage());
        $message = '처리 중 오류가 발생했습니다. 서버 로그를 확인하세요.';
    }
    if ($post && $db !== null && isset(PAGE_NAMES[$page])) {
        $return = is_string($_POST['id'] ?? null) ? $_POST['id'] : '';
        $params = match ($page) {
            'dashboard' => ['date' => $dashboardDay],
            'chart', 'bill' => ['id' => $return],
            'patients' => $return === '' ? [] : ['patient' => $return],
            'master' => is_string($_POST['section'] ?? null) ? ['section' => $_POST['section']] : [],
            default => [],
        };
        flash('error', $message);
        redirectTo($page, $params);
    }
    if (http_response_code() < 400) {
        http_response_code($error instanceof InputError ? 400 : 503);
    }
    layout(isset(PAGE_NAMES[$page]) ? $page : 'dashboard',
        '<section class="panel"><div class="notice error">' . e($message) . '</div></section>');
}
