# Запуск EquipmentTracker на Debian 13 без Docker (локальная сеть)

Инструкция для одной виртуальной машины и одного пользователя. Приложение доступно только из локальной сети, без публичного интернета.

Если нужен более простой и воспроизводимый деплой, используйте Docker Compose из основного `README.md` (`./deploy/docker/init.sh`, затем `./deploy/docker/compose.sh up -d --build`). Эта инструкция — нативный вариант без Docker.

Есть две схемы на выбор:

| Схема | Когда подходит |
|---|---|
| **A. Caddy + php-fpm** (рекомендуется) | Постоянная работа. Быстрее, нормальная отдача статики, таймауты, отдельный access-log. |
| **B. `artisan serve` под systemd** | Нужно поднять за 5 минут и не хочется ставить php-fpm. Для одного пользователя в LAN работоспособно, но это dev-сервер. |

Общий принцип раскладки:

```text
/var/www/equipment-tracker     код (git)
/var/lib/equipment-tracker     SQLite-база
/etc/equipment-tracker         .env с APP_KEY
/var/backups/equipment-tracker резервные копии
```

Код и данные разделены: обновление, откат и `git clean` не касаются базы.

---

## 1. Пакеты

```bash
sudo apt update

sudo apt install -y \
    php-cli php-fpm php-sqlite3 php-mbstring php-xml php-curl php-zip php-intl \
    sqlite3 caddy composer git unzip nodejs npm
```

Проверьте версии:

```bash
php -v          # нужен PHP 8.3 или новее
systemctl list-units --type=service 'php*-fpm*'
ls /etc/php      # запомните версию, она понадобится в Caddyfile
node -v         # Vite 8 требует Node ^20.19 или >=22.12
```

Если в Debian 13 доступен PHP 8.4, ставьте пакеты `php8.4-*` явно. Если Node слишком старый, соберите assets на другой машине и скопируйте `public/build` (см. `BUILD_ASSETS` в разделе 11).

---

## 2. Параметры VM и php-fpm

Графический интерфейс серверу не нужен: приложение открывают с другого устройства в сети, а на VM работают только SSH, Caddy и php-fpm.

### Размеры

| Ресурс | Минимум | Комфортно | Зачем |
|---|---|---|---|
| vCPU | 1 | 2 | второй ускоряет `composer install` и `npm run build` |
| RAM | 1 ГБ | 2 ГБ | см. ниже |
| Диск | 10 ГБ | 16 ГБ | система, `vendor`, база и 30 дней бэкапов |

Ориентировочное потребление в простое: Debian без GUI — 120–200 МБ, Caddy — около 30 МБ, php-fpm master и пара воркеров — около 100 МБ, SQLite — единицы мегабайт.

`composer install` и особенно `npm run build` кратковременно требуют 1–2 ГБ. Если собирать фронтенд на сервере, добавьте 1–2 ГБ swap. Если собирать в CI и привозить `public/build` (`BUILD_ASSETS=0`), хватит 1 ГБ.

### Установка без GUI

При установке Debian 13 netinst снимите все задачи, кроме `SSH server` и `standard system utilities`. Если GUI уже установлен, его можно отключить без переустановки:

```bash
sudo systemctl set-default multi-user.target
sudo systemctl disable --now gdm3    # или lightdm / sddm
```

Перед удалением десктопных пакетов (`apt purge`) сделайте снапшот VM.

SSH настройте по ключам, без пароля:

```bash
# /etc/ssh/sshd_config.d/no-password.conf
PasswordAuthentication no
```

```bash
sudo systemctl reload ssh
```

### Сеть

VM должна быть в bridged-режиме: при NAT из локальной сети её не видно, и доступ останется только через проброс портов на хосте. Проверка:

```bash
ip -4 addr show      # адрес из подсети офиса, а не 10.0.2.15 из VirtualBox NAT
```

Правила `ufw` для доступа из LAN — в разделе 9.

### php-fpm для одного пользователя

Штатный пул держит воркеры постоянно. Для персонального приложения выгоднее создавать их только на время запроса — в `/etc/php/8.4/fpm/pool.d/www.conf`:

```ini
pm = ondemand
pm.max_children = 5
pm.process_idle_timeout = 10s
pm.max_requests = 500
```

```bash
sudo systemctl reload php8.4-fpm
```

Если версия PHP другая, поправьте путь: `ls /etc/php`.

Debian 13 без GUI для такого приложения достаточно лёгкий. Переходить на Alpine или другой «лёгкий» дистрибутив смысла нет: экономия в десятки мегабайт не окупает проблемы с пакетами PHP.

---

## 3. Код и пользователь

```bash
sudo mkdir -p /var/www/equipment-tracker
sudo chown "$USER":"$USER" /var/www/equipment-tracker

git clone <URL-репозитория> /var/www/equipment-tracker
cd /var/www/equipment-tracker

# Чтобы деплой-пользователь мог писать туда же, куда пишет php-fpm
sudo usermod -aG www-data "$USER"
newgrp www-data        # или выйдите из сессии и зайдите снова
```

Для приватного репозитория деплой-пользователю нужен доступ к `git fetch`: SSH deploy key или token в credential helper. `deploy/deploy.sh` выполняется на самой VM, не на рабочей машине.

---

## 4. Данные и окружение

Каталог с базой:

```bash
sudo install -d -m 750 -o www-data -g www-data /var/lib/equipment-tracker

# Новая установка
sudo touch /var/lib/equipment-tracker/database.sqlite

# Или перенос уже существующей базы
# sudo mv database/database.sqlite /var/lib/equipment-tracker/database.sqlite

sudo chown www-data:www-data /var/lib/equipment-tracker/database.sqlite
sudo chmod 660 /var/lib/equipment-tracker/database.sqlite
```

`.env` выносим из каталога кода и подключаем симлинком:

```bash
sudo install -d -m 750 -o www-data -g www-data /etc/equipment-tracker
sudo install -m 640 -o www-data -g www-data \
    deploy/env.production.example /etc/equipment-tracker/.env

sudo ln -sfn /etc/equipment-tracker/.env .env
sudo -e /etc/equipment-tracker/.env      # поправьте APP_URL
```

Если `.env` уже существует, перенесите его вместо копирования шаблона:

```bash
sudo mv .env /etc/equipment-tracker/.env
sudo chown www-data:www-data /etc/equipment-tracker/.env
sudo chmod 640 /etc/equipment-tracker/.env
sudo ln -s /etc/equipment-tracker/.env .env
```

`APP_URL` должен совпадать с тем адресом, по которому открывают приложение: `http://192.168.1.50` для схемы A или `http://192.168.1.50:8000` для схемы B.

---

## 5. Зависимости и сборка

```bash
composer install --no-dev --optimize-autoloader

npm ci
npm run build
```

`public/build` и `vendor` в git не входят — после `git pull` их нужно собирать заново (для схемы A это делает `deploy/deploy.sh`).

---

## 6. Права

php-fpm работает от `www-data`, деплой — от вашего пользователя. Настройте общую группу:

```bash
sudo chgrp -R www-data storage bootstrap/cache
sudo chmod -R g+ws storage bootstrap/cache
```

Бит `s` на каталогах заставляет новые файлы наследовать группу `www-data`, поэтому оба пользователя смогут писать в кеш и логи.

---

## 7. Схема A: Caddy + php-fpm

Скопируйте Caddyfile и поправьте в нём путь к сокету php-fpm (`php8.4-fpm.sock`, если у вас PHP 8.4):

```bash
sudo cp deploy/caddy/Caddyfile /etc/caddy/Caddyfile
sudo -e /etc/caddy/Caddyfile

sudo caddy validate --config /etc/caddy/Caddyfile
```

Caddy работает от пользователя `caddy` и должен иметь доступ к сокету php-fpm:

```bash
sudo usermod -aG www-data caddy
sudo systemctl restart caddy
sudo systemctl enable caddy

ls -l /run/php/php8.4-fpm.sock     # srw-rw---- www-data www-data
```

Сайт слушает порт 80 на всех интерфейсах. Ограничение доступа — в разделе 9. При необходимости привяжите Caddy к конкретному адресу, добавив в блок сайта строку `bind 192.168.1.50`.

---

## 8. Ключ и администратор

```bash
sudo -u www-data php artisan key:generate
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan app:create-admin admin@example.com --name="Администратор"
```

Команда запросит пароль (минимум 8 символов). Замените e-mail; при необходимости можно передать `--password`, но интерактивный ввод безопаснее. `APP_KEY` после этого не меняйте: его смена ломает сессии и Livewire-снапшоты. Копия ключа хранится в бэкапе `.env`.

---

## 9. Доступ только из локальной сети

```bash
sudo ufw allow 22/tcp
sudo ufw allow from 192.168.0.0/16 to any port 80 proto tcp
# для схемы B:
# sudo ufw allow from 192.168.0.0/16 to any port 8000 proto tcp

sudo ufw enable
sudo ufw status verbose
```

Подставьте свою подсеть. Не открывайте эти порты в интернет: HTTPS и защита от перебора здесь не настроены, а пароль по HTTP передаётся открытым текстом внутри LAN.

Проверка:

```bash
curl -I http://127.0.0.1/up
```

Для схемы B:

```bash
curl -I http://127.0.0.1:8000/up
```

---

## 10. Резервные копии

```bash
sudo install -d -m 700 -o www-data -g www-data /var/backups/equipment-tracker

sudo cp deploy/systemd/equipment-tracker-backup.* /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now equipment-tracker-backup.timer

# Проверить сразу, не дожидаясь ночи
sudo systemctl start equipment-tracker-backup.service
sudo journalctl -u equipment-tracker-backup.service -n 20 --no-pager
ls -lh /var/backups/equipment-tracker
```

Таймер запускается ежедневно около 03:30 и хранит копии 30 дней. Скрипт делает согласованный снимок через `sqlite3 .backup` (не `cp`), проверяет `PRAGMA integrity_check` и сохраняет рядом `.env` с `APP_KEY`.

Копии лежат на той же VM. Раз в неделю забирайте их наружу, например:

```bash
rsync -a /var/backups/equipment-tracker/ backup-host:/backups/equipment-tracker/
```

Восстановление:

```bash
sudo systemctl stop php8.4-fpm
sudo install -m 660 -o www-data -g www-data \
    /var/backups/equipment-tracker/database-20261202-033000.sqlite \
    /var/lib/equipment-tracker/database.sqlite
sudo systemctl start php8.4-fpm
```

Если менялся `.env`, верните и его из соответствующего файла `env-*`.

---

## 11. Обновление

```bash
cd /var/www/equipment-tracker
./deploy/deploy.sh
```

Скрипт по шагам: бэкап базы → режим обслуживания → `git reset --hard` на `origin/main` → `composer install` → `npm ci && npm run build` → миграции → оптимизация → перезагрузка php-fpm → выход из обслуживания → проверка `/up`. При любой ошибке приложение автоматически возвращается в рабочий режим.

`git reset --hard` отбрасывает локальные правки в каталоге кода — не редактируйте файлы проекта на VM, все изменения идут через репозиторий.

Переменные можно переопределить:

```bash
GIT_REF=v1.2.0 ./deploy/deploy.sh          # конкретный тег или коммит
BUILD_ASSETS=0 ./deploy/deploy.sh          # public/build уже собран в CI
HEALTH_URL=http://127.0.0.1:8000/up \
    FPM_SERVICE=none ./deploy/deploy.sh    # схема B
```

Если assets собираются в CI, положите `public/build` рядом с кодом и запускайте с `BUILD_ASSETS=0` — тогда на VM не нужны Node и `node_modules`.

После изменения `/etc/equipment-tracker/.env` пересоберите кеш конфигурации, иначе приложение продолжит видеть старые значения:

```bash
sudo -u www-data php artisan optimize
```

Логи приложения по умолчанию пишутся в `storage/logs/` по дням и хранятся 14 дней (`LOG_STACK=daily`, `LOG_DAILY_DAYS=14`). Логи Caddy и systemd хранятся в journald и ротируются средствами systemd.

---

## 12. Откат

Код:

```bash
git reset --hard <предыдущий-коммит>
composer install --no-dev --optimize-autoloader
sudo -u www-data php artisan optimize
sudo -u www-data php artisan filament:optimize
sudo systemctl reload php8.4-fpm
```

Для схемы B вместо перезагрузки php-fpm: `sudo systemctl restart equipment-tracker && sudo -u www-data php artisan up`.

База откатывается только вручную из бэкапа (раздел 10): код и данные теперь живут отдельно, и `git reset` их не трогает.

---

## 13. Схема B: только `artisan serve`

```bash
sudo cp deploy/systemd/equipment-tracker.service /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now equipment-tracker
sudo systemctl status equipment-tracker
```

В `/etc/equipment-tracker/.env`:

```dotenv
APP_URL=http://192.168.1.50:8000
```

Порт открывается в разделе 9. Отдельный воркер нужен только при `QUEUE_CONNECTION=database`:

```bash
sudo cp deploy/systemd/equipment-tracker-worker.service /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now equipment-tracker-worker
```

Для одного пользователя рекомендуется `QUEUE_CONNECTION=sync` — тогда импорт и экспорт выполняются прямо в запросе и воркер не нужен.

---

## 14. HTTPS внутри локальной сети (опционально)

Если пароль по HTTP в LAN не устраивает, Caddy умеет выпускать сертификат от собственного внутреннего CA:

1. В Caddyfile замените адрес сайта на `https://tracker.lan` и добавьте `tls internal`.
2. Добавьте `tracker.lan` в локальный DNS или в `/etc/hosts` на клиентах.
3. Установите корневой сертификат Caddy на клиентские устройства: `/var/lib/caddy/.local/share/caddy/pki/authorities/local/root.crt`.
4. В `/etc/equipment-tracker/.env` задайте:
   ```dotenv
   APP_URL=https://tracker.lan
   TRUSTED_PROXIES=*
   SESSION_SECURE_COOKIE=true
   ```
5. Убедитесь, что php-fpm получает `HTTPS=on` (в `php_fastcgi` можно указать `env HTTPS on`), и пересоберите кеш: `sudo -u www-data php artisan optimize`.
6. Откройте 443 вместо 80 в ufw.

---

## 15. Если не запускается

1. Конфигурация приложения:

   ```bash
   cd /var/www/equipment-tracker
   sudo -u www-data php artisan about
   ```

2. Логи:

   ```bash
   sudo journalctl -u caddy -n 100 --no-pager
   sudo journalctl -u php8.4-fpm -n 100 --no-pager
   tail -100 storage/logs/laravel.log
   ```

3. **502 Bad Gateway** — Caddy не достучался до php-fpm. Проверьте путь к сокету в Caddyfile, что php-fpm запущен и что `caddy` входит в группу `www-data` (`groups caddy`).

4. **500** — чаще всего права: `ls -la storage bootstrap/cache`, затем `sudo chgrp -R www-data storage bootstrap/cache && sudo chmod -R g+ws storage bootstrap/cache`.

5. **Нет стилей / «Unable to locate file in Vite manifest»** — не собран фронтенд: `npm run build`, проверьте `public/build/manifest.json`.

6. **`database is locked`** — сессии или кеш пишут в SQLite. В `.env` должны быть `SESSION_DRIVER=file` и `CACHE_STORE=file`.

7. **`CorruptComponentPayloadException`** — поменялся `APP_KEY`. Верните прежний ключ из бэкапа `.env`, закройте старые вкладки и почистите cookies.

8. Порт занят:

   ```bash
   ss -ltnp | grep -E ':80|:8000'
   ```

9. Полезные команды:

   ```bash
   sudo systemctl status caddy php8.4-fpm
   sudo systemctl reload php8.4-fpm
   sudo systemctl list-timers equipment-tracker-backup.timer
   ```
