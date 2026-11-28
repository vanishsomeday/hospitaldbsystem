-- 학교 Oracle 계정에서 실행하는 읽기 전용 진단. 환자·진료 데이터는 조회하지 않는다.
SET PAGESIZE 200
SET LINESIZE 180
COLUMN table_name FORMAT A24
COLUMN column_name FORMAT A24
COLUMN data_type FORMAT A16
COLUMN constraint_name FORMAT A30
COLUMN search_condition_vc FORMAT A84
COLUMN constraint_columns FORMAT A32

SELECT USER AS schema_name FROM dual;

SELECT table_name, column_id, column_name, data_type, char_length, nullable, identity_column
FROM user_tab_columns
WHERE table_name IN ('PATIENTS','DEPARTMENTS','DOCTORS','APPOINTMENTS','MEDICAL_RECORDS',
    'TEST_ITEMS','TEST_RECORDS','MEDICINES','PRESCRIPTIONS','ROOMS','BEDS','ADMISSIONS','PAYMENTS')
ORDER BY table_name, column_id;

SELECT c.table_name, c.constraint_name, c.constraint_type, c.status,
       LISTAGG(cc.column_name, ', ') WITHIN GROUP (ORDER BY cc.position) AS constraint_columns
FROM user_constraints c
JOIN user_cons_columns cc ON cc.constraint_name = c.constraint_name AND cc.table_name = c.table_name
WHERE c.table_name IN ('APPOINTMENTS','DOCTORS','MEDICAL_RECORDS','ADMISSIONS','PAYMENTS','ROOMS','BEDS','PRESCRIPTIONS')
  AND c.constraint_type IN ('P','R','U')
GROUP BY c.table_name, c.constraint_name, c.constraint_type, c.status
ORDER BY c.table_name, c.constraint_type, c.constraint_name;

SELECT table_name, constraint_name, search_condition_vc
FROM user_constraints
WHERE constraint_type = 'C'
  AND table_name IN ('PATIENTS','APPOINTMENTS','TEST_RECORDS','ROOMS','BEDS','ADMISSIONS','PAYMENTS','PRESCRIPTIONS')
ORDER BY table_name, constraint_name;
