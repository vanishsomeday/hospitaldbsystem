-- One-time infrastructure only. Run before the updated PHP allocator.
-- No hospital rows or constraints are changed by this setup.
WHENEVER SQLERROR EXIT SQL.SQLCODE ROLLBACK
DECLARE
    found PLS_INTEGER;
BEGIN
    SELECT COUNT(*) INTO found FROM user_tables WHERE table_name='HOSP_ID_COUNTERS';
    IF found=0 THEN
        EXECUTE IMMEDIATE 'CREATE TABLE HOSP_ID_COUNTERS (
            SERIES_KEY VARCHAR2(100 CHAR) PRIMARY KEY,
            LAST_VALUE NUMBER(15,0) DEFAULT 0 NOT NULL CHECK (LAST_VALUE >= 0))';
    END IF;
END;
/
PROMPT ID counter infrastructure is ready.
