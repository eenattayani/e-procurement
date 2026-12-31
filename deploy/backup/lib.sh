# Dipakai backup.sh dan restore.sh. Bukan untuk dijalankan langsung.

fail() {
    FAIL_MESSAGE="$1"
    echo "GAGAL: $1" >&2
    exit 1
}

need() {
    for name in "$@"; do
        [ -n "${!name:-}" ] || fail "Variabel $name belum diisi"
    done
}

# Kata sandi database ditulis ke berkas sementara agar tidak terlihat di daftar proses.
write_credentials() {
    CREDENTIALS="$WORK_DIR/client.cnf"
    (umask 077; printf '[client]\nhost="%s"\nport="%s"\nuser="%s"\npassword="%s"\ndefault-character-set=utf8mb4\n' \
        "$DB_HOST" "${DB_PORT:-3306}" "$DB_USERNAME" "$(printf '%s' "$DB_PASSWORD" | sed 's/[\\"]/\\&/g')" > "$CREDENTIALS")
}

dump_database() {
    "${MYSQL_BIN}mysqldump" --defaults-extra-file="$CREDENTIALS" --single-transaction --quick --routines --triggers --events --hex-blob \
        --no-tablespaces --set-gtid-purged=OFF "$1"
}

encrypt() { openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -salt -pass env:BACKUP_PASSPHRASE; }
decrypt() { openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass env:BACKUP_PASSPHRASE; }

# Folder biasa (misalnya NAS yang di-mount) disalin langsung. Selain itu dianggap tujuan rclone.
is_path() { case "$1" in /*) return 0 ;; *) return 1 ;; esac; }
