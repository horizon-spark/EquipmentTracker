#!/usr/bin/env bash

set -euo pipefail

interval="${BACKUP_INTERVAL:-86400}"

while true; do
    /var/www/html/deploy/backup.sh || echo "[backup] Ошибка резервного копирования, продолжаю работу" >&2
    sleep "$interval"
done
