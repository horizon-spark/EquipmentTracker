#!/usr/bin/env bash

set -euo pipefail

project_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$project_dir"

env_file=".env"
created=0

set_env() {
    local key="$1"
    local value="$2"

    if grep -qE "^${key}=" "$env_file"; then
        sed -i "s|^${key}=.*|${key}=${value}|" "$env_file"
    else
        printf '\n%s=%s\n' "$key" "$value" >> "$env_file"
    fi
}

if [ ! -f "$env_file" ]; then
    cp .env.example "$env_file"
    chmod 600 "$env_file"
    created=1

    set_env APP_ENV production
    set_env APP_DEBUG false
    set_env APP_URL http://localhost
    set_env SESSION_DRIVER file
    set_env SESSION_LIFETIME 480
    set_env CACHE_STORE file
    set_env LOG_LEVEL warning
    set_env TRUSTED_PROXIES '*'

    echo "Создан $env_file из .env.example с production-настройками для Docker"
fi

if grep -qE '^APP_KEY=[[:space:]]*$' "$env_file"; then
    if command -v openssl >/dev/null 2>&1; then
        app_key="base64:$(openssl rand -base64 32)"
    else
        app_key="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
    fi

    sed -i "s|^APP_KEY=.*|APP_KEY=${app_key}|" "$env_file"
    echo "Сгенерирован APP_KEY"
fi

if ! grep -qE '^APP_KEY=.+' "$env_file"; then
    echo "Ошибка: не удалось задать APP_KEY в $env_file" >&2
    exit 1
fi

if [ "$created" = "0" ] && ! grep -qE '^APP_ENV=production$' "$env_file"; then
    echo "Внимание: в существующем $env_file установлен APP_ENV не production — проверьте настройки перед боевым запуском."
fi

echo "Готово. Проверьте APP_URL и APP_PORT в $env_file, затем выполните:"
echo "  docker compose up -d --build"
