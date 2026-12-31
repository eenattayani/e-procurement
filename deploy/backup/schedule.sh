#!/usr/bin/env bash
# Menjalankan backup.sh setiap hari pada BACKUP_AT (UTC). Di server tanpa Docker, pakai cron.
set -u
export TZ=UTC
AT="${BACKUP_AT:-19:00}"
[[ "$AT" =~ ^([01][0-9]|2[0-3]):[0-5][0-9]$ ]] || { echo "BACKUP_AT harus berformat JJ:MM" >&2; exit 1; }
trap 'exit 0' TERM INT

while true; do
    NOW="$(date +%s)"
    NEXT="$(date -d "today $AT" +%s)"
    [ "$NEXT" -gt "$NOW" ] || NEXT="$(date -d "tomorrow $AT" +%s)"
    echo "Backup berikutnya $(date -d "@$NEXT" '+%Y-%m-%d %H:%M') UTC"
    sleep "$((NEXT - NOW))" & wait $!
    # Kegagalan dicatat backup.sh dan dilaporkan aplikasi. Jadwal berikutnya tetap berjalan.
    bash "$(dirname "$0")/backup.sh" || true
done
