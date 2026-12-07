#!/usr/bin/env bash
# Run manually on the school server from a fresh checkout of this change.
set -euo pipefail
source_dir=$(cd "$(dirname "$0")/.." && pwd -P)
target_dir=${1:-"$HOME/hospital-php"}
mode=${2:-preview}
if [[ "$mode" != preview && "$mode" != apply ]]; then
  printf 'Usage: bash bin/deploy_ids.sh TARGET_DIR [preview|apply]\n' >&2
  exit 2
fi
target_dir=$(cd "$target_dir" && pwd -P)
test -f "$target_dir/hospital.local.php"
test -f "$target_dir/app/Oracle.php"
test -f "$target_dir/public/index.php"
test ! -f "$target_dir/id-maintenance.lock"
export HOSPITAL_CONFIG="$target_dir/hospital.local.php"
php -l "$source_dir/app/Oracle.php"
php -l "$source_dir/app/HospitalIdentifiers.php"
php -l "$source_dir/bin/normalize_ids.php"
php "$source_dir/tests/identifiers.php"
# This one-time internal table is DDL; it is separate from the rolled-back preview.
php "$source_dir/bin/normalize_ids.php" setup
php "$source_dir/bin/normalize_ids.php" preview
php "$source_dir/bin/normalize_ids.php" verify
if [[ "$mode" == preview ]]; then
  printf 'Preview verified. No hospital data or deployed PHP files were changed.\n'
  exit
fi

umask 077
backup_dir=$(mktemp -d /var/tmp/hospital-id-code-backup.XXXXXX)
cp "$target_dir/app/Oracle.php" "$backup_dir/Oracle.php"
cp "$target_dir/public/index.php" "$backup_dir/index.php"
committed=0
cleanup() {
  local status=$?
  trap - EXIT
  cp "$backup_dir/index.php" "$target_dir/public/index.php"
  chmod 644 "$target_dir/public/index.php"
  if [[ "$committed" == 0 ]]; then
    cp "$backup_dir/Oracle.php" "$target_dir/app/Oracle.php"
    chmod 644 "$target_dir/app/Oracle.php"
  fi
  rm -f "$target_dir/id-maintenance.lock"
  exit "$status"
}
trap cleanup EXIT
printf 'ID maintenance\n' > "$target_dir/id-maintenance.lock"
python3 - "$target_dir/public/index.php" <<'PY'
from pathlib import Path
import sys
p=Path(sys.argv[1]);s=p.read_text();marker='declare(strict_types=1);'
if marker not in s:
    raise SystemExit('Review the current index.php before deploying.')
guard="\nif (is_file(dirname(__DIR__) . '/id-maintenance.lock')) { http_response_code(503); exit('ID maintenance. Please reload shortly.'); }"
p.write_text(s.replace(marker,marker+guard,1))
PY
sleep 2
install -m 644 "$source_dir/app/HospitalIdentifiers.php" "$target_dir/app/HospitalIdentifiers.php"
install -m 644 "$source_dir/app/Oracle.php" "$target_dir/app/Oracle.php.next"
mv "$target_dir/app/Oracle.php.next" "$target_dir/app/Oracle.php"
php "$source_dir/bin/normalize_ids.php" apply
committed=1
php "$source_dir/bin/normalize_ids.php" audit
printf 'Applied. Code backup: %s\nReload all previously open forms and bookmarks.\n' "$backup_dir"
