-- 01_schema.sql로 만든 시연용 스키마에서 선택 실행. 모두 가상 데이터.
SET DEFINE OFF
WHENEVER SQLERROR EXIT SQL.SQLCODE ROLLBACK
ALTER SESSION SET TIME_ZONE = 'Asia/Seoul';

INSERT INTO departments (dept_id, dept_name, location) VALUES ('DEMO-D1', '내과', '2층');
INSERT INTO departments (dept_id, dept_name, location) VALUES ('DEMO-D2', '정형외과', '3층');
INSERT INTO doctors (doctor_id, dept_id, doc_name, license_no) VALUES ('DEMO-DR1', 'DEMO-D1', '김가람', 'DEMO-LIC-001');
INSERT INTO doctors (doctor_id, dept_id, doc_name, license_no) VALUES ('DEMO-DR2', 'DEMO-D2', '이하늘', 'DEMO-LIC-002');
INSERT INTO patients (patient_id, patient_name, birth_date, phone, medical_history) VALUES ('DEMO-P1', '박시연', DATE '1998-05-06', '010-0000-0101', '수업용 가상 환자');
INSERT INTO patients (patient_id, patient_name, birth_date, phone, medical_history) VALUES ('DEMO-P2', '정다온', DATE '1995-03-12', '010-0000-0102', '수업용 가상 환자');
INSERT INTO test_items (test_code, test_name, base_price) VALUES ('DEMO-CBC', '혈액검사', 10000);
INSERT INTO test_items (test_code, test_name, base_price) VALUES ('DEMO-XR', '단순 엑스선', 18000);
INSERT INTO medicines (med_id, med_name, strength, dosage_form) VALUES ('DEMO-M1', '시연용 약품 A', '500 mg', '정제');
INSERT INTO medicines (med_id, med_name, strength, dosage_form) VALUES ('DEMO-M2', '시연용 약품 B', '10 mg', '캡슐');
INSERT INTO rooms (room_id, room_no, floor) VALUES ('DEMO-RM1', '301', 3);
INSERT INTO rooms (room_id, room_no, floor) VALUES ('DEMO-RM2', '302', 3);
INSERT INTO beds (bed_id, room_id, bed_no) VALUES ('DEMO-B1', 'DEMO-RM1', '1');
INSERT INTO beds (bed_id, room_id, bed_no) VALUES ('DEMO-B2', 'DEMO-RM1', '2');
INSERT INTO beds (bed_id, room_id, bed_no) VALUES ('DEMO-B3', 'DEMO-RM2', '1');

INSERT INTO appointments (reception_id, patient_id, doctor_id, recept_dt, appt_dt, status, appt_type)
VALUES ('DEMO-R1', 'DEMO-P1', 'DEMO-DR1', CURRENT_DATE, CURRENT_DATE, '대기중', '당일접수');
INSERT INTO appointments (reception_id, patient_id, doctor_id, appt_dt, status, appt_type)
VALUES ('DEMO-R2', 'DEMO-P2', 'DEMO-DR2', CURRENT_DATE + 1, '예약완료', '일반진료');

COMMIT;
