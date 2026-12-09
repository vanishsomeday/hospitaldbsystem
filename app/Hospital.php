<?php
declare(strict_types=1);

require_once __DIR__ . '/ListPage.php';

final class InputError extends RuntimeException {}

final class ChartConflict extends RuntimeException
{
    public function __construct(public readonly string $receptionId, public readonly array $draft)
    {
        parent::__construct('차트 내용이나 진료 상태가 변경되어 저장하지 못했습니다.');
    }
}

final class Hospital
{
    public const TERMS = [
        'booked' => '예약완료', 'waiting' => '대기중', 'treating' => '진료중',
        'testing' => '검사대기', 'tested' => '검사완료', 'treated' => '진료완료',
        'admission_queue' => '입원대기', 'admitted' => '입원중',
        'discharged' => '퇴원수납대기', 'paid_visit' => '수납완료', 'cancelled' => '예약취소',
        'scheduled' => '일반진료', 'walk_in' => '당일접수',
        'test_waiting' => '검사대기', 'test_done' => '검사완료', 'test_cancelled' => '검사취소',
        'room_open' => '운영', 'room_closed' => '운영중지',
        'bed_open' => '운영', 'bed_closed' => '운영중지', 'bed_occupied' => '사용중',
        'unpaid' => '미수납', 'partial' => '부분수납', 'paid' => '결제완료',
        'card' => '신용카드', 'cash' => '현금', 'transfer' => '계좌이체',
        'gender_m' => 'M', 'gender_f' => 'F',
    ];

    private const TIME = 'YYYY-MM-DD HH24:MI';
    private const SCHEDULE_DAY = "TRUNC(COALESCE(a.APPT_DT, a.RECEPT_DT)) = TO_DATE(:schedule_day, 'FXYYYY-MM-DD')";
    private array $terms;

    public function __construct(
        private Oracle $db,
        private int $visitFee,
        array $terms = [],
        private bool $syncLegacyBedStatus = false
    )
    {
        $this->terms = array_replace(self::TERMS, $terms);
    }

    public function term(string $key): string
    {
        return $this->terms[$key];
    }

    private function visitStatuses(array $keys): array
    {
        $values = array_map([$this, 'term'], $keys);
        if (in_array('booked', $keys, true)) {
            // Accept the reservation label used by the existing team data and the demo schema.
            $values = array_merge($values, ['예약', '예약완료']);
        }
        return array_unique($values);
    }

    public function visitHasStatus(string $status, string ...$keys): bool
    {
        return in_array($status, $this->visitStatuses($keys), true);
    }

    private function states(array $keys, array &$bind): string
    {
        $tokens = [];
        foreach ($this->visitStatuses($keys) as $value) {
            $name = 'state' . count($bind);
            $bind[$name] = $value;
            $tokens[] = ':' . $name;
        }
        return implode(', ', $tokens);
    }

    private function visitSelect(): string
    {
        return "SELECT a.RECEPTION_ID, a.PATIENT_ID, p.PATIENT_NAME, a.DOCTOR_ID, d.DOC_NAME,
                a.STATUS, a.APPT_TYPE, TO_CHAR(a.APPT_DT, '" . self::TIME . "') AS APPT_TIME,
                TO_CHAR(a.RECEPT_DT, '" . self::TIME . "') AS RECEPT_TIME,
                m.RECORD_ID, m.SYMPTOM, m.DIAGNOSIS, y.PAY_ID, y.STATUS AS PAY_STATUS
                FROM APPOINTMENTS a JOIN PATIENTS p ON p.PATIENT_ID = a.PATIENT_ID
                JOIN DOCTORS d ON d.DOCTOR_ID = a.DOCTOR_ID
                LEFT JOIN MEDICAL_RECORDS m ON m.RECEPTION_ID = a.RECEPTION_ID
                LEFT JOIN PAYMENTS y ON y.RECEPTION_ID = a.RECEPTION_ID";
    }

    public function visits(string $scope, string $query = '', string $doctor = '', ?ListPage $page = null): array
    {
        $bind = [];
        $conditions = [];
        $filter = match ($scope) {
            'clinic' => ['waiting', 'treating', 'tested'],
            'admissions' => ['admission_queue'],
            'billing' => ['treated', 'discharged'],
            default => [],
        };
        if ($filter) {
            $conditions[] = 'a.STATUS IN (' . $this->states($filter, $bind) . ')';
        }
        if ($scope === 'billing') {
            $conditions[] = '(y.PAY_ID IS NULL OR y.PAID_AMT < y.PATIENT_AMT)';
        }
        if ($query !== '') {
            $conditions[] = '(INSTR(UPPER(p.PATIENT_NAME), UPPER(:search)) > 0 OR
                              INSTR(UPPER(a.RECEPTION_ID), UPPER(:search)) > 0 OR
                              INSTR(UPPER(d.DOC_NAME), UPPER(:search)) > 0)';
            $bind['search'] = $query;
        }
        if ($doctor !== '') {
            $conditions[] = 'a.DOCTOR_ID = :doctor';
            $bind['doctor'] = $doctor;
        }
        $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
        $order = in_array($scope, ['clinic', 'admissions'], true) ? 'ASC' : 'DESC';
        $page ??= new ListPage();
        $sort = $page->order("COALESCE(a.APPT_DT, a.RECEPT_DT) $order NULLS LAST, a.RECEPTION_ID", [
            'date_desc' => ['최신 일시순', 'COALESCE(a.APPT_DT, a.RECEPT_DT) DESC NULLS LAST'],
            'date_asc' => ['오래된 일시순', 'COALESCE(a.APPT_DT, a.RECEPT_DT) ASC NULLS LAST'],
            'name_asc' => ['환자명 가나다순', 'p.PATIENT_NAME ASC'],
            'doctor_asc' => ['의사명 가나다순', 'd.DOC_NAME ASC'],
            'status_asc' => ['상태순', 'a.STATUS ASC'],
        ], 'a.RECEPTION_ID');
        return $page->fetch($this->db, $this->visitSelect() . $where . ' ORDER BY ' . $sort, $bind);
    }

    public function scheduledVisits(string $day): array
    {
        return $this->db->all($this->visitSelect() . ' WHERE ' . self::SCHEDULE_DAY . '
            ORDER BY COALESCE(a.APPT_DT, a.RECEPT_DT), a.RECEPTION_ID', ['schedule_day' => $day]);
    }

    public function dashboard(string $day): array
    {
        $bind = ['schedule_day' => $day];
        $booked = $this->states(['booked'], $bind);
        $busy = $this->states(['treating', 'testing', 'tested'], $bind);
        $done = $this->states(['treated', 'admission_queue', 'admitted', 'discharged', 'paid_visit'], $bind);
        $bind['waiting'] = $this->term('waiting');
        return $this->db->one(
            "SELECT COUNT(CASE WHEN STATUS IN ($booked) THEN 1 END) AS BOOKED,
                    COUNT(CASE WHEN STATUS = :waiting THEN 1 END) AS WAITING,
                    COUNT(CASE WHEN STATUS IN ($busy) THEN 1 END) AS BUSY,
                    COUNT(CASE WHEN STATUS IN ($done) THEN 1 END) AS DONE
             FROM APPOINTMENTS a WHERE " . self::SCHEDULE_DAY,
            $bind
        ) ?? [];
    }

    public function patients(string $search = '', string $id = '', ?ListPage $page = null): array
    {
        $gender = $this->db->has('PATIENTS', 'GENDER') ? 'GENDER' : 'NULL AS GENDER';
        $sql = "SELECT PATIENT_ID, PATIENT_NAME, TO_CHAR(BIRTH_DATE, 'YYYY-MM-DD') AS DOB, PHONE,
                       {PATIENTS.MEDICAL_HISTORY} AS HISTORY, $gender FROM PATIENTS";
        if ($id !== '') {
            return $this->db->all($sql . ' WHERE PATIENT_ID = :id', ['id' => $id]);
        }
        $bind = [];
        if ($search !== '') {
            $sql .= ' WHERE INSTR(UPPER(PATIENT_NAME), UPPER(:q)) > 0 OR
                            INSTR(UPPER(CAST(PATIENT_ID AS VARCHAR2(50))), UPPER(:q)) > 0 OR INSTR(PHONE, :q) > 0';
            $bind['q'] = $search;
        }
        $page ??= new ListPage();
        $sort = $page->order('PATIENT_NAME, PATIENT_ID', [
            'name_asc' => ['성명 가나다순', 'PATIENT_NAME ASC'],
            'name_desc' => ['성명 역순', 'PATIENT_NAME DESC'],
            'birth_asc' => ['생년월일 오름차순', 'BIRTH_DATE ASC NULLS LAST'],
            'birth_desc' => ['생년월일 내림차순', 'BIRTH_DATE DESC NULLS LAST'],
            'id_asc' => ['환자 ID순', 'PATIENT_ID ASC'],
        ], 'PATIENT_ID');
        return $page->fetch($this->db, $sql . ' ORDER BY ' . $sort, $bind);
    }

    public function patientHasHistory(string $id): bool
    {
        return $this->db->one('SELECT RECEPTION_ID FROM APPOINTMENTS WHERE PATIENT_ID = :id FETCH FIRST 1 ROW ONLY', ['id' => $id]) !== null;
    }

    public function patientChoices(): array
    {
        return $this->db->all('SELECT PATIENT_ID, PATIENT_NAME FROM PATIENTS ORDER BY PATIENT_NAME, PATIENT_ID');
    }

    public function hasGender(): bool
    {
        return $this->db->has('PATIENTS', 'GENDER');
    }

    public function needsGender(): bool
    {
        return ($this->db->column('PATIENTS', 'GENDER')['NULLABLE'] ?? 'Y') === 'N';
    }

    public function doctors(): array
    {
        return $this->db->all('SELECT d.DOCTOR_ID, d.DOC_NAME, d.{DOCTORS.LICENSE_NO} AS LICENSE_NO,
                                      t.{DEPARTMENTS.DEPT_NAME} AS DEPT_NAME
                               FROM DOCTORS d JOIN DEPARTMENTS t ON t.{DEPARTMENTS.DEPT_ID} = d.{DOCTORS.DEPT_ID}
                               ORDER BY t.{DEPARTMENTS.DEPT_NAME}, d.DOC_NAME');
    }

    public function visit(string $id): array
    {
        return $this->db->one($this->visitSelect() . ' WHERE a.RECEPTION_ID = :id', ['id' => $id])
            ?? throw new InputError('진료 접수를 찾을 수 없습니다.');
    }

    public function history(string $patient, string $currentReception, ?ListPage $page = null): array
    {
        $page ??= new ListPage();
        $sort = $page->order('m.TREATMENT_DT DESC, m.RECORD_ID', [
            'date_desc' => ['진료 최신순', 'm.TREATMENT_DT DESC'],
            'date_asc' => ['진료 오래된순', 'm.TREATMENT_DT ASC'],
            'doctor_asc' => ['의사명 가나다순', 'd.DOC_NAME ASC'],
        ], 'm.RECORD_ID');
        return $page->fetch($this->db, "SELECT m.RECORD_ID, a.RECEPTION_ID, d.DOC_NAME,
                  TO_CHAR(m.TREATMENT_DT, '" . self::TIME . "') AS TREATED, m.SYMPTOM, m.DIAGNOSIS
            FROM MEDICAL_RECORDS m JOIN APPOINTMENTS a ON a.RECEPTION_ID = m.RECEPTION_ID
            JOIN DOCTORS d ON d.DOCTOR_ID = a.DOCTOR_ID
            WHERE a.PATIENT_ID = :patient AND a.RECEPTION_ID <> :current_reception
            ORDER BY $sort", ['patient' => $patient, 'current_reception' => $currentReception], 20);
    }

    public function tests(?string $record = null, ?ListPage $page = null, ?bool $waitingOnly = null): array
    {
        $sql = "SELECT t.TEST_ID, t.STATUS, t.RESULT_VAL, i.TEST_NAME, i.BASE_PRICE, a.RECEPTION_ID, a.PATIENT_ID, p.PATIENT_NAME,
                       TO_CHAR(t.RSV_DT, '" . self::TIME . "') AS RSV_TIME,
                       TO_CHAR(t.EXEC_DT, '" . self::TIME . "') AS EXEC_TIME
                FROM TEST_RECORDS t JOIN TEST_ITEMS i ON t.TEST_CODE = i.TEST_CODE
                JOIN MEDICAL_RECORDS m ON m.RECORD_ID = t.RECORD_ID
                JOIN APPOINTMENTS a ON a.RECEPTION_ID = m.RECEPTION_ID
                JOIN PATIENTS p ON p.PATIENT_ID = a.PATIENT_ID";
        if ($record !== null) {
            return $this->db->all($sql . ' WHERE t.RECORD_ID = :id ORDER BY t.RSV_DT, t.TEST_ID', ['id' => $record]);
        }
        $filter = match ($waitingOnly) {
            true => ' WHERE t.STATUS = :waiting',
            false => ' WHERE t.STATUS <> :waiting OR t.STATUS IS NULL',
            null => '',
        };
        $priority = $waitingOnly === null ? 'CASE WHEN t.STATUS = :waiting THEN 0 ELSE 1 END, ' : '';
        $page ??= new ListPage();
        $sort = $page->order('t.RSV_DT DESC NULLS LAST, t.TEST_ID', [
            'date_desc' => ['예약 최신순', 't.RSV_DT DESC NULLS LAST'],
            'date_asc' => ['예약 오래된순', 't.RSV_DT ASC NULLS LAST'],
            'exec_desc' => ['실시 최신순', 't.EXEC_DT DESC NULLS LAST'],
            'name_asc' => ['환자명 가나다순', 'p.PATIENT_NAME ASC'],
            'test_asc' => ['검사명 가나다순', 'i.TEST_NAME ASC'],
            'status_asc' => ['상태순', 't.STATUS ASC'],
        ], 't.TEST_ID');
        return $page->fetch($this->db, $sql . $filter . ' ORDER BY ' . $priority . $sort, ['waiting' => $this->term('test_waiting')]);
    }

    public function prescriptions(string $record): array
    {
        return $this->db->all('SELECT m.MED_NAME, m.{MEDICINES.STRENGTH} AS STRENGTH,
                                      p.DOSE_AMOUNT, p.DAILY_COUNT, p.TOTAL_DAYS
                               FROM PRESCRIPTIONS p JOIN MEDICINES m ON m.MED_ID = p.MED_ID
                               WHERE p.RECORD_ID = :id ORDER BY m.MED_NAME, p.PRES_ID', ['id' => $record]);
    }

    public function beds(): array
    {
        return $this->db->all('SELECT b.BED_ID, b.BED_NO, b.STATUS, r.ROOM_NO, r.FLOOR,
                                      r.{ROOMS.STATUS} AS ROOM_STATUS, ad.ADMIT_ID, p.PATIENT_ID, p.PATIENT_NAME
                               FROM BEDS b JOIN ROOMS r ON r.ROOM_ID = b.ROOM_ID
                               LEFT JOIN ADMISSIONS ad ON ad.BED_ID = b.BED_ID AND ad.DISCHARGE_DT IS NULL
                               LEFT JOIN MEDICAL_RECORDS m ON m.RECORD_ID = ad.RECORD_ID
                               LEFT JOIN APPOINTMENTS a ON a.RECEPTION_ID = m.RECEPTION_ID
                               LEFT JOIN PATIENTS p ON p.PATIENT_ID = a.PATIENT_ID
                               ORDER BY r.FLOOR, r.ROOM_NO, b.BED_NO');
    }

    public function bedOpen(array $bed): bool
    {
        return $bed['ADMIT_ID'] === null && $this->bedOperational($bed['STATUS'] ?? null)
            && $bed['ROOM_STATUS'] === $this->term('room_open');
    }

    public function bedOperational(?string $status): bool
    {
        return match ($status) {
            $this->term('bed_open') => true,
            $this->term('bed_closed'), $this->term('bed_occupied') => false,
            '운영', '사용가능' => true,
            default => false,
        };
    }

    public function stays(?string $record = null, ?ListPage $page = null): array
    {
        $sql = "SELECT ad.ADMIT_ID, a.RECEPTION_ID, a.PATIENT_ID, p.PATIENT_NAME, r.ROOM_NO, b.BED_NO, ad.REASON,
                       TO_CHAR(ad.ADMIT_DT, '" . self::TIME . "') AS ADMIT_TIME,
                       TO_CHAR(ad.DISCHARGE_DT, '" . self::TIME . "') AS DISCHARGE_TIME
                FROM ADMISSIONS ad JOIN MEDICAL_RECORDS m ON m.RECORD_ID = ad.RECORD_ID
                JOIN APPOINTMENTS a ON a.RECEPTION_ID = m.RECEPTION_ID JOIN PATIENTS p ON p.PATIENT_ID = a.PATIENT_ID
                JOIN BEDS b ON ad.BED_ID = b.BED_ID JOIN ROOMS r ON r.ROOM_ID = b.ROOM_ID";
        if ($record !== null) {
            return $this->db->all($sql . ' WHERE ad.RECORD_ID = :id', ['id' => $record]);
        }
        $page ??= new ListPage();
        $sort = $page->order('CASE WHEN ad.DISCHARGE_DT IS NULL THEN 0 ELSE 1 END, ad.ADMIT_DT DESC, ad.ADMIT_ID', [
            'date_desc' => ['입원 최신순', 'ad.ADMIT_DT DESC NULLS LAST'],
            'date_asc' => ['입원 오래된순', 'ad.ADMIT_DT ASC NULLS LAST'],
            'name_asc' => ['환자명 가나다순', 'p.PATIENT_NAME ASC'],
            'room_asc' => ['병실·병상순', 'r.ROOM_NO ASC, b.BED_NO ASC'],
        ], 'ad.ADMIT_ID');
        return $page->fetch($this->db, $sql . ' ORDER BY ' . $sort, [], 100);
    }

    public function testCatalog(): array
    {
        return $this->db->all('SELECT TEST_CODE, TEST_NAME, BASE_PRICE FROM TEST_ITEMS ORDER BY TEST_NAME');
    }

    public function medicineCatalog(): array
    {
        return $this->db->all('SELECT MED_ID, MED_NAME, {MEDICINES.STRENGTH} AS STRENGTH,
                              {MEDICINES.DOSAGE_FORM} AS DOSAGE_FORM FROM MEDICINES ORDER BY MED_NAME');
    }

    public function master(): array
    {
        return [
            'departments' => $this->db->all('SELECT {DEPARTMENTS.DEPT_ID} AS DEPT_ID,
                        {DEPARTMENTS.DEPT_NAME} AS DEPT_NAME, {DEPARTMENTS.LOCATION} AS LOCATION FROM DEPARTMENTS ORDER BY DEPT_NAME'),
            'doctors' => $this->doctors(),
            'tests' => $this->testCatalog(),
            'medicines' => $this->medicineCatalog(),
            'rooms' => $this->db->all('SELECT ROOM_ID, ROOM_NO, FLOOR, {ROOMS.STATUS} AS STATUS FROM ROOMS ORDER BY FLOOR, ROOM_NO'),
            'beds' => $this->beds(),
        ];
    }

    public function payments(?ListPage $page = null): array
    {
        $page ??= new ListPage();
        $sort = $page->order('y.PAY_DT DESC NULLS LAST, y.PAY_ID', [
            'date_desc' => ['수납 최신순', 'y.PAY_DT DESC NULLS LAST'],
            'date_asc' => ['수납 오래된순', 'y.PAY_DT ASC NULLS LAST'],
            'name_asc' => ['환자명 가나다순', 'p.PATIENT_NAME ASC'],
            'amount_desc' => ['청구금액 높은순', 'y.TOTAL_AMT DESC'],
            'amount_asc' => ['청구금액 낮은순', 'y.TOTAL_AMT ASC'],
            'status_asc' => ['상태순', 'y.STATUS ASC'],
        ], 'y.PAY_ID');
        return $page->fetch($this->db, "SELECT y.PAY_ID, y.RECEPTION_ID, a.PATIENT_ID, p.PATIENT_NAME, y.TOTAL_AMT, y.PATIENT_AMT,
            y.PAID_AMT, y.STATUS, y.PAY_METHOD, TO_CHAR(y.PAY_DT, '" . self::TIME . "') AS PAID_TIME
            FROM PAYMENTS y JOIN APPOINTMENTS a ON a.RECEPTION_ID = y.RECEPTION_ID
            JOIN PATIENTS p ON p.PATIENT_ID = a.PATIENT_ID
            ORDER BY $sort", [], 100);
    }

    public function bill(string $id): array
    {
        $visit = $this->visit($id);
        $record = $visit['RECORD_ID'] ?? throw new InputError('진료기록을 먼저 작성하세요.');
        $tests = array_values(array_filter($this->tests($record), fn(array $row): bool => $row['STATUS'] === $this->term('test_done')));
        $testFee = 0;
        foreach ($tests as $row) {
            $testFee += cents((string)$row['BASE_PRICE']);
        }
        return [
            'visit' => $visit, 'tests' => $tests, 'test_cost' => $testFee, 'fee' => $this->visitFee * 100,
            'prescriptions' => $this->prescriptions($record), 'stay' => $this->stays($record)[0] ?? null,
            'payment' => $this->db->one("SELECT PAY_ID, TOTAL_AMT, PATIENT_AMT, PAID_AMT,
              STATUS, PAY_METHOD, TO_CHAR(PAY_DT, '" . self::TIME . "') AS PAID_TIME
              FROM PAYMENTS WHERE RECEPTION_ID = :id", ['id' => $id]),
        ];
    }

    public function act(string $action, string $page): array
    {
        $id = in_array($action, ['patient_save', 'book', 'master_add', 'room_toggle', 'bed_toggle'], true) ? '' : field('id', 50);
        return match ($action) {
            'patient_save' => $this->savePatient(),
            'patient_delete' => $this->deletePatient($id),
            'book' => $this->book(),
            'check_in', 'cancel', 'start' => $this->transition($id, $action, $page === 'dashboard'),
            'save_chart', 'test_order', 'prescribe', 'finish', 'refer' => $this->chartAction($id, $action),
            'save_result', 'cancel_test' => $this->testAction($id, $action),
            'admit', 'discharge' => $this->admissionAction($id, $action),
            'invoice', 'collect' => $this->billingAction($id, $action),
            'master_add' => $this->masterAdd(),
            'room_toggle', 'bed_toggle' => $this->masterToggle($action),
            default => throw new InputError('지원하지 않는 작업입니다.'),
        };
    }

    private function lockReception(string $id): array
    {
        return $this->db->one('SELECT RECEPTION_ID, PATIENT_ID, STATUS FROM APPOINTMENTS WHERE RECEPTION_ID = :id FOR UPDATE', ['id' => $id])
            ?? throw new InputError('진료 접수를 찾을 수 없습니다.');
    }

    private function lockedVisit(string $id, array $allowed): array
    {
        $row = $this->lockReception($id);
        if (!$this->visitHasStatus($row['STATUS'], ...$allowed)) {
            throw new InputError('현재 접수 상태에서 처리할 수 없습니다. 화면을 새로고침하세요.');
        }
        return $row;
    }

    private function setVisit(string $id, string $state): void
    {
        $this->db->execute('UPDATE APPOINTMENTS SET STATUS = :status WHERE RECEPTION_ID = :id',
            ['id' => $id, 'status' => $this->term($state)]);
    }

    private function savePatient(): array
    {
        $id = field('id', 50, false);
        $name = field('name', 100);
        $birth = dateField('birth', 'Y-m-d');
        $phone = field('phone', 30);
        $history = field('history', 1000, false);
        if ($birth > new DateTimeImmutable('today') || !preg_match('/^[0-9+() -]{3,30}$/D', $phone) || !preg_match('/[0-9]/', $phone)) {
            throw new InputError('생년월일 또는 전화번호를 확인하세요.');
        }
        $data = ['PATIENT_NAME' => $name, 'BIRTH_DATE' => $birth, 'PHONE' => $phone, '{PATIENTS.MEDICAL_HISTORY}' => $history];
        if ($this->hasGender()) {
            $data['GENDER'] = field('gender', 20, $this->needsGender());
        }
        if ($id === '') {
            $id = $this->db->insert('PATIENTS', $data, 'PATIENT_ID', 'P');
        } else {
            $updated = $this->db->execute("UPDATE PATIENTS SET PATIENT_NAME = :name, BIRTH_DATE = TO_DATE(:dob,'YYYY-MM-DD'),
                PHONE = :phone, {PATIENTS.MEDICAL_HISTORY} = :history" . ($this->hasGender() ? ', GENDER = :gender' : '') . ' WHERE PATIENT_ID = :id',
                ['id' => $id, 'name' => $name, 'dob' => $birth->format('Y-m-d'), 'phone' => $phone, 'history' => $history]
                + ($this->hasGender() ? ['gender' => $data['GENDER']] : []));
            if (!$updated) {
                throw new InputError('환자를 찾을 수 없습니다.');
            }
        }
        return ['patients', ['patient' => $id], '환자 정보를 저장했습니다.'];
    }

    private function deletePatient(string $id): array
    {
        if (field('confirm_delete', 3) !== 'yes') {
            throw new InputError('환자 삭제 확인을 선택하세요.');
        }
        if (!$this->db->one('SELECT PATIENT_ID FROM PATIENTS WHERE PATIENT_ID = :id FOR UPDATE', ['id' => $id])) {
            throw new InputError('환자를 찾을 수 없습니다.');
        }
        if ($this->patientHasHistory($id)) {
            throw new InputError('예약·접수 이력이 있는 환자는 삭제할 수 없습니다.');
        }
        if (!$this->db->execute('DELETE FROM PATIENTS WHERE PATIENT_ID = :id', ['id' => $id])) {
            throw new InputError('환자를 찾을 수 없습니다.');
        }
        return ['patients', [], '환자를 삭제했습니다.'];
    }

    private function book(): array
    {
        $selection = field('patient', 160);
        $parts = explode(' · ', $selection);
        $patient = boundedText(array_pop($parts), 50);
        $patientRow = $this->db->one('SELECT PATIENT_NAME FROM PATIENTS WHERE PATIENT_ID = :id FOR UPDATE', ['id' => $patient]);
        if (!$patientRow || ($selection !== $patient && $selection !== $patientRow['PATIENT_NAME'] . ' · ' . $patient)) {
            throw new InputError('환자 검색 목록에서 환자를 선택하거나 정확한 환자 ID를 입력하세요.');
        }
        $doctor = field('doctor', 50);
        $kind = choice('kind', ['scheduled', 'walk_in']);
        $now = new DateTimeImmutable();
        $appointment = $kind === 'scheduled' ? dateField('appointment', 'Y-m-d\TH:i') : $now;
        if ($kind === 'scheduled' && $appointment <= $now) {
            throw new InputError('예약 일시는 현재보다 이후여야 합니다.');
        }
        if (!$this->db->one('SELECT DOCTOR_ID FROM DOCTORS WHERE DOCTOR_ID = :id FOR UPDATE', ['id' => $doctor])) {
            throw new InputError('의사를 찾을 수 없습니다.');
        }
        if ($kind === 'scheduled') {
            $conflict = $this->db->one("SELECT CASE WHEN PATIENT_ID = :patient THEN 1 ELSE 0 END AS PATIENT_CONFLICT
                FROM APPOINTMENTS WHERE (PATIENT_ID = :patient OR DOCTOR_ID = :doctor)
                AND APPT_DT >= TO_DATE(:time, 'YYYY-MM-DD HH24:MI')
                AND APPT_DT < TO_DATE(:time, 'YYYY-MM-DD HH24:MI') + 1/1440 AND STATUS <> :cancelled FETCH FIRST 1 ROW ONLY",
                ['patient' => $patient, 'doctor' => $doctor, 'time' => $appointment->format('Y-m-d H:i'), 'cancelled' => $this->term('cancelled')]);
            if ($conflict) {
                throw new InputError((int)$conflict['PATIENT_CONFLICT'] === 1
                    ? '이 환자는 같은 시각에 이미 예약이 있습니다.'
                    : '해당 의사의 같은 시각에 예약이 있습니다.');
            }
        }
        $registered = $kind === 'walk_in' || $this->db->column('APPOINTMENTS', 'RECEPT_DT')['NULLABLE'] === 'N' ? $now : null;
        $this->db->insert('APPOINTMENTS', [
            'PATIENT_ID' => $patient, 'DOCTOR_ID' => $doctor, 'RECEPT_DT' => $registered, 'APPT_DT' => $appointment,
            'STATUS' => $this->term($kind === 'walk_in' ? 'waiting' : 'booked'), 'APPT_TYPE' => $this->term($kind),
        ], 'RECEPTION_ID', 'R');
        return ['reception', [], $kind === 'walk_in' ? '당일 진료 대기열에 추가했습니다.' : '진료를 예약했습니다.'];
    }

    private function transition(string $id, string $action, bool $onDashboard): array
    {
        $returnPage = $onDashboard ? 'dashboard' : 'reception';
        if ($action === 'check_in') {
            $this->lockedVisit($id, ['booked']);
            $this->db->execute('UPDATE APPOINTMENTS SET STATUS = :status, RECEPT_DT = CURRENT_DATE WHERE RECEPTION_ID = :id',
                ['id' => $id, 'status' => $this->term('waiting')]);
            return [$returnPage, [], '내원을 확인했습니다.'];
        }
        if ($action === 'cancel') {
            $this->lockedVisit($id, ['booked', 'waiting']);
            $this->setVisit($id, 'cancelled');
            return [$returnPage, [], '예약 또는 접수를 취소했습니다.'];
        }
        $this->lockedVisit($id, ['waiting', 'tested']);
        $this->setVisit($id, 'treating');
        if ($onDashboard) {
            return ['dashboard', [], '진료를 시작했습니다.'];
        }
        return ['chart', ['id' => $id], '진료를 시작했습니다.'];
    }

    public static function chartVersion(string $receptionId, ?array $chart): string
    {
        return hash('sha256', serialize([
            $receptionId, $chart['RECORD_ID'] ?? null, $chart['SYMPTOM'] ?? null, $chart['DIAGNOSIS'] ?? null,
        ]));
    }

    private function chartAction(string $id, string $action): array
    {
        if (in_array($action, ['save_chart', 'finish', 'refer'], true)) {
            $data = ['SYMPTOM' => field('symptom', 1000, $action !== 'save_chart'),
                     'DIAGNOSIS' => field('diagnosis', 1000, $action !== 'save_chart')];
            // The reception lock also serializes two tabs creating the first chart.
            $visit = $this->lockReception($id);
            $chart = $this->db->one('SELECT RECORD_ID, SYMPTOM, DIAGNOSIS FROM MEDICAL_RECORDS WHERE RECEPTION_ID = :id FOR UPDATE', ['id' => $id]);
            if (!$this->visitHasStatus($visit['STATUS'], 'treating', 'tested')
                || !hash_equals(self::chartVersion($id, $chart), field('chart_version', 64, false))) {
                throw new ChartConflict($id, $data);
            }
            $record = $chart['RECORD_ID'] ?? null;
            if ($record === null) {
                $record = $this->db->insert('MEDICAL_RECORDS', ['RECEPTION_ID' => $id, 'TREATMENT_DT' => new DateTimeImmutable()] + $data, 'RECORD_ID', 'MR');
            } else {
                $this->db->execute('UPDATE MEDICAL_RECORDS SET SYMPTOM = :symptom, DIAGNOSIS = :diagnosis WHERE RECORD_ID = :id',
                    ['symptom' => $data['SYMPTOM'], 'diagnosis' => $data['DIAGNOSIS'], 'id' => $record]);
            }
            if ($action !== 'save_chart') {
                $this->setVisit($id, $action === 'finish' ? 'treated' : 'admission_queue');
            }
            $message = match ($action) {
                'finish' => '진료를 완료하고 수납 대기열로 보냈습니다.',
                'refer' => '입원 의뢰를 등록했습니다.',
                default => '진료기록을 저장했습니다.',
            };
        } else {
            $this->lockedVisit($id, ['treating', 'tested']);
            $record = $this->db->one('SELECT RECORD_ID FROM MEDICAL_RECORDS WHERE RECEPTION_ID = :id', ['id' => $id])['RECORD_ID'] ?? null;
            if ($record === null) {
                throw new InputError('진료기록을 먼저 저장하세요.');
            }
            if ($action === 'test_order') {
                $codes = $_POST['tests'] ?? [];
                if (!is_array($codes) || count($codes) < 1 || count($codes) > 20) {
                    throw new InputError('검사 항목을 1~20개 선택하세요.');
                }
                $scheduled = dateField('scheduled', 'Y-m-d\TH:i', false) ?? new DateTimeImmutable();
                foreach (array_unique(array_map(fn($code): string => boundedText($code, 30), $codes)) as $code) {
                    $this->db->insert('TEST_RECORDS', ['RECORD_ID' => $record, 'TEST_CODE' => $code, 'RSV_DT' => $scheduled,
                        'STATUS' => $this->term('test_waiting')], 'TEST_ID', 'T');
                }
                $this->setVisit($id, 'testing');
                $message = '검사 오더를 등록했습니다.';
            } else {
                $dose = decimalField('dose', 6, 3);
                if ((float)$dose <= 0) {
                    throw new InputError('1회 투여량은 양수여야 합니다.');
                }
                $medicine = field('medicine', 50);
                if ($this->db->one('SELECT PRES_ID FROM PRESCRIPTIONS
                    WHERE RECORD_ID = :record_id AND MED_ID = :medicine FETCH FIRST 1 ROW ONLY',
                    ['record_id' => $record, 'medicine' => $medicine])) {
                    throw new InputError('이 진료에 이미 등록된 약품입니다.');
                }
                $this->db->insert('PRESCRIPTIONS', ['RECORD_ID' => $record, 'MED_ID' => $medicine, 'DOSE_AMOUNT' => $dose,
                    'DAILY_COUNT' => integerField('daily', 1, 999), 'TOTAL_DAYS' => integerField('days', 1, 99999)], 'PRES_ID', 'RX');
                $message = '처방을 등록했습니다.';
            }
        }
        return ['chart', ['id' => $id], $message];
    }

    private function testAction(string $id, string $action): array
    {
        $row = $this->db->one('SELECT t.RECORD_ID, m.RECEPTION_ID FROM TEST_RECORDS t
            JOIN MEDICAL_RECORDS m ON m.RECORD_ID = t.RECORD_ID WHERE t.TEST_ID = :id', ['id' => $id]);
        if (!$row) {
            throw new InputError('검사기록을 찾을 수 없습니다.');
        }
        $this->lockedVisit($row['RECEPTION_ID'], ['testing']);
        $done = $action === 'save_result';
        $sql = $done ? 'STATUS = :status, RESULT_VAL = :result, EXEC_DT = CURRENT_DATE' : 'STATUS = :status';
        $bind = ['id' => $id, 'status' => $this->term($done ? 'test_done' : 'test_cancelled'), 'waiting' => $this->term('test_waiting')];
        if ($done) {
            $bind['result'] = field('result', 1000);
        }
        if (!$this->db->execute("UPDATE TEST_RECORDS SET $sql WHERE TEST_ID = :id AND STATUS = :waiting", $bind)) {
            throw new InputError('이미 처리된 검사입니다.');
        }
        $pending = $this->db->one('SELECT COUNT(*) AS N FROM TEST_RECORDS WHERE RECORD_ID = :id AND STATUS = :waiting',
            ['id' => $row['RECORD_ID'], 'waiting' => $this->term('test_waiting')]);
        if ((int)$pending['N'] === 0) {
            $this->setVisit($row['RECEPTION_ID'], 'tested');
        }
        return ['lab', [], $done ? '검사 결과를 저장했습니다.' : '검사를 취소했습니다.'];
    }

    private function admissionAction(string $id, string $action): array
    {
        if ($action === 'admit') {
            $visit = $this->lockedVisit($id, ['admission_queue']);
            $record = $this->db->one('SELECT RECORD_ID FROM MEDICAL_RECORDS WHERE RECEPTION_ID = :id', ['id' => $id])['RECORD_ID']
                ?? throw new InputError('진료기록이 없습니다.');
            $bed = field('bed', 50);
            $this->db->one('SELECT PATIENT_ID FROM PATIENTS WHERE PATIENT_ID = :id FOR UPDATE', ['id' => $visit['PATIENT_ID']]);
            $info = $this->lockBed($bed);
            if ($info['ROOM_STATUS'] !== $this->term('room_open') || !$this->bedOperational($info['STATUS'] ?? null)) {
                throw new InputError('운영 중인 빈 병상을 선택하세요.');
            }
            $clock = $this->db->one("SELECT TO_CHAR(CURRENT_DATE, 'YYYY-MM-DD HH24:MI:SS') AS CLOCK_TIME FROM DUAL");
            $admittedAt = new DateTimeImmutable($clock['CLOCK_TIME']);
            if ($this->db->one("SELECT ADMIT_ID FROM ADMISSIONS WHERE BED_ID = :id
                AND (DISCHARGE_DT IS NULL OR (ADMIT_DT < DISCHARGE_DT
                    AND DISCHARGE_DT > TO_DATE(:admitted, 'YYYY-MM-DD HH24:MI:SS')))
                FETCH FIRST 1 ROW ONLY", ['id' => $bed, 'admitted' => $clock['CLOCK_TIME']])) {
                throw new InputError('해당 병상에 입원 기간이 겹치는 환자가 있습니다.');
            }
            if ($this->db->one('SELECT ad.ADMIT_ID FROM ADMISSIONS ad JOIN MEDICAL_RECORDS m ON m.RECORD_ID = ad.RECORD_ID
                JOIN APPOINTMENTS a ON a.RECEPTION_ID = m.RECEPTION_ID
                WHERE a.PATIENT_ID = :patient AND (ad.DISCHARGE_DT IS NULL OR (ad.ADMIT_DT < ad.DISCHARGE_DT AND ad.DISCHARGE_DT > CURRENT_DATE)) FETCH FIRST 1 ROW ONLY', ['patient' => $visit['PATIENT_ID']])) {
                throw new InputError('이미 입원 중인 환자입니다.');
            }
            $this->db->insert('ADMISSIONS', ['RECORD_ID' => $record, 'BED_ID' => $bed,
                'ADMIT_DT' => $admittedAt, 'REASON' => field('reason', 1000)], 'ADMIT_ID', 'AD');
            if ($this->syncLegacyBedStatus) {
                $this->db->execute('UPDATE BEDS SET STATUS = :occupied WHERE BED_ID = :bed',
                    ['occupied' => $this->term('bed_occupied'), 'bed' => $bed]);
            }
            $this->setVisit($id, 'admitted');
            return ['wards', [], '입원과 병상 배정을 완료했습니다.'];
        }

        $this->lockedVisit($id, ['admitted']);
        $stay = $this->db->one('SELECT ad.ADMIT_ID, ad.BED_ID FROM ADMISSIONS ad
            JOIN MEDICAL_RECORDS m ON m.RECORD_ID = ad.RECORD_ID
            WHERE m.RECEPTION_ID = :id AND ad.DISCHARGE_DT IS NULL', ['id' => $id])
            ?? throw new InputError('재원 중인 입원 기록이 없습니다.');
        $this->lockBed($stay['BED_ID']);
        if (!$this->db->execute('UPDATE ADMISSIONS SET DISCHARGE_DT = CURRENT_DATE
            WHERE ADMIT_ID = :id AND DISCHARGE_DT IS NULL AND ADMIT_DT <= CURRENT_DATE', ['id' => $stay['ADMIT_ID']])) {
            throw new InputError('입원일시를 확인하세요.');
        }
        $this->db->execute('UPDATE BEDS SET STATUS = :open WHERE BED_ID = :id AND STATUS = :occupied',
            ['id' => $stay['BED_ID'], 'open' => $this->term('bed_open'), 'occupied' => $this->term('bed_occupied')]);
        $this->setVisit($id, 'discharged');
        return ['wards', [], '퇴원 처리하고 수납 대기열로 보냈습니다.'];
    }

    private function lockBed(string $id): array
    {
        $bed = $this->db->one('SELECT ROOM_ID FROM BEDS WHERE BED_ID = :id', ['id' => $id])
            ?? throw new InputError('병상을 찾을 수 없습니다.');
        $room = $this->db->one('SELECT {ROOMS.STATUS} AS ROOM_STATUS FROM ROOMS WHERE ROOM_ID = :id FOR UPDATE', ['id' => $bed['ROOM_ID']])
            ?? throw new InputError('병실을 찾을 수 없습니다.');
        $bed = $this->db->one('SELECT STATUS FROM BEDS WHERE BED_ID = :id AND ROOM_ID = :room FOR UPDATE',
            ['id' => $id, 'room' => $bed['ROOM_ID']]) ?? throw new InputError('병상을 다시 선택하세요.');
        return $bed + $room;
    }

    private function billingAction(string $id, string $action): array
    {
        $this->lockedVisit($id, ['treated', 'discharged']);
        $bill = $this->bill($id);
        if ($action === 'invoice') {
            if ($bill['payment'] !== null) {
                throw new InputError('이미 확정한 청구입니다.');
            }
            $drugFee = $bill['prescriptions'] ? moneyField('drug_fee') : 0;
            $roomFee = $bill['stay'] && $bill['stay']['DISCHARGE_TIME'] !== null ? moneyField('room_fee') : 0;
            $total = $bill['fee'] + $bill['test_cost'] + $drugFee + $roomFee;
            $share = moneyField('patient_charge');
            if ($share > $total || $total > 999999999999) {
                throw new InputError('총 청구금액과 환자 부담금을 확인하세요.');
            }
            $this->db->insert('PAYMENTS', [
                'RECEPTION_ID' => $id, 'TOTAL_AMT' => moneyNumber($total), 'PATIENT_AMT' => moneyNumber($share),
                'PAID_AMT' => 0, 'STATUS' => $this->term($share > 0 ? 'unpaid' : 'paid'),
            ], 'PAY_ID', 'PM');
            if ($share === 0) {
                $this->setVisit($id, 'paid_visit');
            }
            return ['bill', ['id' => $id], '청구금액을 확정했습니다.'];
        }
        $payment = $bill['payment'] ?? throw new InputError('청구를 먼저 확정하세요.');
        $previous = cents((string)$payment['PAID_AMT']);
        $share = cents((string)$payment['PATIENT_AMT']);
        $amount = moneyField('amount');
        if (moneyField('previous') !== $previous) {
            throw new InputError('수납 내역이 변경되었습니다. 표시된 잔액을 확인하세요.');
        }
        if ($amount <= 0 || $previous + $amount > $share) {
            throw new InputError('양수이면서 환자 부담금 잔액 이내인 금액을 입력하세요.');
        }
        $totalPaid = $previous + $amount;
        $complete = $totalPaid === $share;
        $this->db->execute('UPDATE PAYMENTS SET PAID_AMT = :total, STATUS = :status,
            PAY_METHOD = :method, PAY_DT = CURRENT_DATE WHERE PAY_ID = :id', [
            'total' => moneyNumber($totalPaid), 'status' => $this->term($complete ? 'paid' : 'partial'),
            'method' => $this->term(choice('method', ['card', 'cash', 'transfer'])), 'id' => $payment['PAY_ID'],
        ]);
        if ($complete) {
            $this->setVisit($id, 'paid_visit');
        }
        return ['bill', ['id' => $id], $complete ? '수납을 완료했습니다.' : '부분 수납을 기록했습니다.'];
    }

    private function masterAdd(): array
    {
        switch (choice('entity', ['department', 'doctor', 'test', 'medicine', 'room', 'bed'])) {
            case 'department':
                $this->db->insert('DEPARTMENTS', [
                    '{DEPARTMENTS.DEPT_NAME}' => field('name', 100), '{DEPARTMENTS.LOCATION}' => field('location', 100),
                ], $this->db->name('DEPARTMENTS.DEPT_ID'), 'DP');
                break;
            case 'doctor':
                $this->db->insert('DOCTORS', ['DOC_NAME' => field('name', 100), '{DOCTORS.DEPT_ID}' => field('department', 50),
                    '{DOCTORS.LICENSE_NO}' => field('license', 50)], 'DOCTOR_ID', 'DR');
                break;
            case 'test':
                $code = strtoupper(field('code', 30));
                if (!preg_match('/^[A-Z0-9_-]+$/D', $code)) {
                    throw new InputError('검사 코드는 영문, 숫자, _ 또는 - 으로 입력하세요.');
                }
                $this->db->insert('TEST_ITEMS', ['TEST_CODE' => $code, 'TEST_NAME' => field('name', 100),
                    'BASE_PRICE' => moneyNumber(moneyField('price'))]);
                break;
            case 'medicine':
                $values = ['MED_NAME' => field('name', 100), '{MEDICINES.STRENGTH}' => field('strength', 60),
                           '{MEDICINES.DOSAGE_FORM}' => field('form', 60)];
                if ($this->db->has('MEDICINES', 'UNIT_PRICE')) {
                    $values['UNIT_PRICE'] = 0;
                }
                $this->db->insert('MEDICINES', $values, 'MED_ID', 'MD');
                break;
            case 'room':
                $values = ['ROOM_NO' => field('room_no', 20), 'FLOOR' => integerField('floor', -10, 99),
                           '{ROOMS.STATUS}' => $this->term('room_open')];
                if ($this->db->has('ROOMS', 'DAILY_RATE')) {
                    $values['DAILY_RATE'] = 0;
                }
                $this->db->insert('ROOMS', $values, 'ROOM_ID', 'RM');
                break;
            case 'bed':
                $this->db->insert('BEDS', ['ROOM_ID' => field('room', 50), 'BED_NO' => field('bed_no', 20),
                    'STATUS' => $this->term('bed_open')], 'BED_ID', 'BD');
                break;
        }
        return ['master', ['section' => choice('section', ['staff', 'catalog', 'wards'])], '기초정보를 등록했습니다.'];
    }

    private function masterToggle(string $action): array
    {
        $id = field('id', 50);
        if ($action === 'room_toggle') {
            $row = $this->db->one('SELECT {ROOMS.STATUS} AS STATUS FROM ROOMS WHERE ROOM_ID = :id FOR UPDATE', ['id' => $id])
                ?? throw new InputError('병실을 찾을 수 없습니다.');
            $open = $row['STATUS'] === $this->term('room_open');
            if ($open && $this->db->one('SELECT ad.ADMIT_ID FROM ADMISSIONS ad JOIN BEDS b ON b.BED_ID = ad.BED_ID
                WHERE b.ROOM_ID = :id AND ad.DISCHARGE_DT IS NULL FETCH FIRST 1 ROW ONLY', ['id' => $id])) {
                throw new InputError('재원 환자가 있는 병실은 운영을 중지할 수 없습니다.');
            }
            $this->db->execute('UPDATE ROOMS SET {ROOMS.STATUS} = :status WHERE ROOM_ID = :id',
                ['status' => $this->term($open ? 'room_closed' : 'room_open'), 'id' => $id]);
        } else {
            $row = $this->lockBed($id);
            if ($this->db->one('SELECT ADMIT_ID FROM ADMISSIONS WHERE BED_ID = :id AND DISCHARGE_DT IS NULL FETCH FIRST 1 ROW ONLY', ['id' => $id])) {
                throw new InputError('재원 환자가 있는 병상은 운영 상태를 변경할 수 없습니다.');
            }
            $open = $this->bedOperational($row['STATUS']);
            $this->db->execute('UPDATE BEDS SET STATUS = :status WHERE BED_ID = :id',
                ['status' => $this->term($open ? 'bed_closed' : 'bed_open'), 'id' => $id]);
        }
        return ['master', ['section' => 'wards'], '운영 상태를 변경했습니다.'];
    }
}
