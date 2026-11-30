-- 웹 앱이 사용하는 팀 Oracle 계정에서 실행한다. 모든 조회는 읽기 전용이다.
SET PAGESIZE 100
SET LINESIZE 200
SET LONG 4000
SET NULL '(NULL)'
COLUMN data_default FORMAT A26
COLUMN search_condition_vc FORMAT A70 WORD_WRAPPED
COLUMN constraint_name FORMAT A30
COLUMN status FORMAT A18
COLUMN status_code FORMAT A34

PROMPT [1] Current account and hospital tables
SELECT USER AS schema_name FROM dual;
SELECT table_name FROM user_tables
WHERE table_name IN ('BEDS', 'ROOMS', 'ADMISSIONS')
ORDER BY table_name;

PROMPT [2] Stored bed statuses, including beds with an ongoing admission
WITH occupied AS (
    SELECT DISTINCT bed_id FROM admissions WHERE discharge_dt IS NULL
)
SELECT b.status, ASCIISTR(b.status) AS status_code,
       COUNT(*) AS total_beds, COUNT(o.bed_id) AS occupied_beds
FROM beds b LEFT JOIN occupied o ON o.bed_id = b.bed_id
GROUP BY b.status
ORDER BY b.status NULLS FIRST;

PROMPT [3] Column defaults and whether NULL is allowed
SELECT table_name, column_name, nullable, data_default
FROM user_tab_columns
WHERE (table_name = 'BEDS' AND column_name = 'STATUS')
   OR (table_name = 'ROOMS' AND column_name IN ('STATUS', 'OPERATING_STATUS', 'ROOM_STATUS', 'OP_STATUS'))
ORDER BY table_name, column_name;

PROMPT [4] Check constraints, enforcement and validation of existing data
SELECT c.table_name, c.constraint_name, c.status, c.validated, c.search_condition_vc
FROM user_constraints c
WHERE c.constraint_type = 'C'
  AND c.table_name IN ('BEDS', 'ROOMS')
ORDER BY c.table_name, c.constraint_name;
