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
            CREATE TABLE MEDICAL_RECORDS (RECORD_ID TEXT PRIMARY KEY, RECEPTION_ID TEXT UNIQUE, SYMPTOM TEXT, DIAGNOSIS TEXT, TREATMENT_DT TEXT);
            CREATE TABLE PAYMENTS (PAY_ID TEXT, RECEPTION_ID TEXT, STATUS TEXT, PATIENT_AMT NUMERIC, PAID_AMT NUMERIC);
            CREATE TABLE ROOMS (ROOM_ID TEXT, STATUS TEXT);
            CREATE TABLE BEDS (BED_ID TEXT, ROOM_ID TEXT, STATUS TEXT);
            CREATE TABLE ADMISSIONS (ADMIT_ID TEXT, BED_ID TEXT, DISCHARGE_DT TEXT);
            PRAGMA foreign_keys = ON;');
    }
    private function run(string $sql, array $bind): PDOStatement
    {
        $sql = str_replace(' FOR UPDATE', '', $sql);
        $sql = preg_replace('/\{[A-Z_]+\.([A-Z_]+)\}/', '$1', $sql);
        $sql = str_replace(
            ["TO_DATE(:time, 'YYYY-MM-DD HH24:MI') + 1/1440", "TO_DATE(:time, 'YYYY-MM-DD HH24:MI')"],
            ["datetime(:time, '+1 minute')", 'datetime(:time)'],
            $sql
        );
        $sql = preg_replace('/OFFSET (\d+) ROWS FETCH NEXT (\d+) ROWS ONLY/', 'LIMIT $2 OFFSET $1', $sql);
        $sql = preg_replace('/FETCH FIRST (\d+) ROWS? ONLY/', 'LIMIT $1', $sql);
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($bind);
        return $stmt;
    }
    public function all(string $sql, array $bind = []): array { return $this->run($sql, $bind)->fetchAll(PDO::FETCH_ASSOC); }
    public function one(string $sql, array $bind = []): ?array { return $this->run($sql, $bind)->fetch(PDO::FETCH_ASSOC) ?: null; }
    public function execute(string $sql, array $bind = []): int { return $this->run($sql, $bind)->rowCount(); }
    public function has(string $table, string $column): bool
    {
        return $this->column($table, $column) !== [];
    }
    public function column(string $table, string $column): array
    {
        foreach ($this->all("PRAGMA table_info($table)") as $info) {
            if ($info['name'] === $column) {
                return ['NULLABLE' => $info['notnull'] ? 'N' : 'Y'];
            }
        }
        return [];
    }
    public function insert(string $table, array $values, ?string $idColumn = null, string $prefix = ''): ?string
    {
        $id = null;
        if ($idColumn !== null) {
            $id = $prefix . bin2hex(random_bytes(6));
            $values[$idColumn] = $id;
        }
        foreach ($values as $column => $value) {
            if ($value instanceof DateTimeInterface) {
                $values[$column] = $value->format('Y-m-d H:i:s');
            }
        }
        $columns = array_keys($values);
        $this->execute("INSERT INTO $table (" . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')', $values);
        return $id;
    }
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
