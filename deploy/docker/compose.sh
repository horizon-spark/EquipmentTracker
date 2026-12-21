#!/usr/bin/env bash

set -euo pipefail

project_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$project_dir"

if [ ! -f .env.docker ]; then
    echo "Файл .env.docker не найден. Сначала выполните ./deploy/docker/init.sh" >&2
    exit 1
fi

exec docker compose --env-file .env.docker -f compose.yaml "$@"
