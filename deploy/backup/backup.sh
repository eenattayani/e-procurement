#!/usr/bin/env bash
# Mencadangkan database dan berkas, mengenkripsinya, menyalinnya ke luar server, lalu menghapus cadangan lama.
# Petunjuk dan daftar variabelnya ada di docs/panduan/instalasi.md bagian Backup.
set -Eeuo pipefail
cd "$(dirname "$0")"
. ./lib.sh

BACKUP_DIR="${BACKUP_DIR:-/backup}"
BACKUP_KEEP_DAYS="${BACKUP_KEEP_DAYS:-30}"
BACKUP_REMOTE="${BACKUP_REMOTE:-}"
MYSQL_BIN="${MYSQL_BIN:-}"
STARTED="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
NAME="$(date -u +%Y%m%d-%H%M%S)"
FAIL_MESSAGE=""
STATUS="failed"
VALID=0
SIZE=0
WORK_DIR="$(mktemp -d)"

# Satu baris JSON per proses, dibaca layar Status backup. Isinya hanya teks dari skrip ini, tanpa rahasia.
write_status() {
    [ -n "${BACKUP_STATUS_DIR:-}" ] || return 0
    mkdir -p "$BACKUP_STATUS_DIR"
    local history="$BACKUP_STATUS_DIR/history.jsonl"
    touch "$history"
    { tail -n 89 "$history"; printf '{"name":"%s","status":"%s","started_at":"%s","finished_at":"%s","size":%s,"keep_days":%s,"message":"%s"}\n' \
        "$NAME" "$STATUS" "$STARTED" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$SIZE" "$BACKUP_KEEP_DAYS" "$FAIL_MESSAGE"; } > "$history.tmp"
    chmod 644 "$history.tmp"
    mv "$history.tmp" "$history"
}

finish() {
    local code=$?
    rm -rf "$WORK_DIR"
    if [ "$code" -ne 0 ]; then
        STATUS="failed"
        [ -n "$FAIL_MESSAGE" ] || FAIL_MESSAGE="Proses berhenti dengan kode $code. Periksa log backup"
        # Cadangan yang tidak utuh tidak boleh disangka sah. Yang utuh tetap disimpan walau gagal dikirim ke luar.
        [ "$VALID" = "1" ] || rm -rf "${BACKUP_DIR:?}/$NAME"
    fi
    write_status
    exit "$code"
}
trap finish EXIT

[[ "$BACKUP_KEEP_DAYS" =~ ^[1-9][0-9]*$ ]] || { BACKUP_KEEP_DAYS=30; fail "BACKUP_KEEP_DAYS harus bilangan bulat positif"; }
need DB_HOST DB_DATABASE DB_USERNAME DB_PASSWORD FILES_DIR BACKUP_PASSPHRASE
[ "${#BACKUP_PASSPHRASE}" -ge 20 ] || fail "BACKUP_PASSPHRASE minimal 20 karakter"
[ -d "$FILES_DIR" ] || fail "Folder berkas tidak ditemukan"
write_credentials

TARGET="$BACKUP_DIR/$NAME"
(umask 077; mkdir -p "$TARGET")

# Database lebih dulu. Berkas yang masuk sesudahnya paling jauh menjadi berkas lebih, bukan berkas hilang.
echo "Mencadangkan database..."
dump_database "$DB_DATABASE" | gzip | encrypt > "$TARGET/database.sql.gz.enc" || fail "Database gagal dicadangkan"
echo "Mencadangkan berkas..."
# Riwayat backup dan isi lama dari pemulihan sebelumnya tidak ikut, agar cadangan tidak membengkak.
tar -C "$FILES_DIR" --exclude=./backup --exclude='./.sebelum-restore-*' -czf - . | encrypt > "$TARGET/files.tar.gz.enc" || fail "Berkas gagal dicadangkan"
printf 'nama=%s\nwaktu=%s\ndatabase=%s\nversi=%s\n' "$NAME" "$STARTED" "$DB_DATABASE" "${APP_VERSION:-}" > "$TARGET/manifest.txt"
(cd "$TARGET" && sha256sum manifest.txt database.sql.gz.enc files.tar.gz.enc > SHA256SUMS)

# Cadangan yang tidak dapat dibuka tidak berguna, jadi isinya dibaca ulang sekarang.
decrypt < "$TARGET/database.sql.gz.enc" | gzip -dc | tail -n 1 | grep -q -- '-- Dump completed' || fail "Cadangan database tidak utuh"
decrypt < "$TARGET/files.tar.gz.enc" | tar -tzf - > /dev/null || fail "Cadangan berkas tidak utuh"
SIZE="$(cat "$TARGET"/* | wc -c | tr -d ' ')"
VALID=1

# Hanya folder bernama tanggal buatan skrip ini yang dihapus, dan hanya setelah cadangan baru sah.
CUTOFF="$(date -u -d "-$BACKUP_KEEP_DAYS days" +%Y%m%d-%H%M%S)"
prune() {
    local folder name
    for folder in "$1"/*/; do
        name="$(basename "$folder")"
        if [[ "$name" =~ ^[0-9]{8}-[0-9]{6}$ ]] && [[ "$name" < "$CUTOFF" ]]; then
            echo "Menghapus cadangan lama $name"
            rm -rf "${1:?}/$name"
        fi
    done
}
prune "$BACKUP_DIR"

if [ -z "$BACKUP_REMOTE" ]; then
    STATUS="local_only"
    FAIL_MESSAGE="BACKUP_REMOTE belum diisi, sehingga cadangan hanya ada di server ini"
elif is_path "$BACKUP_REMOTE"; then
    echo "Menyalin ke tujuan luar..."
    [ -d "$BACKUP_REMOTE" ] || fail "Tujuan luar tidak dapat dibuka. Periksa mount-nya"
    # Folder jaringan yang terlepas tampak sebagai folder kosong, sehingga cadangan diam-diam tersimpan di server ini.
    [ -f "$BACKUP_REMOTE/.tujuan-backup" ] || fail "Berkas .tujuan-backup tidak ada di tujuan luar. Folder jaringannya mungkin terlepas"
    cp -R "$TARGET" "$BACKUP_REMOTE/" || fail "Penyalinan ke tujuan luar gagal"
    (cd "$BACKUP_REMOTE/$NAME" && sha256sum --quiet -c SHA256SUMS) || fail "Salinan di tujuan luar berbeda dari aslinya"
    prune "$BACKUP_REMOTE"
    STATUS="success"
else
    echo "Mengirim ke tujuan luar..."
    rclone copy "$TARGET" "$BACKUP_REMOTE/$NAME" || fail "Pengiriman ke tujuan luar gagal"
    rclone check --one-way "$TARGET" "$BACKUP_REMOTE/$NAME" || fail "Salinan di tujuan luar berbeda dari aslinya"
    while read -r name; do
        name="${name%/}"
        if [[ "$name" =~ ^[0-9]{8}-[0-9]{6}$ ]] && [[ "$name" < "$CUTOFF" ]]; then
            echo "Menghapus cadangan lama $name di tujuan luar"
            rclone purge "$BACKUP_REMOTE/$name" || fail "Cadangan lama di tujuan luar gagal dihapus"
        fi
    done < <(rclone lsf --dirs-only "$BACKUP_REMOTE")
    STATUS="success"
fi

echo "Selesai: $NAME ($SIZE byte, status $STATUS)"
