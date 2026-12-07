# 병원 데이터 ID 규칙

2026-12-07: 웹에서 생성하던 접두사 + 난수 ID를 공유 더미 데이터의 규칙에 맞췄습니다. ID는 생성 일시나 정렬 순서를 뜻하지 않습니다.

| 업무 | 규칙 | 예시 |
| --- | --- | --- |
| 환자 | T4S26-P + 최소 4자리 일련번호 | T4S26-P0501 |
| 진료과 | T4S26-D + 최소 2자리 일련번호 | T4S26-D17 |
| 의사 | T4S26-DR + 최소 3자리 일련번호 | T4S26-DR053 |
| 예약·접수 | T4S26-R + 최소 4자리 일련번호 | T4S26-R0421 |
| 진료기록 | T4S26-C + 최소 4자리 일련번호 | T4S26-C0351 |
| 검사기록 | T4D26-T- + 진료기록의 C번호 | T4D26-T-C0351 |
| 처방 | T4D26-RX- + 진료기록의 C번호 | T4D26-RX-C0351 |
| 입원 | T4D26-A- + 진료기록의 C번호 | T4D26-A-C0351 |
| 수납 | T4D26-P- + 접수의 R번호 | T4D26-P-R0421 |
| 병실 | T4D26-R + 최소 3자리 일련번호 | T4D26-R712 |
| 병상 | 병실 ID + 정규화한 병상번호 | T4D26-R712-01 |
| 약품 | 기존 업무 코드는 보존, 신규 자동 ID는 MD 일련번호 | T4D26-APAP, T4D26-MD0001 |
| 검사항목 | 입력한 영문 업무 코드에 T4D26- 접두사 | T4D26-CBC |

같은 진료의 반복 검사나 여러 약품 처방은 최초 ID 다음에 `-02`, `-03`을 붙입니다. 진료기록 번호와 접수 번호는 독립적으로 발급되므로 두 번호가 같아야 하는 것은 아닙니다. T4S26/T4D26은 기존 데이터의 프로젝트 네임스페이스이며 매년 자동으로 바뀌지 않습니다.

## 발급과 동시성

`HospitalIdentifiers`가 전체 규칙을 정의하고 `Oracle::insert()`가 이 규칙을 사용합니다. `HOSP_ID_COUNTERS`는 업무 테이블 13개와 별개인 내부 발급 상태 테이블입니다. 시리즈별 행을 `SELECT FOR UPDATE`로 잠근 뒤 현재 저장된 최대 번호와 기존 발급 번호 중 큰 값의 다음 번호를 사용합니다. 최초 시리즈 생성 경쟁은 PK 충돌을 처리한 뒤 같은 행을 잠가 해결합니다. 최종 병원 테이블의 PK도 중복을 거부합니다. 카운터 변경은 해당 업무의 트랜잭션에 포함됩니다.

코드를 배포하기 전에 `sql/04_id_counters.sql` 또는 아래 `setup`을 한 번 실행해야 합니다. 준비되지 않은 DB에서 난수로 되돌아가는 동작은 없습니다. 기존 identity/숫자 PK 스키마는 이 문자열 ID 정책의 대상이 아닙니다.

## 기존 난수 ID 변환

학교 계정의 현재 테이블에서 실행하는 CLI입니다. 설정 파일 내용이나 비밀번호를 출력하지 않습니다.

```sh
export HOSPITAL_CONFIG="$HOME/hospital-php/hospital.local.php"
php bin/normalize_ids.php setup
php bin/normalize_ids.php audit
php bin/normalize_ids.php preview
php bin/normalize_ids.php verify
# 실제 적용: 변경 내용을 검토하고 점검 시간을 확보한 뒤 실행
php bin/normalize_ids.php apply
```

`audit`는 형식별 현황, `preview`는 이전 ID와 새 ID의 변환표를 출력합니다. `verify`는 전체 변환과 전후 행 비교·FK 검사를 실제 실행한 뒤 모든 변경을 롤백합니다. `apply`만 검증 후 커밋합니다. setup의 보조 테이블 생성은 Oracle DDL이므로 데이터 변환 트랜잭션과 별도입니다.

변환 대상은 현재 확인한 환자·접수·진료기록·입원·수납의 비표준 ID입니다. 다른 테이블의 비표준 ID, 예상하지 않은 FK 또는 활성 트리거가 있으면 적용 전에 중단합니다. 13개 테이블을 NOWAIT 배타 잠금으로 확보한 뒤 작업하고 FK·UNIQUE를 비활성화하지 않습니다. 진료기록의 UNIQUE 접수 FK를 유지하기 위한 임시 접수는 같은 트랜잭션 안에서 생성하고 정리합니다. 기존 데이터 전체를 ID 변환의 역매핑으로 대조하여, PK/FK 이외 값이나 건수가 바뀌면 롤백합니다.

적용 직전의 전체 행과 변환표는 웹 루트 밖 `/var/tmp/hospital-id-backups-<설정 경로 해시>/`에 저장합니다. 디렉터리 권한은 0700, 파일 권한은 0600입니다. 학교 계정의 HOME이 웹 루트 아래이므로 HOME에 데이터 백업을 만들지 않습니다. 백업은 Git이나 공개 웹에 올리지 않습니다.

웹 코드를 전환하고 ID를 변경하는 동안에는 새 쓰기를 잠시 중단하고 기존 폼을 새로고침해야 합니다. 이전 난수 ID가 들어 있는 북마크·폼 URL은 다시 열어야 합니다.

## 학교 서버 수동 배포

학교의 기존 `~/hospital-php`는 Git 저장소가 아니므로 새 임시 체크아웃을 사용합니다. 아래 두 경로 중 배포 의도에 맞는 명령을 선택합니다. 비밀번호나 기존 설정 파일을 복사하지 않습니다.

```sh
ID_UPDATE=$(mktemp -d /var/tmp/hospital-id-update.XXXXXX)
git clone --branch main --depth 1 https://github.com/vanishsomeday/hospitaldbsystem.git "$ID_UPDATE"
# 변환 시험과 롤백 검증만 수행
bash "$ID_UPDATE/bin/deploy_ids.sh" "$HOME/hospital-php" preview
# 검토 후 실제 웹 코드 교체 및 기존 ID 변환
bash "$ID_UPDATE/bin/deploy_ids.sh" "$HOME/hospital-php" apply
```

`apply`는 짧게 점검 화면을 표시하고 Oracle.php와 HospitalIdentifiers.php만 배포합니다. 기존 UI 파일과 hospital.local.php는 교체하지 않습니다. 데이터 변환이 실패하면 전체 DML과 새 코드 교체를 되돌리고 점검 화면을 해제합니다. 성공하면 행 수와 전체 데이터 보존·FK 검사를 마친 뒤 커밋하고 점검 화면을 해제합니다. 전체 데이터 백업과 이전 코드 백업 경로를 출력합니다.

## 검증

```sh
php tests/identifiers.php
php tests/regression.php
php tests/duplicates.php
php tests/chart_conflict.php
php tests/pagination.php
# 선택적 실제 Oracle 삽입 시험: 모든 테스트 행·카운터는 롤백
HOSPITAL_CONFIG=/path/to/hospital.local.php php tests/oracle_identifiers.php
```

ID 정책 검사 23개와 기존 SQLite 업무 검사 71개를 분리합니다. 기존 SQLite 테스트의 Oracle 대역은 실제 OCI8 카운터 잠금을 검증하지 않습니다. 실제 Oracle의 `verify` 시험과 두 독립 세션의 카운터 대기를 확인했습니다. 두 세션 시험은 모두 롤백하므로 첫 세션 롤백 후 그 번호를 두 번째 세션에서 재사용할 수 있습니다. 선택적 `oracle_identifiers.php`는 13개 테이블의 실제 INSERT 경로를 확인하는 추가 시험이며 이번 수정 작업에서는 실행하지 않았습니다.
