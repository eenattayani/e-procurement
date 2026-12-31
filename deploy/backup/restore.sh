#!/usr/bin/env bash
# Memulihkan satu cadangan ke database dan folder berkas.
#   restore.sh <folder cadangan>             tujuan harus kosong
#   restore.sh --replace <folder cadangan>   isi lama dicadangkan dulu, lalu diganti
set -Eeuo pipefail
SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
. "$SCRIPT_DIR/lib.sh"

MYSQL_BIN="${MYSQL_BIN:-}"
BACKUP_DIR="${BACKUP_DIR:-/backup}"
FAIL_MESSAGE=""
REPLACE=0
if [ "${1:-}" = "--replace" ]; then REPLACE=1; shift; fi
SOURCE="${1:-}"
WORK_DIR="$(mktemp -d)"
trap 'rm -rf "$WORK_DIR"' EXIT

[ -n "$SOURCE" ] && [ -f "$SOURCE/SHA256SUMS" ] || fail "Sebutkan folder cadangan yang berisi SHA256SUMS"
need DB_HOST DB_DATABASE DB_USERNAME DB_PASSWORD FILES_DIR BACKUP_PASSPHRASE
[[ "$DB_DATABASE" =~ ^[A-Za-z0-9_]+$ ]] || fail "Nama database tidak dikenali"
write_credentials
mysql_run() { "${MYSQL_BIN}mysql" --defaults-extra-file="$CREDENTIALS" "$@"; }

echo "Memeriksa keutuhan cadangan..."
(cd "$SOURCE" && sha256sum --quiet -c SHA256SUMS) || fail "Isi cadangan berubah atau rusak"
# Dibuka penuh sebelum menyentuh tujuan, sehingga kata sandi yang salah tidak merusak apa pun.
decrypt < "$SOURCE/database.sql.gz.enc" 2>/dev/null | gzip -dc 2>/dev/null | tail -n 1 | grep -q -- '-- Dump completed' || fail "Cadangan database tidak dapat dibuka. Periksa BACKUP_PASSPHRASE"
decrypt < "$SOURCE/files.tar.gz.enc" 2>/dev/null | tar -tzf - > /dev/null || fail "Cadangan berkas tidak dapat dibuka"

mysql_run -e "CREATE DATABASE IF NOT EXISTS \`$DB_DATABASE\`" || fail "Database tidak dapat dihubungi"
TABLES="$(mysql_run -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DB_DATABASE'" | tr -d '\r')"
mkdir -p "$FILES_DIR"
STAMP="$(date -u +%Y%m%d-%H%M%S)"
KEEP=".sebelum-restore-$STAMP"

if [ "$TABLES" != "0" ] || [ -n "$(find "$FILES_DIR" -mindepth 1 -maxdepth 1 ! -name backup -print -quit)" ]; then
    [ "$REPLACE" = "1" ] || fail "Database $DB_DATABASE atau folder berkas tidak kosong. Pakai --replace bila isinya memang akan diganti"
    echo "Menyimpan isi lama..."
    (umask 077; mkdir -p "$BACKUP_DIR"; dump_database "$DB_DATABASE" | gzip | encrypt > "$BACKUP_DIR/sebelum-restore-$STAMP.sql.gz.enc") || fail "Isi lama gagal disimpan, pemulihan dibatalkan"
    mkdir "$FILES_DIR/$KEEP"
    find "$FILES_DIR" -mindepth 1 -maxdepth 1 ! -name '.sebelum-restore-*' ! -name backup -exec mv {} "$FILES_DIR/$KEEP/" \;
    mysql_run -e "DROP DATABASE \`$DB_DATABASE\`; CREATE DATABASE \`$DB_DATABASE\`"
fi

echo "Memulihkan database..."
# Trigger dibuat atas nama pengguna yang memulihkan, karena akun database di server baru dapat berbeda.
decrypt < "$SOURCE/database.sql.gz.enc" | gzip -dc | sed -E '/^\/\*!50003 CREATE\*\/ /s#/\*!50017 DEFINER=`[^`]*`@`[^`]*`\*/ ?##' | mysql_run "$DB_DATABASE" || fail "Database gagal dipulihkan"
echo "Memulihkan berkas..."
decrypt < "$SOURCE/files.tar.gz.enc" | tar -C "$FILES_DIR" -xzf - || fail "Berkas gagal dipulihkan"
echo "Selesai. Pastikan APP_KEY di .env sama dengan saat cadangan dibuat, lalu jalankan: php artisan backup:verify-restore"
