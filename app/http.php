<?php
declare(strict_types=1);

function boundedText(mixed $value, int $length, bool $required = true): string
{
    if (!is_string($value) || !preg_match('//u', $value)) {
        throw new InputError('입력 형식을 확인하세요.');
    }
    $value = trim($value);
    if ($required && $value === '') {
        throw new InputError('필수 항목을 입력하세요.');
    }
    // Leave space for UTF-8 text in an Oracle VARCHAR2 with MAX_STRING_SIZE=STANDARD.
    if (strlen($value) > 4000 || preg_match_all('/./us', $value) > $length) {
        throw new InputError('입력 길이가 제한을 초과했습니다.');
    }
    return $value;
}

function field(string $name, int $length, bool $required = true): string
{
    return boundedText($_POST[$name] ?? '', $length, $required);
}

function param(string $name, int $length = 100): string
{
    return boundedText($_GET[$name] ?? '', $length, false);
}

function choice(string $name, array $choices): string
{
    $value = field($name, 60);
    if (!in_array($value, $choices, true)) {
        throw new InputError('선택값을 확인하세요.');
    }
    return $value;
}

function dateField(string $name, string $format, bool $required = true): ?DateTimeImmutable
{
    $value = field($name, 24, $required);
    return $value === '' ? null : parseDate($value, $format);
}

function parseDate(string $value, string $format): DateTimeImmutable
{
    $date = DateTimeImmutable::createFromFormat('!' . $format, $value);
    if (!$date || $date->format($format) !== $value || (int)$date->format('Y') < 1) {
        throw new InputError('날짜와 시각을 확인하세요.');
    }
    return $date;
}

function integerField(string $name, int $min, int $max): int
{
    $value = filter_var(field($name, 12), FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
    if ($value === false) {
        throw new InputError('입력한 정수가 허용 범위를 벗어났습니다.');
    }
    return $value;
}

function decimalField(string $name, int $integerDigits, int $decimalDigits): string
{
    $value = field($name, 20);
    $pattern = '/^[0-9]{1,' . $integerDigits . '}(?:\.[0-9]{1,' . $decimalDigits . '})?$/D';
    if (!preg_match($pattern, $value)) {
        throw new InputError('입력한 숫자 형식 또는 범위를 확인하세요.');
    }
    return $value;
}

function cents(string $value): int
{
    [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
    return (int)$whole * 100 + (int)str_pad($fraction, 2, '0');
}

function moneyField(string $name): int
{
    return cents(decimalField($name, 10, 2));
}

function moneyNumber(int $value): string
{
    return intdiv($value, 100) . '.' . str_pad((string)($value % 100), 2, '0', STR_PAD_LEFT);
}

function won(int $value): string
{
    return number_format($value / 100, $value % 100 === 0 ? 0 : 2) . '원';
}

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $page, array $params = []): string
{
    return 'index.php?' . http_build_query(['page' => $page] + $params);
}

function redirectTo(string $page, array $params = []): never
{
    header('Location: ' . url($page, $params), true, 303);
    exit;
}

function form(string $page, string $action, array $fields = [], string $class = '', array $query = []): void
{
    echo '<form method="post" action="' . e(url($page, $query)) . '" class="' . e($class) . '">';
    foreach (['csrf' => $_SESSION['csrf'], 'action' => $action] + $fields as $name => $value) {
        echo '<input type="hidden" name="' . e($name) . '" value="' . e($value) . '">';
    }
}

function button(string $label, string $class = 'button', string $action = ''): string
{
    $override = $action === '' ? '' : ' name="submit_action" value="' . e($action) . '"';
    return '<button type="submit" class="' . e($class) . '"' . $override . '>' . e($label) . '</button>';
}

function actionButton(string $page, string $action, string $id, string $label, string $class = 'button secondary', array $query = []): void
{
    form($page, $action, ['id' => $id], 'inline', $query);
    echo button($label, $class) . '</form>';
}

function flash(string $type, string $message): void
{
    $_SESSION['notice'] = ['type' => $type, 'message' => $message];
}
