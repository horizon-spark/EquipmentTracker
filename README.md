# EquipmentTracker — учёт ИТ-оборудования

Веб-приложение для учёта ИТ-оборудования, сотрудников, локаций, обслуживания и расходников. Интерфейс построен на Filament 4, полностью русифицирован и использует собственную тему оформления.

## Возможности

- Учёт оборудования с инвентарными и серийными номерами.
- Закрепление оборудования за сотрудниками и локациями.
- Справочник типов оборудования: производитель, модель.
- Учёт обслуживания с указанием использованных расходников.
- Автоматическое списание расходников со склада при обслуживании.
- Контроль остатков: нельзя списать больше, чем есть на складе.
- Возврат расходников на склад при отвязке или удалении обслуживания.
- Импорт и экспорт CSV для оборудования, сотрудников, локаций, типов оборудования, расходников и обслуживаний.
- Фильтрация оборудования по сотруднику, типу и локации.
- Фильтры сотрудников по городу и офису, обслуживаний — по оборудованию, типу и периоду, локаций — по офису, типов оборудования — по названию и производителю.
- Дашборд со статистикой и графиком обслуживаний.
- Светлая и тёмная темы.
- Полностью русский интерфейс, даты в формате `дд.мм.гггг`.

## Стек

| Компонент | Версия |
|---|---|
| PHP | 8.3+ |
| Laravel | 13.x |
| Filament | 4.x |
| База данных | SQLite по умолчанию, возможны PostgreSQL/MySQL |
| Frontend | Vite, Tailwind CSS 4 |
| Тесты | PHPUnit 12 |
| Форматирование | Laravel Pint |

## Требования

- PHP 8.3 или новее с расширениями `pdo_sqlite` (или `pdo_mysql`/`pdo_pgsql`), `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `fileinfo`.
- Composer 2.
- Node.js `^20.19.0` или `>=22.12.0` и npm.
- Свободный порт `8000` для локального сервера (можно изменить).

Проверить версии:

```bash
php -v
composer -V
node -v
npm -v
```

## Сборка и запуск

| Сценарий | Сборка | Запуск |
|---|---|---|
| Локальная разработка | `composer run setup` (зависимости PHP/JS, `.env`, БД, `npm run build`) | `composer run dev` |
| Production через Docker | `./deploy/docker/init.sh && ./deploy/docker/compose.sh up -d --build` | `./deploy/docker/compose.sh up -d` |
| Production на VM без Docker | `composer install --no-dev --optimize-autoloader && npm ci && npm run build` | по `deploy/systemd/README.md` (Caddy + php-fpm или systemd) |

Только пересборка фронтенда: `npm ci && npm run build`. Подробные инструкции — в разделах ниже.

## Быстрый старт

```bash
git clone <url-репозитория> EquipmentTracker
cd EquipmentTracker

# Установка зависимостей, создание .env и SQLite-базы, миграции, сборка фронтенда
composer run setup

# Демонстрационные данные: пользователь, оборудование, сотрудники, обслуживания
php artisan db:seed

# Запуск сервера, очереди и Vite
composer run dev
```

После запуска приложение доступно по адресу:

- Приложение: `http://localhost:8000`
- Админ-панель: `http://localhost:8000/admin`

Корневой маршрут `/` перенаправляет в админ-панель.

### Демо-доступ

```
E-mail: test@example.com
Пароль: password
```

> Демо-данные создаются только вне окружения `production`. В production `DatabaseSeeder` ничего не создаёт — администратора создайте командой:
>
> ```bash
> php artisan app:create-admin admin@example.com --name="Администратор"
> ```
>
> Пароль запрашивается интерактивно (минимум 8 символов). Его также можно передать через `--password`, если это безопасно для вашего окружения.

### Ручная установка

Если не хотите использовать `composer run setup`:

```bash
composer install
cp .env.example .env
php artisan key:generate

# SQLite-файл не хранится в git
touch database/database.sqlite

php artisan migrate
php artisan db:seed

npm ci
npm run build

php artisan serve
```

В отдельном терминале для разработки:

```bash
npm run dev
```

### Пересоздание базы с демо-данными

```bash
php artisan migrate:fresh --seed
```

Команда удаляет все таблицы, заново применяет миграции и заполняет базу демонстрационными данными.

## Переменные окружения

Основные параметры в `.env`:

```dotenv
APP_NAME="ИТ-Учёт"
APP_ENV=local
APP_URL=http://localhost:8000
APP_LOCALE=ru
APP_FALLBACK_LOCALE=ru
APP_FAKER_LOCALE=ru_RU

LOG_CHANNEL=stack
LOG_STACK=daily
LOG_DAILY_DAYS=14
LOG_LEVEL=warning

# IP reverse-proxy через запятую или *; нужно за Caddy/Nginx с HTTPS.
TRUSTED_PROXIES=

DB_CONNECTION=sqlite
```

Логи Laravel по умолчанию ротируются ежедневно (`LOG_STACK=daily`) и хранятся `LOG_DAILY_DAYS` дней (по умолчанию 14).

Для SQLite база находится в `database/database.sqlite` и не попадает в git. Для PostgreSQL или MySQL измените блок `DB_*` и создайте базу вручную.

После изменения `.env` при необходимости очистите кеш конфигурации:

```bash
php artisan config:clear
```

## Демонстрационные данные

`DemoDataSeeder` создаёт:

- 5 локаций;
- 15 сотрудников;
- 10 типов оборудования;
- 10 расходников;
- 30 единиц оборудования: 20 выданных сотрудникам и 10 на складе;
- 25 записей обслуживания;
- связи обслуживаний с расходниками.

Сидер идемпотентен: повторный `php artisan db:seed` не создаёт дубликаты и не меняет уже созданные записи. В окружении `production` `DatabaseSeeder` не запускает демо-данные — используйте `php artisan app:create-admin`.

## Импорт и экспорт CSV

Кнопки **«Импорт CSV»** и **«Экспорт CSV»** доступны на страницах соответствующих ресурсов.

### Экспорт

- Формат: CSV (UTF-8, разделитель — запятая).
- Экспорт выполняется через очередь и завершается уведомлением со ссылкой на скачивание.
- Можно выбрать набор колонок в модальном окне.
- Экспортируются все записи, соответствующие текущим фильтрам и поиску таблицы.

Поддерживается для:

- оборудования;
- сотрудников;
- локаций;
- типов оборудования;
- расходников;
- обслуживаний (включая сводку использованных расходников).

### Импорт

- Формат: CSV (UTF-8, первая строка — заголовки).
- Перед импортом можно скачать пример CSV со всеми доступными колонками.
- Колонки CSV сопоставляются с полями вручную.
- По умолчанию существующие записи обновляются; это можно отключить чекбоксом «Обновлять существующие записи».
- Некорректные строки не прерывают импорт: их можно скачать отдельным CSV с описанием ошибок.

Колонки импорта:

| Сущность | Колонки |
|---|---|
| Локации | `city`, `office`, `address` |
| Сотрудники | `full_name`, `city`, `office`, `address` (адрес нужен только для создания новой локации) |
| Типы оборудования | `name_type`, `manufacturer`, `model` |
| Расходники | `name_supplies`, `quantity` |
| Оборудование | `inv_number`, `serial_number`, `name_type`, `manufacturer`, `model`, `full_name`, `assignment_date` |
| Обслуживания | `equipment_inv_number`, `service_date`, `description` |

Особенности:

- даты принимаются в форматах `дд.мм.гггг`, `дд/мм/гггг` и `гггг-мм-дд`;
- при импорте оборудования тип создаётся автоматически, если его ещё нет;
- сотрудник должен существовать заранее — иначе строка попадёт в CSV ошибок;
- при импорте обслуживаний расходники **не списываются** со склада: для этого используйте создание или редактирование обслуживания в интерфейсе;
- для обработки импорта и экспорта должен быть запущен воркер очереди (`php artisan queue:work` или `composer run dev`).

## Структура базы данных

```mermaid
erDiagram
    location ||--o{ employee : "сотрудники"
    employee ||--o{ equipment : "закреплено"
    type_equipment ||--o{ equipment : "тип"
    equipment ||--o{ service : "обслуживание"
    service ||--o{ service_supplies : "расходники"
    supplies ||--o{ service_supplies : "списания"

    location {
        bigint id_location PK
        varchar city
        varchar office
        varchar address
    }

    employee {
        bigint id_employee PK
        varchar full_name
        bigint id_location FK
    }

    type_equipment {
        bigint id_type PK
        varchar name_type
        varchar manufacturer
        varchar model
    }

    equipment {
        bigint id_equipment PK
        bigint id_type FK
        varchar inv_number UK
        varchar serial_number UK
        date assignment_date
        bigint id_employee FK
    }

    service {
        bigint id_service PK
        date service_date
        varchar description
        bigint id_equipment FK
    }

    supplies {
        bigint id_supply PK
        varchar name_supplies
        int quantity
    }

    service_supplies {
        bigint id_service PK
        bigint id_supply PK
        int quantity_used
    }
```

### Таблицы

| Таблица | Назначение |
|---|---|
| `location` | Локации: город, офис, адрес |
| `employee` | Сотрудники организации. Отдельная таблица, не путать с `users` для аутентификации |
| `type_equipment` | Справочник типов оборудования: название, производитель, модель |
| `equipment` | Единицы оборудования: инвентарный и серийный номера, тип, сотрудник, дата выдачи |
| `supplies` | Расходники и их остаток на складе |
| `service` | Записи обслуживания оборудования |
| `service_supplies` | Pivot-таблица: какие расходники и в каком количестве использованы при обслуживании |

Особенности схемы:

- используются явные имена первичных ключей (`id_equipment`, `id_employee` и т.д.);
- `equipment.inv_number` и `equipment.serial_number` уникальны;
- `service_supplies` имеет составной первичный ключ `(id_service, id_supply)`;
- внешние ключи настроены на `restrict`, `cascade` или `set null` в зависимости от сущности;
- на остатки действуют ограничения `quantity >= 0` и `quantity_used > 0`.

## Бизнес-логика списания расходников

Логика реализована в pivot-модели `App\Models\ServiceSupply` и работает как через Filament, так и при прямых вызовах Eloquent:

| Действие | Результат |
|---|---|
| Добавление расходника к обслуживанию | Проверка остатка и списание `quantity_used` |
| Увеличение `quantity_used` | Списание разницы |
| Уменьшение `quantity_used` | Возврат разницы на склад |
| Отвязка расходника | Возврат всего израсходованного количества |
| Удаление обслуживания | Возврат всех связанных расходников |

Все изменения выполняются в транзакции с блокировкой строки расходника. При нехватке остатка выбрасывается ошибка валидации, а изменения откатываются.

Расходники можно выбрать:

- при создании обслуживания — блок «Использованные расходники» в форме;
- при редактировании — через relation manager «Расходники».

## Интерфейс

- Русская локаль Laravel и Filament.
- Собственная тема Filament: индиго-фиолетовая палитра, градиентный фон, тёмная боковая панель, стеклянные карточки, скругления и мягкие тени.
- Логотип и favicon `public/images/`.
- Навигация сгруппирована:
  - **Учёт** — оборудование и сотрудники;
  - **Склад** — расходники;
  - **Сервис** — обслуживания;
  - **Справочники** — локации и типы оборудования.
- Дашборд «Обзор»: карточки статистики и график обслуживаний за последние 6 месяцев.
- Поддержка светлой и тёмной темы.

Исходники темы: `resources/css/filament/admin/theme.css`.

После изменения темы или стилей пересоберите фронтенд:

```bash
npm run build
```

## Тесты

```bash
php artisan test
# или
composer test
```

Покрыты:

- целостность внешних ключей;
- уникальность инвентарных и серийных номеров;
- ограничения остатков;
- списание, корректировка и возврат расходников;
- создание обслуживания с расходниками;
- откат при нехватке остатка;
- импорт всех сущностей и разрешение связей;
- экспорт CSV-колонок и связанных данных;
- создание и обновление администратора через `app:create-admin`;
- идемпотентность демо-сидера и защита от запуска демо-данных в production.

Сейчас в проекте 51 тест.

Форматирование кода:

```bash
vendor/bin/pint
```

## Структура проекта

```text
app/
├── Console/Commands/CreateAdminCommand.php  # создание администратора
├── Filament/
│   ├── Exports/                     # экспортёры CSV
│   ├── Imports/                     # импортёры CSV
│   ├── Pages/Dashboard.php          # страница «Обзор»
│   ├── Resources/                   # CRUD-ресурсы Filament
│   └── Widgets/                     # статистика и график
├── Models/                          # Eloquent-модели и pivot ServiceSupply
└── Providers/
    ├── AppServiceProvider.php
    └── Filament/AdminPanelProvider.php

database/
├── factories/                       # фабрики демо-данных
├── migrations/                      # схема БД
└── seeders/                         # DatabaseSeeder и DemoDataSeeder

deploy/
├── docker/                          # entrypoint, Caddy, PHP, init-скрипт
├── caddy/                           # Caddy для нативного запуска
├── systemd/                         # systemd-юниты и инструкция
├── backup.sh                        # резервная копия SQLite + .env
└── deploy.sh                        # деплой нативной установки

lang/ru/                             # русские переводы Laravel
resources/css/filament/admin/        # кастомная тема Filament
public/images/                       # логотип и favicon
tests/Feature/                       # feature-тесты
routes/web.php                       # редирект / -> /admin
Dockerfile                           # multi-stage сборка app и web
compose.yaml                         # app, worker, web, backup
package-lock.json                    # зафиксированные версии npm-зависимостей
```

## Запуск через Docker (рекомендуется для развёртывания)

Для VM или сервера в локальной сети удобнее Docker Compose: не нужно отдельно устанавливать PHP, Composer, Node, Caddy и настраивать systemd.

Требования: Docker Engine с плагином Compose v2 и свободный порт (по умолчанию `80`).

```bash
git clone <URL-репозитория> EquipmentTracker
cd EquipmentTracker

# Создаёт .env.docker из .env.docker.example и генерирует APP_KEY
./deploy/docker/init.sh

# При необходимости поправьте APP_URL и APP_PORT в .env.docker
# (для VM в LAN обычно APP_URL=http://192.168.1.50, APP_PORT=80)
./deploy/docker/compose.sh up -d --build

# Создайте администратора
./deploy/docker/compose.sh exec app php artisan app:create-admin admin@example.com --name="Администратор"
```

`deploy/docker/compose.sh` — обёртка над `docker compose --env-file .env.docker`, чтобы Docker не конфликтовал с локальным `.env` для разработки.

После запуска приложение доступно по адресу из `APP_URL` (по умолчанию `http://localhost`). При первом старте контейнер `app` сам применяет миграции и собирает кеши. После изменения `.env.docker` пересоздайте контейнеры, чтобы применить новые переменные: `./deploy/docker/compose.sh up -d --force-recreate`.

Состав сервисов:

| Сервис | Назначение |
|---|---|
| `app` | PHP-FPM: миграции, кеши, выполнение приложения |
| `web` | Caddy: статика и проксирование PHP в `app` |
| `worker` | Очередь для импорта/экспорта CSV |
| `backup` | Ежедневный снимок SQLite и `.env.docker` в том `backup_data` |

Данные хранятся в именованных томах: `db_data` (SQLite), `storage_data`, `bootstrap_cache` и `backup_data` (резервные копии). Файл `.env.docker` с `APP_KEY` остаётся на хосте — не удаляйте его и не используйте `./deploy/docker/compose.sh down -v` на рабочем сервере, иначе тома с базой и бэкапами будут удалены.

Логи Laravel ротируются ежедневно и хранятся 14 дней (`LOG_STACK=daily`, `LOG_DAILY_DAYS=14`). Логи Docker-контейнеров ограничены: не более 3 файлов по 10 МБ на сервис.

Полезные команды:

```bash
./deploy/docker/compose.sh ps                      # статус сервисов
./deploy/docker/compose.sh logs -f app web         # логи
./deploy/docker/compose.sh restart app worker web  # перезапуск
./deploy/docker/compose.sh up -d --build           # обновление после git pull
./deploy/docker/compose.sh exec backup bash /var/www/html/deploy/backup.sh  # бэкап вручную
./deploy/docker/compose.sh cp backup:/var/backups/equipment-tracker ./backups  # забрать копии на хост
```

Восстановление базы из копии:

```bash
./deploy/docker/compose.sh stop app worker web backup
./deploy/docker/compose.sh run --rm --no-deps --entrypoint bash backup -c \
  'install -m 660 -o www-data -g www-data /var/backups/equipment-tracker/database-ГГГГММДД-ЧЧММСС.sqlite /var/lib/equipment-tracker/database.sqlite'
./deploy/docker/compose.sh up -d
```

Для HTTPS поставьте перед контейнерами reverse-proxy с TLS (или отдельный Caddy/Nginx) и включите в `.env.docker` `SESSION_SECURE_COOKIE=true`, сохранив `TRUSTED_PROXIES=*` (или укажите IP прокси). Для доступа только из локальной сети ограничьте порт через `ufw`.

## Запуск на VM (Debian 13) без Docker

Приложение рассчитано на одну виртуальную машину и доступ только из локальной сети. Код, данные и бэкапы разнесены по каталогам:

- `/var/www/equipment-tracker` — код;
- `/var/lib/equipment-tracker` — SQLite;
- `/etc/equipment-tracker` — `.env` с `APP_KEY`;
- `/var/backups/equipment-tracker` — резервные копии.

Нативная схема — Caddy + php-fpm (`deploy/caddy/Caddyfile`) или `artisan serve` под systemd. Подробная инструкция: [`deploy/systemd/README.md`](deploy/systemd/README.md).

Обновление после первичной настройки:

```bash
./deploy/deploy.sh
```

Резервные копии делает ежедневный таймер `equipment-tracker-backup.timer`.

## Полезные команды

```bash
composer run dev             # сервер + очередь + логи + Vite
php artisan serve            # только Laravel-сервер
php artisan queue:work       # воркер очереди для импорта/экспорта
php artisan app:create-admin admin@example.com  # администратор (пароль запросится)
npm run dev                  # только Vite
npm run build                # production-сборка фронтенда
php artisan migrate          # применить миграции
php artisan db:seed          # демо-данные (не выполняются в production)
php artisan migrate:fresh --seed  # пересоздать БД с демо-данными (не для production!)
php artisan test             # тесты
vendor/bin/pint              # форматирование PHP
```

## Ограничения

- Нет ролей и разграничения прав: любой авторизованный пользователь имеет полный доступ к панели.
- Нет журнала движений склада: хранится текущий остаток и количество, использованное в обслуживаниях.
- Импорт обслуживаний не списывает расходники со склада — для списания используйте создание/редактирование обслуживания в интерфейсе.
- Панель одна; отдельного API или клиентского приложения нет.

## Возможные направления развития

- Роли и политики доступа.
- Журнал движений склада (приход, списание, возврат).
- Статусы оборудования: на складе, выдано, в ремонте, списано.
- Уведомления о низком остатке расходников.
- Импорт обслуживаний с расходниками.
- Журнал действий пользователей (аудит).
