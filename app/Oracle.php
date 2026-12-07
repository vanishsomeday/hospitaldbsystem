<?php
declare(strict_types=1);

require_once __DIR__ . '/HospitalIdentifiers.php';

final class OracleError extends RuntimeException {}

final class Oracle
{
    private $connection;
    private array $columns = [];
    private array $aliases = [];

    public function __construct(array $config)
    {
        if (!function_exists('oci_connect')) {
            throw new RuntimeException('PHP OCI8 확장이 필요합니다. 서버에서 php -m으로 확인하세요.');
        }
        if (empty($config['user']) || !isset($config['password']) || $config['password'] === '') {
            throw new RuntimeException('hospital.local.php에 Oracle 계정과 비밀번호를 입력하세요.');
        }
        $this->connection = @oci_connect($config['user'], $config['password'], $config['dsn'], 'AL32UTF8');
        if (!$this->connection) {
            $this->fail(null);
        }
        $this->execute("ALTER SESSION SET TIME_ZONE = 'Asia/Seoul'");
        $this->execute("ALTER SESSION SET NLS_NUMERIC_CHARACTERS = '.,'");
        foreach ($this->all('SELECT table_name, column_name, nullable, data_type, char_length, data_default, identity_column FROM user_tab_columns
                             WHERE table_name IN (\'PATIENTS\',\'DEPARTMENTS\',\'DOCTORS\',\'APPOINTMENTS\',\'MEDICAL_RECORDS\',\'TEST_ITEMS\',\'TEST_RECORDS\',\'MEDICINES\',\'PRESCRIPTIONS\',\'ROOMS\',\'BEDS\',\'ADMISSIONS\',\'PAYMENTS\')') as $row) {
            $this->columns[$row['TABLE_NAME']][$row['COLUMN_NAME']] = $row;
        }

        $choices = [
            'PATIENTS.MEDICAL_HISTORY' => ['MEDICAL_HISTORY', 'PAST_HISTORY', 'HISTORY'],
            'DEPARTMENTS.DEPT_ID' => ['DEPT_ID', 'DEPARTMENT_ID'],
            'DEPARTMENTS.DEPT_NAME' => ['DEPT_NAME', 'DEPARTMENT_NAME'],
            'DEPARTMENTS.LOCATION' => ['LOCATION', 'DEPT_LOCATION'],
            'DOCTORS.DEPT_ID' => ['DEPT_ID', 'DEPARTMENT_ID'],
            'DOCTORS.LICENSE_NO' => ['LICENSE_NO', 'LICENSE_NUMBER', 'LICENSE_NUM'],
            'MEDICINES.STRENGTH' => ['STRENGTH', 'DOSAGE', 'CONTENT', 'CONCENTRATION'],
            'MEDICINES.DOSAGE_FORM' => ['DOSAGE_FORM', 'MED_FORM', 'FORM', 'FORM_TYPE', 'MED_TYPE'],
            'ROOMS.STATUS' => ['STATUS', 'OPERATING_STATUS', 'ROOM_STATUS', 'OP_STATUS'],
        ];
        foreach ($config['columns'] ?? [] as $key => $name) {
            if (!isset($choices[$key])) {
                throw new RuntimeException('설정에서 지원하는 컬럼 별칭을 확인하세요.');
            }
            $choices[$key] = [strtoupper($name)];
        }
        foreach ($choices as $key => $names) {
            [$table] = explode('.', $key);
            foreach ($names as $name) {
                if (preg_match('/^[A-Z][A-Z0-9_]*$/D', $name) && $this->has($table, $name)) {
                    $this->aliases[$key] = $name;
                    break;
                }
            }
        }
        $this->validateSchema();
    }

    private function validateSchema(): void
    {
        $required = [
            'PATIENTS' => 'PATIENT_ID PATIENT_NAME BIRTH_DATE PHONE @MEDICAL_HISTORY',
            'DEPARTMENTS' => '@DEPT_ID @DEPT_NAME @LOCATION',
            'DOCTORS' => 'DOCTOR_ID @DEPT_ID DOC_NAME @LICENSE_NO',
            'APPOINTMENTS' => 'RECEPTION_ID PATIENT_ID DOCTOR_ID RECEPT_DT APPT_DT STATUS APPT_TYPE',
            'MEDICAL_RECORDS' => 'RECORD_ID RECEPTION_ID TREATMENT_DT SYMPTOM DIAGNOSIS',
            'TEST_ITEMS' => 'TEST_CODE TEST_NAME BASE_PRICE',
            'TEST_RECORDS' => 'TEST_ID RECORD_ID TEST_CODE RSV_DT EXEC_DT STATUS RESULT_VAL',
            'MEDICINES' => 'MED_ID MED_NAME @STRENGTH @DOSAGE_FORM',
            'PRESCRIPTIONS' => 'PRES_ID RECORD_ID MED_ID DOSE_AMOUNT DAILY_COUNT TOTAL_DAYS',
            'ROOMS' => 'ROOM_ID ROOM_NO FLOOR @STATUS',
            'BEDS' => 'BED_ID ROOM_ID BED_NO STATUS',
            'ADMISSIONS' => 'ADMIT_ID RECORD_ID BED_ID ADMIT_DT DISCHARGE_DT REASON',
            'PAYMENTS' => 'PAY_ID RECEPTION_ID TOTAL_AMT PATIENT_AMT PAID_AMT STATUS PAY_METHOD PAY_DT',
        ];
        $missing = [];
        foreach ($required as $table => $fields) {
            if (!isset($this->columns[$table])) {
                $missing[] = $table;
                continue;
            }
            foreach (explode(' ', $fields) as $field) {
                $hasColumn = $field[0] === '@'
                    ? isset($this->aliases[$table . '.' . substr($field, 1)])
                    : $this->has($table, $field);
                if (!$hasColumn) {
                    $missing[] = $table . '.' . ltrim($field, '@');
                }
            }
        }
        if ($missing) {
            throw new RuntimeException('Oracle 스키마 확인 필요: ' . implode(', ', $missing) . '. README의 스키마 확인 절차를 참고하세요.');
        }
    }

    public function has(string $table, string $column): bool
    {
        return isset($this->columns[$table][$column]);
    }

    public function name(string $key): string
    {
        return $this->aliases[$key] ?? throw new LogicException('Undefined column alias');
    }

    public function column(string $table, string $column): array
    {
        return $this->columns[$table][$column] ?? [];
    }

    public function insert(string $table, array $values, ?string $idColumn = null, string $prefix = ''): ?string
    {
        $values = HospitalIdentifiers::values($table, $values);
        $id = null;
        if ($idColumn !== null) {
            $info = $this->column($table, $idColumn);
            if ($idColumn !== (HospitalIdentifiers::KEYS[$table] ?? null)
                || !in_array($info['DATA_TYPE'], ['VARCHAR2', 'CHAR', 'NVARCHAR2', 'NCHAR'], true)
                || $info['IDENTITY_COLUMN'] === 'YES') {
                throw new RuntimeException($table . '의 ID 컬럼은 표준 문자열 ID 정책과 호환되어야 합니다.');
            }
            $id = $this->newIdentifier($table, $values);
            if (strlen($id) > (int)$info['CHAR_LENGTH']) throw new RuntimeException('ID 컬럼 길이를 확인하세요.');
            $values = [$idColumn => $id] + $values;
        }
        $tokens = [];
        $bind = [];
        foreach ($values as $value) {
            $name = 'v' . count($bind);
            if ($value instanceof DateTimeInterface) {
                $tokens[] = "TO_DATE(:$name, 'YYYY-MM-DD HH24:MI:SS')";
                $bind[$name] = $value->format('Y-m-d H:i:s');
            } else {
                $tokens[] = ':' . $name;
                $bind[$name] = $value;
            }
        }
        $sql = 'INSERT INTO ' . $table . ' (' . implode(', ', array_keys($values)) . ') VALUES (' . implode(', ', $tokens) . ')';
        $this->execute($sql, $bind);
        return $id;
    }

    public function newIdentifier(string $table, array $values = []): string
    {
        $values = HospitalIdentifiers::values($table, $values);
        return HospitalIdentifiers::generate($table,$values,function(string $t,string $pk,string $p,int $width,bool $bare): string {
            $series = $t . ':' . $p;
            $row = $this->one('SELECT LAST_VALUE FROM HOSP_ID_COUNTERS WHERE SERIES_KEY=:series FOR UPDATE', ['series'=>$series]);
            if (!$row) {
                try {
                    $this->execute('INSERT INTO HOSP_ID_COUNTERS (SERIES_KEY,LAST_VALUE) VALUES (:series,0)', ['series'=>$series]);
                } catch (OracleError $e) {
                    // A concurrent first user may have created the same series while we waited.
                    if ($e->getCode() !== 1) throw $e;
                }
                $row = $this->one('SELECT LAST_VALUE FROM HOSP_ID_COUNTERS WHERE SERIES_KEY=:series FOR UPDATE', ['series'=>$series]);
            }
            if (!$row) throw new RuntimeException('ID 일련번호를 잠그지 못했습니다.');
            $existing=array_column($this->all("SELECT $pk AS ID FROM $t WHERE $pk LIKE :prefix",['prefix'=>$p.'%']),'ID');
            [$id,$last]=HospitalIdentifiers::next($p,$width,$bare,(int)$row['LAST_VALUE'],$existing);
            $this->execute('UPDATE HOSP_ID_COUNTERS SET LAST_VALUE=:last WHERE SERIES_KEY=:series',['last'=>$last,'series'=>$series]);
            return $id;
        });
    }

    public function all(string $sql, array $bind = []): array
    {
        $statement = $this->run($sql, $bind);
        try {
            $rows = [];
            while (($row = oci_fetch_array($statement, OCI_ASSOC | OCI_RETURN_NULLS | OCI_RETURN_LOBS)) !== false) {
                $rows[] = $row;
            }
            return $rows;
        } finally {
            oci_free_statement($statement);
        }
    }

    public function one(string $sql, array $bind = []): ?array
    {
        $statement = $this->run($sql, $bind);
        try {
            $row = oci_fetch_array($statement, OCI_ASSOC | OCI_RETURN_NULLS | OCI_RETURN_LOBS);
            return $row === false ? null : $row;
        } finally {
            oci_free_statement($statement);
        }
    }

    public function execute(string $sql, array $bind = []): int
    {
        $statement = $this->run($sql, $bind);
        try {
            return oci_num_rows($statement);
        } finally {
            oci_free_statement($statement);
        }
    }

    private function run(string $sql, array &$bind, ?string $output = null)
    {
        $sql = preg_replace_callback('/\{([A-Z_]+\.[A-Z_]+)\}/', function (array $match): string {
            return $this->aliases[$match[1]] ?? throw new LogicException('Undefined column alias');
        }, $sql);
        $statement = @oci_parse($this->connection, $sql);
        if (!$statement) {
            $this->fail($this->connection);
        }
        try {
            foreach (array_keys($bind) as $name) {
                // Keep each bound array element alive through oci_execute.
                if (!@oci_bind_by_name($statement, ':' . $name, $bind[$name], $name === $output ? 128 : max(1, strlen((string)$bind[$name])))) {
                    $this->fail($statement);
                }
            }
            if (!@oci_execute($statement, OCI_NO_AUTO_COMMIT)) {
                $this->fail($statement);
            }
            return $statement;
        } catch (Throwable $error) {
            oci_free_statement($statement);
            throw $error;
        }
    }

    public function commit(): void
    {
        if (!@oci_commit($this->connection)) {
            $this->fail($this->connection);
        }
    }

    public function rollback(): void
    {
        @oci_rollback($this->connection);
    }

    private function fail($handle): void
    {
        $error = $handle ? oci_error($handle) : oci_error();
        throw new OracleError(trim($error['message'] ?? 'Oracle 오류'), (int)($error['code'] ?? 0));
    }
}
