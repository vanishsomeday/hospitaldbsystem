-- 기존 학교 스키마용. 중복이 있으면 아래 목록을 표시하고 데이터 변경 없이 중단한다.
WHENEVER SQLERROR EXIT SQL.SQLCODE ROLLBACK

SELECT record_id, med_id, COUNT(*) AS prescription_count
FROM prescriptions
GROUP BY record_id, med_id
HAVING COUNT(*) > 1
ORDER BY record_id, med_id;

DECLARE
    duplicate_groups PLS_INTEGER;
    existing_name user_constraints.constraint_name%TYPE;
    existing_status user_constraints.status%TYPE;
    existing_validation user_constraints.validated%TYPE;
BEGIN
    SELECT COUNT(*) INTO duplicate_groups
    FROM (SELECT 1 FROM prescriptions GROUP BY record_id, med_id HAVING COUNT(*) > 1);
    IF duplicate_groups > 0 THEN
        RAISE_APPLICATION_ERROR(-20043, 'Review the duplicate record/medicine pairs above before retrying.');
    END IF;

    -- 기존에 다른 이름이나 역순으로 만든 같은 제약조건도 재사용한다.
    BEGIN
        SELECT c.constraint_name, c.status, c.validated
        INTO existing_name, existing_status, existing_validation
        FROM user_constraints c JOIN user_cons_columns cc
          ON cc.table_name = c.table_name AND cc.constraint_name = c.constraint_name
        WHERE c.table_name = 'PRESCRIPTIONS' AND c.constraint_type IN ('U', 'P')
        GROUP BY c.constraint_name, c.status, c.validated
        HAVING COUNT(*) = 2 AND COUNT(CASE WHEN cc.column_name IN ('RECORD_ID', 'MED_ID') THEN 1 END) = 2
        FETCH FIRST 1 ROW ONLY;
        IF existing_status = 'DISABLED' OR existing_validation = 'NOT VALIDATED' THEN
            EXECUTE IMMEDIATE 'ALTER TABLE prescriptions ENABLE VALIDATE CONSTRAINT ' || DBMS_ASSERT.ENQUOTE_NAME(existing_name, FALSE);
        END IF;
    EXCEPTION
        WHEN NO_DATA_FOUND THEN
            EXECUTE IMMEDIATE 'ALTER TABLE prescriptions ADD CONSTRAINT uq_hosp_rx_record_med UNIQUE (record_id, med_id)';
    END;
END;
/
