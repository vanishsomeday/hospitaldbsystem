-- Oracle 19c + SQL*Plus. 새 스키마에만 실행.
SET DEFINE OFF
SET SERVEROUTPUT ON
WHENEVER SQLERROR EXIT SQL.SQLCODE ROLLBACK

DECLARE
    existing_tables PLS_INTEGER;
BEGIN
    SELECT COUNT(*) INTO existing_tables FROM user_tables
    WHERE table_name IN ('PATIENTS','DEPARTMENTS','DOCTORS','APPOINTMENTS','MEDICAL_RECORDS',
        'TEST_ITEMS','TEST_RECORDS','MEDICINES','PRESCRIPTIONS','ROOMS','BEDS','ADMISSIONS','PAYMENTS');
    IF existing_tables > 0 THEN
        RAISE_APPLICATION_ERROR(-20040, 'Hospital tables already exist. Use 00_inspect.sql.');
    END IF;
END;
/

CREATE TABLE patients (
    patient_id      VARCHAR2(20 CHAR) CONSTRAINT pk_hosp_patients PRIMARY KEY,
    patient_name    VARCHAR2(100 CHAR) NOT NULL,
    birth_date      DATE NOT NULL,
    phone           VARCHAR2(30 CHAR) NOT NULL,
    medical_history VARCHAR2(1000 CHAR)
);

CREATE TABLE departments (
    dept_id   VARCHAR2(20 CHAR) CONSTRAINT pk_hosp_departments PRIMARY KEY,
    dept_name VARCHAR2(100 CHAR) NOT NULL,
    location  VARCHAR2(100 CHAR) NOT NULL
);

CREATE TABLE doctors (
    doctor_id  VARCHAR2(20 CHAR) CONSTRAINT pk_hosp_doctors PRIMARY KEY,
    dept_id    VARCHAR2(20 CHAR) NOT NULL REFERENCES departments (dept_id),
    doc_name   VARCHAR2(100 CHAR) NOT NULL,
    license_no VARCHAR2(50 CHAR) NOT NULL CONSTRAINT uq_hosp_license UNIQUE
);

CREATE TABLE appointments (
    reception_id VARCHAR2(20 CHAR) CONSTRAINT pk_hosp_appointments PRIMARY KEY,
    patient_id   VARCHAR2(20 CHAR) NOT NULL REFERENCES patients (patient_id),
    doctor_id    VARCHAR2(20 CHAR) NOT NULL REFERENCES doctors (doctor_id),
    recept_dt    DATE,
    appt_dt      DATE NOT NULL,
    status       VARCHAR2(20 CHAR) NOT NULL,
    appt_type    VARCHAR2(20 CHAR) NOT NULL,
    CONSTRAINT ck_hosp_appt_status CHECK (status IN (
        '예약완료','대기중','진료중','검사대기','검사완료','진료완료',
        '입원대기','입원중','퇴원수납대기','수납완료','예약취소')),
    CONSTRAINT ck_hosp_appt_type CHECK (appt_type IN ('일반진료','당일접수'))
);

CREATE TABLE medical_records (
    record_id    VARCHAR2(20 CHAR) CONSTRAINT pk_hosp_medical_records PRIMARY KEY,
    reception_id VARCHAR2(20 CHAR) NOT NULL REFERENCES appointments (reception_id),
    treatment_dt DATE NOT NULL,
    symptom      VARCHAR2(1000 CHAR),
    diagnosis    VARCHAR2(1000 CHAR),
    CONSTRAINT uq_hosp_record_visit UNIQUE (reception_id)
);

CREATE TABLE test_items (
    test_code  VARCHAR2(30 CHAR) CONSTRAINT pk_hosp_test_items PRIMARY KEY,
    test_name  VARCHAR2(100 CHAR) NOT NULL,
    base_price NUMBER(12,2) NOT NULL CHECK (base_price >= 0)
);

CREATE TABLE test_records (
    test_id    VARCHAR2(20 CHAR) CONSTRAINT pk_hosp_test_records PRIMARY KEY,
    record_id  VARCHAR2(20 CHAR) NOT NULL REFERENCES medical_records (record_id),
    test_code  VARCHAR2(30 CHAR) NOT NULL REFERENCES test_items (test_code),
    rsv_dt     DATE NOT NULL,
    exec_dt    DATE,
    status     VARCHAR2(20 CHAR) NOT NULL,
    result_val VARCHAR2(1000 CHAR),
    CONSTRAINT ck_hosp_test_status CHECK (status IN ('검사대기','검사완료','검사취소')),
    CONSTRAINT ck_hosp_test_result CHECK (status <> '검사완료' OR (exec_dt IS NOT NULL AND result_val IS NOT NULL))
);

CREATE TABLE medicines (
    med_id      VARCHAR2(20 CHAR) CONSTRAINT pk_hosp_medicines PRIMARY KEY,
    med_name    VARCHAR2(100 CHAR) NOT NULL,
    strength    VARCHAR2(60 CHAR) NOT NULL,
    dosage_form VARCHAR2(60 CHAR) NOT NULL
);

CREATE TABLE prescriptions (
    pres_id     VARCHAR2(20 CHAR) CONSTRAINT pk_hosp_prescriptions PRIMARY KEY,
    record_id   VARCHAR2(20 CHAR) NOT NULL REFERENCES medical_records (record_id),
    med_id      VARCHAR2(20 CHAR) NOT NULL REFERENCES medicines (med_id),
    dose_amount NUMBER(9,3) NOT NULL CHECK (dose_amount > 0),
    daily_count NUMBER NOT NULL CHECK (daily_count BETWEEN 1 AND 999 AND daily_count = TRUNC(daily_count)),
    total_days  NUMBER NOT NULL CHECK (total_days BETWEEN 1 AND 99999 AND total_days = TRUNC(total_days)),
    CONSTRAINT uq_hosp_rx_record_med UNIQUE (record_id, med_id)
);

CREATE TABLE rooms (
    room_id VARCHAR2(20 CHAR) CONSTRAINT pk_hosp_rooms PRIMARY KEY,
    room_no VARCHAR2(20 CHAR) NOT NULL CONSTRAINT uq_hosp_room_number UNIQUE,
    floor   NUMBER(2) NOT NULL,
    status  VARCHAR2(20 CHAR) DEFAULT '운영' NOT NULL CHECK (status IN ('운영','운영중지'))
);

CREATE TABLE beds (
    bed_id  VARCHAR2(20 CHAR) CONSTRAINT pk_hosp_beds PRIMARY KEY,
    room_id VARCHAR2(20 CHAR) NOT NULL REFERENCES rooms (room_id),
    bed_no  VARCHAR2(20 CHAR) NOT NULL,
    status  VARCHAR2(20 CHAR) DEFAULT '사용가능' NOT NULL CHECK (status IN ('사용가능','사용중지')),
    CONSTRAINT uq_hosp_room_bed UNIQUE (room_id, bed_no)
);

CREATE TABLE admissions (
    admit_id     VARCHAR2(20 CHAR) CONSTRAINT pk_hosp_admissions PRIMARY KEY,
    record_id    VARCHAR2(20 CHAR) NOT NULL REFERENCES medical_records (record_id),
    bed_id       VARCHAR2(20 CHAR) NOT NULL REFERENCES beds (bed_id),
    admit_dt     DATE NOT NULL,
    discharge_dt DATE,
    reason       VARCHAR2(1000 CHAR) NOT NULL,
    CONSTRAINT uq_hosp_admission_record UNIQUE (record_id),
    CONSTRAINT ck_hosp_stay_dates CHECK (discharge_dt IS NULL OR discharge_dt >= admit_dt)
);

CREATE TABLE payments (
    pay_id       VARCHAR2(20 CHAR) CONSTRAINT pk_hosp_payments PRIMARY KEY,
    reception_id VARCHAR2(20 CHAR) NOT NULL REFERENCES appointments (reception_id),
    total_amt    NUMBER(12,2) NOT NULL,
    patient_amt  NUMBER(12,2) NOT NULL,
    paid_amt     NUMBER(12,2) DEFAULT 0 NOT NULL,
    status       VARCHAR2(20 CHAR) NOT NULL,
    pay_method   VARCHAR2(20 CHAR) CHECK (pay_method IN ('신용카드','현금','계좌이체')),
    pay_dt       DATE,
    CONSTRAINT uq_hosp_payment_visit UNIQUE (reception_id),
    CONSTRAINT ck_hosp_payment_amounts CHECK (paid_amt >= 0 AND paid_amt <= patient_amt AND patient_amt <= total_amt),
    CONSTRAINT ck_hosp_payment_status CHECK (
        (status = '미수납' AND paid_amt = 0 AND patient_amt > 0)
        OR (status = '부분수납' AND paid_amt > 0 AND paid_amt < patient_amt)
        OR (status = '결제완료' AND paid_amt = patient_amt)),
    CONSTRAINT ck_hosp_payment_method CHECK (paid_amt = 0 OR (pay_method IS NOT NULL AND pay_dt IS NOT NULL))
);

CREATE INDEX ix_hosp_doctor_dept ON doctors (dept_id);
CREATE INDEX ix_hosp_appt_doctor_dt ON appointments (doctor_id, appt_dt);
CREATE INDEX ix_hosp_appt_patient ON appointments (patient_id);
CREATE INDEX ix_hosp_tests_record ON test_records (record_id);
CREATE INDEX ix_hosp_tests_code ON test_records (test_code);
CREATE INDEX ix_hosp_rx_med ON prescriptions (med_id);
CREATE INDEX ix_hosp_stay_bed ON admissions (bed_id, admit_dt, discharge_dt);

CREATE UNIQUE INDEX uq_hosp_open_stay_bed ON admissions (
    CASE WHEN discharge_dt IS NULL THEN bed_id END
);

-- 같은 병상에서 [입원, 퇴원) 기간이 겹치면 차단.
-- 복합 트리거는 문장 실행 뒤 ADMISSIONS를 조회해 mutating table 오류를 피한다.
CREATE OR REPLACE TRIGGER trg_hosp_bed_overlap
FOR INSERT OR UPDATE OF bed_id, admit_dt, discharge_dt ON admissions
COMPOUND TRIGGER
    changed_beds SYS.ODCIVARCHAR2LIST := SYS.ODCIVARCHAR2LIST();

    AFTER EACH ROW IS
    BEGIN
        changed_beds.EXTEND;
        changed_beds(changed_beds.COUNT) := :NEW.bed_id;
    END AFTER EACH ROW;

    AFTER STATEMENT IS
        locked_bed beds.bed_id%TYPE;
        overlap_count PLS_INTEGER;
    BEGIN
        FOR target IN (SELECT DISTINCT COLUMN_VALUE AS bed_id FROM TABLE(changed_beds) ORDER BY bed_id) LOOP
            SELECT bed_id INTO locked_bed FROM beds WHERE bed_id = target.bed_id FOR UPDATE;
            SELECT COUNT(*) INTO overlap_count
            FROM admissions a JOIN admissions b ON a.bed_id = b.bed_id AND a.admit_id < b.admit_id
            WHERE a.bed_id = locked_bed
              AND (a.discharge_dt IS NULL OR a.admit_dt < a.discharge_dt)
              AND (b.discharge_dt IS NULL OR b.admit_dt < b.discharge_dt)
              AND (b.discharge_dt IS NULL OR a.admit_dt < b.discharge_dt)
              AND (a.discharge_dt IS NULL OR b.admit_dt < a.discharge_dt);
            IF overlap_count > 0 THEN
                RAISE_APPLICATION_ERROR(-20041, 'Overlapping admissions for the same bed.');
            END IF;
        END LOOP;
    END AFTER STATEMENT;
END trg_hosp_bed_overlap;
/

DECLARE
    invalid_objects PLS_INTEGER;
BEGIN
    SELECT COUNT(*) INTO invalid_objects FROM user_objects
    WHERE object_name = 'TRG_HOSP_BED_OVERLAP' AND object_type = 'TRIGGER' AND status <> 'VALID';
    IF invalid_objects > 0 THEN
        RAISE_APPLICATION_ERROR(-20042, 'Trigger compilation failed. Query USER_ERRORS.');
    END IF;
END;
/

PROMPT Hospital schema created.
