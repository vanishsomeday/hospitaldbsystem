# 병원 관리 시스템

PHP와 Oracle을 이용한 병원 관리 웹 프로그램입니다.
환자 관리, 예약·접수, 진료, 검사·처방, 입원·퇴원, 수납 기능을 제공합니다.

## 발표 종료 및 최종본 (2026-12-09)

발표를 마친 수업 프로젝트의 최종 웹 소스입니다. 원격 main의 최신 스키마·ID 정책과 로컬 배포본의 환자 이동·모바일 화면 수정을 통합했습니다. ID 발급용 보조 테이블 준비와 기존 데이터 변환 절차는 [ID 정책](docs/id-policy.md)을 확인하세요. GitHub 반영과 학교 서버 배포는 별개이며, 이번 정리에서는 학교 서버나 Oracle 데이터를 변경하지 않았습니다.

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

## 학교 DB 적용 및 병상 상태 확인

기존 팀 DB에 처방 중복 방지 제약을 적용하려면 프로젝트 루트에서 팀 계정으로 새 SQL*Plus 세션을 열고 `@sql/03_unique_prescription.sql`을 실행하세요. 같은 진료와 약품 조합이 여러 건이면 스크립트가 해당 조합을 표시하고 종료합니다. 팀에서 처방 원본을 확인해 중복을 정리한 후 다시 실행하세요. 신규 설치용 `sql/01_schema.sql`에는 같은 제약이 포함되어 있습니다.

병상 상태를 확인하려면 웹 앱의 `hospital.local.php`에 설정한 Oracle 계정으로 접속해 `@sql/inspect_bed_status.sql`을 실행하세요. 이 스크립트는 조회만 수행합니다.

- 앱에서 병상을 등록하거나 재개하면 `운영`, 중지하면 `운영중지`를 저장합니다. 팀 DB에서 확인한 기존 병상 220개는 모두 `운영`이므로 이 변경은 앱 배포만으로 적용됩니다. 팀 서버의 `hospital.local.php`에서 `terms.bed_open`, `terms.bed_closed`를 별도로 지정했다면 각각 `운영`, `운영중지`로 맞추세요.
- `BEDS.STATUS`별 전체 병상 수와 재원 중인 병상 수를 확인합니다. 한글이 깨져 보이면 `STATUS_CODE`에서 `\C6B4\C601`(운영), `\C6B4\C601\C911\C9C0`(운영중지)로 구분할 수 있습니다. 재원 여부는 같은 병상에 퇴원일이 비어 있는 입원 기록이 있는지로 판단합니다.
- `BEDS.STATUS`의 기본값과 체크 제약의 허용 값을 확인합니다. `ENABLED`는 새 입력에 제약을 적용한다는 뜻이고, `VALIDATED`는 기존 행까지 검증했다는 뜻입니다. 병실과 병상의 상태는 각각 확인하세요.
- 구버전 `sql/01_schema.sql`로 설치해 체크 제약이 `사용가능`, `사용중지`만 허용하는 DB는 해당 서버의 `hospital.local.php`에서 `terms` 배열에 `'bed_open' => '사용가능', 'bed_closed' => '사용중지'`를 지정하세요. `sync_legacy_bed_status`를 사용하는 서버는 입원 시 기록하는 `terms.bed_occupied` 값(기본 `사용중`)도 제약이 허용하는지 확인하세요.

## 수정 및 회귀 검증

- 환자 정보 수정 화면의 삭제 확인란을 선택하면 환자를 삭제할 수 있습니다. 예약·접수 이력은 취소 건을 포함해 보존하며, 이력이 있는 환자는 삭제를 거부합니다. 삭제·예약 등록은 환자 행을 잠그고 외래키 제약도 유지합니다.
- 수납 대기는 진료완료·퇴원수납대기 중 아직 청구하지 않았거나 환자 부담금 잔액이 있는 건만 조회합니다. 기존 완납 데이터의 접수 상태를 임의로 변경하지 않습니다.
- 병상을 배정할 때는 병상의 운영 상태, 병실의 운영 상태, 퇴원 전인 입원 기록이 있는지를 함께 확인합니다.

PHP 8.1 이상과 PDO SQLite로 운영 DB 없이 회귀 검증합니다.

```sh
php tests/regression.php
php tests/duplicates.php
php tests/chart_conflict.php
php tests/pagination.php
php tests/identifiers.php
php tests/patient_navigation.php
find app public tests -name '*.php' -exec php -l {} \;
```

SQLite 검증은 업무 분기와 조회 SQL의 결과를 확인합니다. OCI8 바인딩, Oracle 행 잠금·동시성·CHECK 제약은 검증하지 않습니다. 서버 반영 후 지정된 가상 환자로 등록 → 조회 → 수정 → 재조회 → 삭제 → 재조회, 기존 병상의 배정 가능 상태, 완납 건의 대기 제외를 확인하세요. GitHub main 반영과 학교 서버 배포는 별개입니다.
