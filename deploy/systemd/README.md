# Запуск EquipmentTracker на Debian 13 (systemd)

Инструкция для одной виртуальной машины и одного пользователя. Приложение запускается через `php artisan serve` под systemd, без Nginx и прокси.

## 1. Установка пакетов

```bash
sudo apt update

sudo apt install -y \
    php-cli php-sqlite3 php-mbstring php-xml php-curl php-zip php-intl \
    composer git unzip nodejs npm
```

Проверьте версии:

```bash
php -v          # нужен PHP 8.3 или новее
composer -V
node -v         # Vite 8 требует Node ^20.19 или >=22.12
npm -v
```

Если в Debian 13 доступен PHP 8.4, можно явно поставить пакеты `php8.4-cli`, `php8.4-sqlite3` и остальные. Если Node слишком старый, установите Node 22 через NodeSource или соберите assets на другой машине и скопируйте `public/build`.

## 2. Размещение проекта

Команды ниже выполняются от обычного пользователя, который будет владельцем кода. Позже права на `storage`, `bootstrap/cache`, `database` и `.env` передадим пользователю `www-data`, под которым работает сервис.

```bash
sudo mkdir -p /var/www/equipment-tracker
sudo chown "$USER":"$USER" /var/www/equipment-tracker

git clone <URL-репозитория> /var/www/equipment-tracker
cd /var/www/equipment-tracker
```

Если репозиторий уже скопирован в другое место, поправьте путь в systemd-юнитах.

## 3. Зависимости и окружение

```bash
composer install --no-dev --optimize-autoloader

cp .env.example .env
php artisan key:generate

npm install
npm run build
```

Создайте базу SQLite и примените миграции:

```bash
touch database/database.sqlite
php artisan migrate --force
```

Отредактируйте `.env`:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=http://192.168.1.50:8000

DB_CONNECTION=sqlite
QUEUE_CONNECTION=sync
```

`APP_URL` замените на реальный IP или домен виртуальной машины.

### Вариант с очередью

`QUEUE_CONNECTION=sync` означает, что импорт и экспорт выполняются сразу в запросе — для одного пользователя этого достаточно, отдельный воркер не нужен.

Если хотите фоновую обработку:

```dotenv
QUEUE_CONNECTION=database
```

и установите `equipment-tracker-worker.service` из шага 5.

## 4. Создание администратора

```bash
cd /var/www/equipment-tracker

php artisan tinker --execute='\App\Models\User::updateOrCreate(["email" => "admin@example.com"], ["name" => "Администратор", "password" => \Illuminate\Support\Facades\Hash::make("СМЕНИТЕ_ПАРОЛЬ")]);'
```

Замените e-mail и пароль. После первого входа пароль можно сменить в профиле.

## 5. Установка systemd-сервиса

```bash
sudo cp deploy/systemd/equipment-tracker.service /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now equipment-tracker
```

Проверка:

```bash
sudo systemctl status equipment-tracker
journalctl -u equipment-tracker -f
```

Сервис будет автоматически запускаться при старте VM.

### Worker для очереди (опционально)

Только если в `.env` стоит `QUEUE_CONNECTION=database`:

```bash
sudo cp deploy/systemd/equipment-tracker-worker.service /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now equipment-tracker-worker
```

## 6. Права доступа

```bash
sudo chown -R www-data:www-data \
    /var/www/equipment-tracker/storage \
    /var/www/equipment-tracker/bootstrap/cache \
    /var/www/equipment-tracker/database

sudo chown www-data:www-data /var/www/equipment-tracker/.env
sudo chmod 640 /var/www/equipment-tracker/.env

# после смены владельца миграции и кеши выполняются уже от www-data
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan optimize
sudo -u www-data php artisan filament:optimize
```

## 7. Доступ

Если сервис слушает `0.0.0.0:8000`, приложение доступно по адресу:

```text
http://<IP-виртуальной-машины>:8000
```

Откройте порт, если используется UFW:

```bash
sudo ufw allow 8000/tcp
```

Если доступ нужен только с самой VM, замените в юните:

```text
--host=0.0.0.0
```

на:

```text
--host=127.0.0.1
```

и используйте SSH-туннель.

> Это HTTP без TLS. Для локальной сети это допустимо, но не стоит открывать порт в интернет. Для публичного доступа позже понадобится Nginx/Caddy и HTTPS.

## 8. Обновление приложения

```bash
cd /var/www/equipment-tracker

git pull

composer install --no-dev --optimize-autoloader
npm install
npm run build

sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan optimize
sudo -u www-data php artisan filament:optimize

sudo systemctl restart equipment-tracker

# если используется worker:
sudo -u www-data php artisan queue:restart
sudo systemctl restart equipment-tracker-worker
```

Перед обновлением сделайте резервную копию базы:

```bash
sudo -u www-data cp database/database.sqlite database/database-$(date +%Y%m%d-%H%M%S).sqlite
```

## 9. Полезные команды

```bash
sudo systemctl status equipment-tracker
sudo systemctl restart equipment-tracker
sudo systemctl stop equipment-tracker
sudo systemctl disable equipment-tracker

journalctl -u equipment-tracker -n 100 --no-pager
journalctl -u equipment-tracker -f
```

## 10. Если не запускается

1. Проверьте конфигурацию:

   ```bash
   cd /var/www/equipment-tracker
   sudo -u www-data php artisan about
   ```

2. Проверьте права:

   ```bash
   ls -la storage bootstrap/cache database
   ```

3. Проверьте логи:

   ```bash
   tail -100 storage/logs/laravel.log
   journalctl -u equipment-tracker -n 100 --no-pager
   ```

4. Убедитесь, что порт свободен:

   ```bash
   ss -ltnp | grep 8000
   ```
