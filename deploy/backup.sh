#!/usr/bin/env bash
#
# Резервная копия SQLite-базы и .env (в нём APP_KEY).
# Запускается из systemd-таймера и из deploy.sh перед обновлением.
#
# Переопределяемые переменные:
#   APP_DIR        /var/www/equipment-tracker
#   ENV_FILE       $APP_DIR/.env (в Docker можно указать смонтированный файл)
#   BACKUP_DIR     /var/backups/equipment-tracker
#   RETENTION_DAYS 30

set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/equipment-tracker}"
ENV_FILE="${ENV_FILE:-$APP_DIR/.env}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/equipment-tracker}"
RETENTION_DAYS="${RETENTION_DAYS:-30}"

log() {
    printf '[backup %s] %s\n' "$(date '+%F %T')" "$*"
}

if ! mkdir -p "$BACKUP_DIR" 2>/dev/null || [ ! -w "$BACKUP_DIR" ]; then
    log "Нет прав на запись в $BACKUP_DIR"
    log "Создайте каталог от root: install -d -m 700 -o www-data -g www-data $BACKUP_DIR"
    exit 1
fi

chmod 700 "$BACKUP_DIR"

env_file="$ENV_FILE"
if [ ! -r "$env_file" ] && [ -z "${DB_CONNECTION:-}" ] && [ -z "${DB_DATABASE:-}" ]; then
    log "Не могу прочитать $env_file и не заданы переменные окружения DB_CONNECTION/DB_DATABASE"
    exit 1
fi

get_env() {
    local value=""

    if [ -r "$env_file" ]; then
        value="$(sed -n "s/^$1=//p" "$env_file" \
            | tail -n 1 \
            | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//")"
    fi

    if [ -z "$value" ]; then
        value="$(printenv "$1" 2>/dev/null || true)"
    fi

    printf '%s\n' "$value"
}

connection="$(get_env DB_CONNECTION)"
connection="${connection:-sqlite}"

if [ "$connection" != "sqlite" ]; then
    log "DB_CONNECTION=$connection — скрипт умеет бэкапить только SQLite, пропускаю"
    exit 0
fi

db_path="$(get_env DB_DATABASE)"
db_path="${db_path:-database/database.sqlite}"

case "$db_path" in
    /*) ;;
    *) db_path="$APP_DIR/$db_path" ;;
esac

if [ ! -f "$db_path" ]; then
    log "Файл базы не найден: $db_path"
    exit 1
fi

stamp="$(date '+%Y%m%d-%H%M%S')"
target="$BACKUP_DIR/database-$stamp.sqlite"

# .backup делает согласованный снимок даже при записи в базу.
sqlite3 -cmd '.timeout 5000' "$db_path" ".backup '$target'"
chmod 600 "$target"

if [ "$(sqlite3 "$target" 'PRAGMA integrity_check;')" != "ok" ]; then
    log "Бэкап повреждён: $target"
    exit 1
fi

log "База: $target ($(du -h "$target" | cut -f1))"

# .env нужен для восстановления: без APP_KEY часть данных не расшифровать.
if [ -r "$env_file" ]; then
    cp "$env_file" "$BACKUP_DIR/env-$stamp"
    chmod 600 "$BACKUP_DIR/env-$stamp"
else
    log "Файл окружения недоступен, сохранён только снимок базы"
fi

find "$BACKUP_DIR" -maxdepth 1 -type f \
    \( -name 'database-*.sqlite' -o -name 'env-*' \) \
    -mtime "+$RETENTION_DAYS" -delete

log "Готово, храню $RETENTION_DAYS дней"
