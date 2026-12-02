#!/usr/bin/env bash
#
# Идемпотентный деплой EquipmentTracker на одну VM.
# Запускать от пользователя-владельца кода; sudo запросит пароль по необходимости.
#
# Переопределяемые переменные:
#   APP_DIR       /var/www/equipment-tracker
#   GIT_REF       main (ветка, тег или SHA)
#   APP_USER      www-data
#   FPM_SERVICE   php8.4-fpm
#   HEALTH_URL    http://127.0.0.1/up
#   BUILD_ASSETS  1 (0 — если public/build привозит CI)
#
# Примеры:
#   ./deploy/deploy.sh
#   GIT_REF=v1.2.0 ./deploy/deploy.sh
#   BUILD_ASSETS=0 ./deploy/deploy.sh

set -euo pipefail
umask 0002

APP_DIR="${APP_DIR:-/var/www/equipment-tracker}"
GIT_REF="${GIT_REF:-main}"
APP_USER="${APP_USER:-www-data}"
FPM_SERVICE="${FPM_SERVICE:-php8.4-fpm}"
HEALTH_URL="${HEALTH_URL:-http://127.0.0.1/up}"
BUILD_ASSETS="${BUILD_ASSETS:-1}"
PHP_BIN="${PHP_BIN:-$(command -v php)}"

# git reset --hard может обновить сам этот файл, поэтому работаем
# копией из /tmp — иначе bash дочитает уже подменённый скрипт.
if [ "${DEPLOY_RUNNING:-0}" != "1" ]; then
    self_copy="$(mktemp /tmp/equipment-tracker-deploy.XXXXXX)"
    cp "$0" "$self_copy"
    chmod 700 "$self_copy"
    DEPLOY_RUNNING=1 DEPLOY_SELF_COPY="$self_copy" exec bash "$self_copy" "$@"
fi

cd "$APP_DIR"

log() {
    printf '\n==> %s\n' "$*"
}

as_app() {
    if [ "$(id -un)" = "$APP_USER" ]; then
        "$@"
    else
        sudo -u "$APP_USER" "$@"
    fi
}

previous_sha="$(git rev-parse --short HEAD)"

cleanup() {
    local status=$?
    trap - EXIT
    as_app "$PHP_BIN" artisan up >/dev/null 2>&1 || true
    if [ -n "${DEPLOY_SELF_COPY:-}" ]; then
        rm -f "$DEPLOY_SELF_COPY"
    fi
    if [ "$status" -ne 0 ]; then
        printf '\n!! Деплой прерван (код %s).\n' "$status" >&2
        printf '   Предыдущий коммит: %s\n' "$previous_sha" >&2
        printf '   Приложение возвращено в рабочий режим.\n' >&2
        printf '   Откат: git reset --hard %s\n' "$previous_sha" >&2
    fi
    exit "$status"
}
trap cleanup EXIT

log "Резервная копия базы"
as_app /bin/bash "$APP_DIR/deploy/backup.sh"

log "Режим обслуживания"
as_app "$PHP_BIN" artisan down --retry=15

log "Получение кода: $GIT_REF"
git fetch --prune origin
target="$GIT_REF"
if git rev-parse --verify --quiet "origin/$GIT_REF" >/dev/null; then
    target="origin/$GIT_REF"
fi
git reset --hard "$target"

log "Сброс старого кеша конфигурации"
as_app "$PHP_BIN" artisan optimize:clear

log "PHP-зависимости"
composer install --no-dev --prefer-dist \
    --optimize-autoloader --classmap-authoritative --no-interaction

if [ "$BUILD_ASSETS" = "1" ]; then
    log "Сборка фронтенда"
    if [ -f package-lock.json ]; then
        npm ci --no-audit --no-fund
    else
        npm install --no-audit --no-fund
    fi
    npm run build
else
    log "Сборка фронтенда пропущена (BUILD_ASSETS=0)"
fi

log "Миграции"
as_app "$PHP_BIN" artisan migrate --force --no-interaction

log "Кеширование конфигурации, маршрутов и представлений"
as_app "$PHP_BIN" artisan optimize
as_app "$PHP_BIN" artisan filament:optimize

if systemctl is-active --quiet equipment-tracker-worker; then
    log "Перезапуск воркера очереди"
    as_app "$PHP_BIN" artisan queue:restart
    sudo systemctl restart equipment-tracker-worker
fi

log "Перезапуск PHP"
if systemctl is-active --quiet "$FPM_SERVICE"; then
    sudo systemctl reload "$FPM_SERVICE"
elif systemctl is-active --quiet equipment-tracker; then
    sudo systemctl restart equipment-tracker
else
    printf 'Не найден активный сервис (%s или equipment-tracker).\n' "$FPM_SERVICE" >&2
    exit 1
fi

log "Выход из режима обслуживания"
as_app "$PHP_BIN" artisan up

log "Проверка $HEALTH_URL"
curl -fsS --max-time 10 "$HEALTH_URL" >/dev/null

log "Готово: $(git rev-parse --short HEAD)"
