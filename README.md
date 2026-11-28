# 병원 관리 시스템

PHP와 Oracle을 이용한 병원 관리 웹 프로그램입니다.
환자 관리, 예약·접수, 진료, 검사·처방, 입원·퇴원, 수납 기능을 제공합니다.

## 실행 환경

- Apache + PHP 8.1 이상
- PHP OCI8 확장
- Oracle DB 및 병원 테이블 13개

## 설정 방법

프로젝트 폴더에서 예시 설정 파일을 복사합니다.

cp hospital.local.example.php hospital.local.php

hospital.local.php에 다음 값을 입력합니다.

- dsn: Oracle 서버 주소
  //203.249.87.57:1521/orcl
- user: 팀 Oracle 계정
  db2026_501_4
- password: 팀 Oracle 비밀번호
- app_user: 웹 로그인 아이디
- app_password: 웹 로그인 비밀번호
- visit_fee: 기본 진찰료
- columns: 기존 DB의 컬럼명이 다를 때 이름 지정
- terms: 기존 DB의 상태값에 맞춰 값 지정

Ubuntu SSH 비밀번호와 Oracle 비밀번호는 각각 구분해서 사용합니다.

실제 계정 정보가 들어 있는 hospital.local.php는 .gitignore로 관리하여 Git 업로드에서 제외합니다.
hospital.local.example.php는 설정 양식으로 함께 제공합니다.

## 학교 서버 배포

프로젝트 폴더를 팀 Ubuntu 계정의 홈 폴더 아래에 배치합니다.

~/hospital-php/

Apache가 public/index.php를 실행합니다.
PHP와 assets 파일의 읽기 권한은 644로 설정합니다.

## 접속 주소

http://203.249.87.58/db2026_501/db2026_501_4/hospital-php/public/index.php

hospital.local.php에 설정한 app_user와 app_password로 로그인합니다.

## 주요 파일

- public/index.php: 프로그램 진입점과 로그인 처리
- public/assets/: CSS와 JavaScript
- app/Oracle.php: Oracle 연결 및 SQL 실행
- app/Hospital.php: 병원 업무 처리
- app/views.php: 웹 화면
- app/http.php: 입력 검증 및 공통 함수
- hospital.local.php: 실제 실행 설정
- sql/00_inspect.sql: 기존 DB 구조와 제약조건 확인