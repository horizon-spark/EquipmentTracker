# Handoff: EquipmentTracker

Актуально на 21 декабря 2026.

## Что это

Внутренняя система учёта ИТ-оборудования на **Laravel 13 + Filament 4**. Русский интерфейс, собственная тема, SQLite. Рассчитана на одного-нескольких пользователей, запуск локально, на Debian VM или через Docker Compose.

## Текущее состояние

- **51 тест проходит**, Pint чистый.
- `package-lock.json` добавлен и используется в `composer run setup`, `deploy/deploy.sh` и Docker-сборке.
- Реализовано:
  - оборудование, сотрудники, локации, типы оборудования, расходники, обслуживания;
  - автоматическое списание расходников при обслуживании;
  - возврат остатков при отвязке/удалении обслуживания;
  - импорт/экспорт CSV;
  - фильтры по всем основным сущностям;
  - русская тема, дашборд, светлая/тёмная темы;
  - роли не реализованы (см. ограничения).
- Для production:
  - команда `php artisan app:create-admin` создаёт или обновляет администратора;
  - демо-сидер идемпотентен;
  - `DatabaseSeeder` не создаёт демо-данные при `APP_ENV=production`;
  - поддержка `TRUSTED_PROXIES` для работы за reverse-proxy (Caddy/Nginx);
  - ротация логов: Laravel `LOG_STACK=daily` (`LOG_DAILY_DAYS=14`), Docker-логи ограничены 3×10 МБ на сервис;
  - Docker: `Dockerfile` (multi-stage app + web), `compose.yaml`, `deploy/docker/` (`init.sh`, entrypoint, Caddy, PHP-конфиг, бэкап);
  - нативный деплой на Debian VM: Caddy + php-fpm + systemd, `deploy/deploy.sh`, `deploy/backup.sh`, таймер бэкапов.

## Стек

| Компонент | Версия |
|---|---|
| PHP | 8.3+ (Docker: PHP 8.4) |
| Laravel | 13.x |
| Filament | 4.x |
| БД | SQLite |
| Frontend | Vite, Tailwind CSS 4 |
| Docker | `compose.yaml`, Caddy, PHP-FPM |
| Тесты | PHPUnit 12 |
| Форматирование | Pint |

## Запуск в разработке

```bash
composer run setup
php artisan db:seed
composer run dev
```

`composer run dev` поднимает `artisan serve`, очередь, логи и Vite.

Или вручную:

```bash
php artisan serve
php artisan queue:work
npm run dev
```

Админка: `http://localhost:8000/admin`
Dev-доступ: `test@example.com` / `password` (создаётся только вне production)

Импорт/экспорт в dev используют очередь `database`, поэтому нужен воркер — `composer run dev` его запускает.

## Запуск через Docker

```bash
./deploy/docker/init.sh
# если .env ещё не было, он создаётся из .env.example с production-настройками
# поправьте APP_URL и APP_PORT в .env при необходимости
docker compose up -d --build
docker compose exec app php artisan app:create-admin admin@example.com --name="Администратор"
```

Для Docker и локальной разработки используется один общий `.env`. Путь к SQLite внутри контейнера (`/var/lib/equipment-tracker/database.sqlite`) задаётся в `compose.yaml`, остальные параметры берутся из `.env`.

- `app` — PHP-FPM, при старте выполняет `package:discover`, миграции, `optimize`, `filament:optimize`.
- `web` — Caddy, публикует порт `${APP_PORT:-80}`.
- `worker` — `queue:work` для CSV-импорта/экспорта.
- `backup` — раз в `BACKUP_INTERVAL` секунд (по умолчанию 86400) делает снимок SQLite и `.env` в том `backup_data`.

Тома: `db_data`, `storage_data`, `bootstrap_cache`, `backup_data`. **Не используйте `docker compose down -v` на рабочем сервере** — это удалит базу и бэкапы.

Обновление:

```bash
git pull
docker compose up -d --build
```

При старте миграции применяются автоматически. Перед обновлением можно сделать бэкап вручную:

```bash
docker compose exec backup bash /var/www/html/deploy/backup.sh
docker compose cp backup:/var/backups/equipment-tracker ./backups
```

## Запуск на VM (Debian 13) без Docker

Подробно: `deploy/systemd/README.md`.

Коротко (Caddy + php-fpm):

```bash
# код в /var/www/equipment-tracker, база в /var/lib/equipment-tracker,
# .env в /etc/equipment-tracker/.env
sudo -u www-data php artisan key:generate
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan app:create-admin admin@example.com --name="Администратор"
sudo -u www-data php artisan optimize
sudo -u www-data php artisan filament:optimize
```

Альтернатива — `artisan serve` под systemd (`deploy/systemd/equipment-tracker.service`). Для одного пользователя в `.env` рекомендуется `QUEUE_CONNECTION=sync`; для очереди на `database` установите `equipment-tracker-worker.service`.

Для HTTPS внутри LAN или за внешним прокси задайте в `.env`:

```dotenv
TRUSTED_PROXIES=*
SESSION_SECURE_COOKIE=true
```

и пересоберите кеш: `sudo -u www-data php artisan optimize`.

## Ключевая бизнес-логика

- Таблицы: `location`, `employee`, `type_equipment`, `equipment`, `supplies`, `service`, `service_supplies`.
- `employee` — доменная таблица сотрудников; `users` — только аутентификация.
- `equipment.inv_number` и `equipment.serial_number` уникальны.
- Логика склада — в `app/Models/ServiceSupply.php`:
  - добавление расходника списывает остаток;
  - изменение `quantity_used` списывает/возвращает разницу;
  - отвязка возвращает остаток;
  - удаление обслуживания возвращает все расходники;
  - всё в транзакции с `lockForUpdate`.
- Проверки остатков также есть в БД (`quantity >= 0`, `quantity_used > 0`).

## Импорт и экспорт CSV

- Экспорт доступен для оборудования, сотрудников, локаций, типов оборудования, расходников и обслуживаний.
- Импорт поддерживает те же сущности, кроме расходников, использованных в обслуживании.
- При импорте обслуживаний расходники **не списываются**.
- Импорт сотрудников может создать локацию, если указан адрес.
- Импорт оборудования создаёт тип автоматически, но сотрудник должен существовать заранее.
- Ошибки импорта выгружаются отдельным CSV.

## Основные файлы

```text
app/Console/Commands/CreateAdminCommand.php  # создание/обновление администратора
app/Models/ServiceSupply.php                 # складская логика
app/Filament/Resources/                      # CRUD-ресурсы
app/Filament/Exports/                        # экспорт CSV
app/Filament/Imports/                        # импорт CSV
app/Filament/Widgets/                        # дашборд
app/Providers/Filament/AdminPanelProvider.php
bootstrap/app.php                            # TRUSTED_PROXIES
resources/css/filament/admin/theme.css       # тема
deploy/docker/                               # Docker entrypoint, Caddy, init.sh
deploy/systemd/                              # systemd + инструкция (без Docker)
deploy/backup.sh                             # бэкап SQLite + .env
deploy/deploy.sh                             # деплой нативной установки
Dockerfile                                   # multi-stage app + web
compose.yaml                                 # app, worker, web, backup
database/migrations|seeders|factories
tests/Feature/
README.md
```

## Важные нюансы

- **Не перезаписывайте** `database/database.sqlite`, `.env` и `storage/` при обновлении.
- **Docker:** `.env` лежит на хосте и передаётся сервисам; `APP_KEY` должен оставаться неизменным. Не удаляйте тома `down -v`. Путь к SQLite внутри контейнера задаётся в `compose.yaml`.
- **Нативная установка:** база и `.env` вынесены из каталога кода (`/var/lib/equipment-tracker`, `/etc/equipment-tracker`).
- `APP_KEY` должен оставаться неизменным. Смена ключа ломает сессии и Livewire-снапшоты.
- `CorruptComponentPayloadException` обычно означает старую вкладку от другого экземпляра приложения с другим `APP_KEY`; помогает закрыть вкладку/почистить cookies.
- `php artisan migrate:fresh --seed` **удаляет все данные** и заливает демо-данные. Для production не использовать.
- `DatabaseSeeder` в production ничего не делает; администратора создавайте через `php artisan app:create-admin`.
- `artisan serve` подходит для одного пользователя в локальной сети, но не для публичного интернета. Для внешнего доступа используйте reverse-proxy с HTTPS (Caddy/Nginx).
- В Docker без `--build` изменения кода не попадут в образ: после `git pull` выполняйте `docker compose up -d --build`.

## Ограничения

- Нет ролей и политик: любой авторизованный пользователь имеет полный доступ.
- Нет журнала движений склада (только текущий остаток и расход по обслуживаниям).
- Импорт обслуживаний не списывает расходники — только создаёт записи.
- Нет API и пользовательского управления кроме стандартного профиля.
- Одна панель, один контур.
- Автоматического CI/CD и внешнего мониторинга нет.

## Разумные следующие шаги

1. Роли и политики доступа.
2. Журнал движений склада: приход/списание/возврат.
3. Статусы оборудования: на складе, выдано, в ремонте, списано.
4. Уведомления о низком остатке расходников.
5. Импорт обслуживаний с расходниками или явное ограничение только UI.
6. Аудит действий пользователей.
7. При публичном доступе — HTTPS, резервное копирование с выгрузкой наружу и мониторинг.
