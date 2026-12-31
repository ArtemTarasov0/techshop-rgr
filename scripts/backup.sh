#!/usr/bin/env bash
set -euo pipefail

PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BACKUP_DIR="${PROJECT_DIR}/backups"
KEEP_DAYS="${KEEP_DAYS:-14}"
TIMESTAMP="$(date +%Y-%m-%d_%H-%M-%S)"
FILENAME="techshop_${TIMESTAMP}.sql.gz"
BACKUP_FILE="${BACKUP_DIR}/${FILENAME}"
LOG_FILE="${BACKUP_DIR}/backup.log"

mkdir -p "$BACKUP_DIR"

ERR_LOG="$(mktemp)"
cleanup() {
    rm -f "$ERR_LOG" "${BACKUP_FILE}.tmp"
}
trap cleanup EXIT

cd "$PROJECT_DIR"

if ! docker compose ps --status running --services | tr -d '\r' | grep -qx 'db'; then
    echo "Помилка: контейнер db не запущено." >&2
    exit 1
fi

echo "Створюю резервну копію: backups/${FILENAME} ..."

if ! docker compose exec -T db sh -c '
    MYSQL_PWD="$BACKUP_PASS" mysqldump \
        -h 127.0.0.1 \
        --single-transaction \
        --quick \
        --routines \
        --triggers \
        --events \
        --default-character-set=utf8mb4 \
        --set-gtid-purged=OFF \
        -u"$BACKUP_USER" \
        "$MYSQL_DATABASE"
' 2>"$ERR_LOG" | gzip -c > "${BACKUP_FILE}.tmp"; then
    echo "Помилка під час створення дампу:" >&2
    cat "$ERR_LOG" >&2
    exit 1
fi

if ! gzip -t "${BACKUP_FILE}.tmp"; then
    echo "Помилка: створений архів пошкоджено." >&2
    exit 1
fi

mv "${BACKUP_FILE}.tmp" "$BACKUP_FILE"

(
    cd "$BACKUP_DIR"
    sha256sum "$FILENAME" > "${FILENAME}.sha256"
)

DELETED_COUNT="$(find "$BACKUP_DIR" -maxdepth 1 -type f \
    \( -name 'techshop_*.sql.gz' -o -name 'techshop_*.sql.gz.sha256' \) \
    -mtime +"$KEEP_DAYS" -print -delete | wc -l | tr -d ' ')"

FILE_SIZE="$(du -h "$BACKUP_FILE" | awk '{print $1}')"
echo "[$(date '+%Y-%m-%d %H:%M:%S')] OK: ${FILENAME} (${FILE_SIZE}), видалено застарілих файлів: ${DELETED_COUNT}" >> "$LOG_FILE"

echo "Готово: backups/${FILENAME} (${FILE_SIZE})"
echo "Контрольна сума: backups/${FILENAME}.sha256"
if [ "$DELETED_COUNT" -gt 0 ]; then
    echo "Видалено застарілих файлів (>${KEEP_DAYS} дн.): ${DELETED_COUNT}"
fi