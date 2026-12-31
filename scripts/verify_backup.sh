#!/usr/bin/env bash
set -euo pipefail

PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BACKUP_DIR="${PROJECT_DIR}/backups"

cd "$PROJECT_DIR"

if [ $# -ge 1 ]; then
    if [[ "$1" = /* ]]; then
        BACKUP_FILE="$1"
    else
        BACKUP_FILE="${PROJECT_DIR}/$1"
    fi
else
    BACKUP_FILE="$(ls -1t "${BACKUP_DIR}"/techshop_*.sql.gz 2>/dev/null | head -n 1 || true)"
fi

if [ -z "$BACKUP_FILE" ] || [ ! -s "$BACKUP_FILE" ]; then
    echo "Помилка: файл бекапу не знайдено або він порожній." >&2
    exit 1
fi

REL_NAME="$(basename "$BACKUP_FILE")"
BACKUP_FOLDER="$(dirname "$BACKUP_FILE")"
SHA_FILE="${BACKUP_FILE}.sha256"

if ! docker compose ps --status running --services </dev/null | tr -d '\r' | grep -qx 'db'; then
    echo "Помилка: контейнер db не запущено." >&2
    exit 1
fi

ERR_LOG="$(mktemp)"
VERIFY_DB=""

cleanup() {
    if [ -n "$VERIFY_DB" ]; then
        docker compose exec -T db sh -c '
            MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot -e "DROP DATABASE IF EXISTS \`$1\`;"
        ' _ "$VERIFY_DB" </dev/null >/dev/null 2>&1 || true
    fi
    rm -f "$ERR_LOG"
}
trap cleanup EXIT

echo "Перевіряю файл: ${REL_NAME}"

if [ -f "$SHA_FILE" ]; then
    (cd "$BACKUP_FOLDER" && sha256sum -c "${REL_NAME}.sha256")
else
    echo "Увага: файл контрольної суми ${REL_NAME}.sha256 не знайдено, крок пропущено."
fi

gzip -t "$BACKUP_FILE"
echo "Архів gzip: OK"

DB_NAME="$(docker compose exec -T db sh -c 'printf "%s" "$MYSQL_DATABASE"' </dev/null 2>"$ERR_LOG" | tr -d '\r')"
if ! [[ "$DB_NAME" =~ ^[a-zA-Z0-9_]+$ ]]; then
    echo "Помилка: некоректна назва бази даних." >&2
    cat "$ERR_LOG" >&2
    exit 1
fi

VERIFY_DB="${DB_NAME}_verify"

echo "Створюю тимчасову БД ${VERIFY_DB} і відновлюю дамп..."
if ! docker compose exec -T db sh -c '
    MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot \
        -e "DROP DATABASE IF EXISTS \`$1\`; CREATE DATABASE \`$1\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
' _ "$VERIFY_DB" </dev/null 2>"$ERR_LOG"; then
    cat "$ERR_LOG" >&2
    exit 1
fi

if ! gzip -dc "$BACKUP_FILE" | docker compose exec -T db sh -c '
    MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot "$1"
' _ "$VERIFY_DB" 2>"$ERR_LOG"; then
    echo "Помилка під час відновлення дампу:" >&2
    cat "$ERR_LOG" >&2
    exit 1
fi

get_tables() {
    local schema="$1"
    if ! docker compose exec -T db sh -c '
        MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -N -B -uroot \
            -e "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = '\''$1'\'' AND TABLE_TYPE = '\''BASE TABLE'\'' ORDER BY TABLE_NAME;"
    ' _ "$schema" </dev/null 2>"$ERR_LOG" | tr -d '\r'; then
        cat "$ERR_LOG" >&2
        return 1
    fi
}

get_row_count() {
    local schema="$1"
    local table="$2"
    if ! docker compose exec -T db sh -c '
        MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -N -B -uroot -e "SELECT COUNT(*) FROM \`$1\`.\`$2\`;"
    ' _ "$schema" "$table" </dev/null 2>"$ERR_LOG" | tr -d '\r'; then
        cat "$ERR_LOG" >&2
        return 1
    fi
}

LIVE_TABLES="$(get_tables "$DB_NAME")"
VERIFY_TABLES="$(get_tables "$VERIFY_DB")"

echo
echo "Порівняння кількості рядків (${DB_NAME} vs ${VERIFY_DB}):"
printf "  %s | %s | %s | %s\n" "Таблиця         " "  Робоча" "   Бекап" "Статус"
printf "  %s-+-%s-+-%s-+-%s\n" "----------------" "--------" "--------" "------"

MISMATCH=0
CHECKED=0
ALL_TABLES="$(printf '%s\n%s\n' "$LIVE_TABLES" "$VERIFY_TABLES" | sed '/^$/d' | sort -u)"

if [ -z "$ALL_TABLES" ]; then
    echo "Помилка: у базі даних не знайдено жодної таблиці." >&2
    exit 1
fi

while IFS= read -r tbl <&3; do
    if [ -z "$tbl" ]; then
        continue
    fi

    if ! [[ "$tbl" =~ ^[a-zA-Z0-9_]+$ ]]; then
        echo "Помилка: некоректна назва таблиці: ${tbl}" >&2
        exit 1
    fi

    if printf '%s\n' "$LIVE_TABLES" | grep -qx "$tbl"; then
        LIVE_CNT="$(get_row_count "$DB_NAME" "$tbl")"
    else
        LIVE_CNT="немає"
    fi

    if printf '%s\n' "$VERIFY_TABLES" | grep -qx "$tbl"; then
        VERIFY_CNT="$(get_row_count "$VERIFY_DB" "$tbl")"
    else
        VERIFY_CNT="немає"
    fi

    if [ "$LIVE_CNT" = "$VERIFY_CNT" ]; then
        STATUS="OK"
    else
        STATUS="РІЗНИЦЯ"
        MISMATCH=1
    fi

    CHECKED=$((CHECKED + 1))
    printf "  %-16s | %8s | %8s | %s\n" "$tbl" "$LIVE_CNT" "$VERIFY_CNT" "$STATUS"
done 3<<< "$ALL_TABLES"

echo
if [ "$MISMATCH" -ne 0 ]; then
    echo "ПОМИЛКА: дані у бекапі не збігаються з робочою БД." >&2
    exit 1
fi

echo "Успішно: усі таблиці (${CHECKED}) й кількість рядків збігаються. Тимчасову БД ${VERIFY_DB} буде видалено."