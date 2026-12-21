#!/usr/bin/env bash

set -euo pipefail

project_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$project_dir"

env_file=".env"

if [ ! -f "$env_file" ]; then
    cp .env.docker.example "$env_file"
    chmod 600 "$env_file"
    echo "Создан $env_file из .env.docker.example"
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

if ! grep -qE '^APP_ENV=production$' "$env_file"; then
    echo "Внимание: в $env_file установлен APP_ENV не production — проверьте настройки перед боевым запуском."
fi

echo "Готово. Проверьте APP_URL и APP_PORT в $env_file, затем выполните:"
echo "  docker compose up -d --build"
