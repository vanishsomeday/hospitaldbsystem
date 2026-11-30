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
## 수정 및 회귀 검증

- 환자 정보 수정 화면의 삭제 확인란을 선택하면 환자를 삭제할 수 있습니다. 예약·접수 이력은 취소 건을 포함해 보존하며, 이력이 있는 환자는 삭제를 거부합니다. 삭제·예약 등록은 환자 행을 잠그고 외래키 제약도 유지합니다.
- 수납 대기는 진료완료·퇴원수납대기 중 아직 청구하지 않았거나 환자 부담금 잔액이 있는 건만 조회합니다. 기존 완납 데이터의 접수 상태를 임의로 변경하지 않습니다.
- 병상은 설정된 `terms.bed_open` 또는 기존 값 `운영`을 가용 운영 상태로 인식합니다. 실제 재원 여부와 병실 운영 여부도 함께 검사합니다. 기존 `운영/운영중지` 데이터의 운영 변경은 같은 값 체계를 유지합니다. 그 외 상태값은 실제 Oracle CHECK 제약에 맞춰 `terms`로 지정하세요. 알 수 없는 값과 NULL은 배정하지 않습니다.

PHP 8.1 이상과 PDO SQLite로 운영 DB 없이 회귀 검증합니다.

```sh
php tests/regression.php
find app public tests -name '*.php' -exec php -l {} \;
```

SQLite 검증은 업무 분기와 조회 SQL의 결과를 확인합니다. OCI8 바인딩, Oracle 행 잠금·동시성·CHECK 제약은 검증하지 않습니다. 서버 반영 후 지정된 가상 환자로 등록 → 조회 → 수정 → 재조회 → 삭제 → 재조회, 기존 병상의 배정 가능 상태, 완납 건의 대기 제외를 확인하세요. GitHub main 반영과 학교 서버 배포는 별개입니다.
