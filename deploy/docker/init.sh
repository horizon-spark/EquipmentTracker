#!/usr/bin/env bash

set -euo pipefail

project_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$project_dir"

if [ ! -f .env ]; then
    cp .env.docker.example .env
    chmod 600 .env
    echo "Создан .env из .env.docker.example"
fi

if grep -qE '^APP_KEY=[[:space:]]*$' .env; then
    if command -v openssl >/dev/null 2>&1; then
        app_key="base64:$(openssl rand -base64 32)"
    else
        app_key="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
    fi

    sed -i "s|^APP_KEY=.*|APP_KEY=${app_key}|" .env
    echo "Сгенерирован APP_KEY"
fi

if ! grep -qE '^APP_KEY=.+' .env; then
    echo "Ошибка: не удалось задать APP_KEY в .env" >&2
    exit 1
fi

echo "Готово. Проверьте APP_URL и APP_PORT в .env, затем выполните:"
echo "  docker compose up -d --build"
