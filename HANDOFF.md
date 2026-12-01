# Handoff: EquipmentTracker

Дата: 1 декабря 2026  
Последний коммит на момент передачи: `70759c3 Add deploy script`

## Что это

Внутренняя система учёта ИТ-оборудования на **Laravel 13 + Filament 4**. Русский интерфейс, собственная тема, SQLite. Рассчитана на одного пользователя, запуск локально или на Debian VM через systemd.

## Текущее состояние

- Рабочее дерево на момент подготовки handoff было чистым.
- **46 тестов проходят**, Pint чистый.
- Реализовано:
  - оборудование, сотрудники, локации, типы оборудования, расходники, обслуживания;
  - автоматическое списание расходников при обслуживании;
  - возврат остатков при отвязке/удалении обслуживания;
  - импорт/экспорт CSV;
  - фильтры по всем основным сущностям;
  - русская тема, дашборд, светлая/тёмная темы;
  - systemd-юниты для Debian 13.

## Стек

| Компонент | Версия |
|---|---|
| PHP | 8.3+ |
| Laravel | 13.x |
| Filament | 4.x |
| БД | SQLite |
| Frontend | Vite, Tailwind CSS 4 |
| Тесты | PHPUnit |
| Форматирование | Pint |

## Запуск в разработке

```bash
composer run dev
```

Поднимает `artisan serve`, очередь, логи и Vite.

Или вручную:

```bash
php artisan serve
php artisan queue:work
npm run dev
```

Админка: `http://localhost:8000/admin`  
Dev-доступ: `test@example.com` / `password`

Импорт/экспорт в dev используют очередь `database`, поэтому нужен воркер — `composer run dev` его запускает.

## Запуск на VM (Debian 13)

Подробно: `deploy/systemd/README.md`.

Коротко:

```bash
sudo cp deploy/systemd/equipment-tracker.service /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now equipment-tracker
```

Сервис запускает `php artisan serve` на `0.0.0.0:8000` от `www-data` и стартует при загрузке VM.

Для одного пользователя в `.env` рекомендуется:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=http://<IP-VM>:8000
QUEUE_CONNECTION=sync
```

Тогда отдельный воркер не нужен. Если вернуть `QUEUE_CONNECTION=database`, установите `equipment-tracker-worker.service`.

На VM обязательно:

```bash
composer install --no-dev --optimize-autoloader
npm install && npm run build
php artisan migrate --force
php artisan optimize
php artisan filament:optimize
```

`public/build` и `vendor` в git не входят.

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
app/Models/ServiceSupply.php                 # складская логика
app/Filament/Resources/                     # CRUD-ресурсы
app/Filament/Exports/                       # экспорт CSV
app/Filament/Imports/                       # импорт CSV
app/Filament/Widgets/                       # дашборд
app/Providers/Filament/AdminPanelProvider.php
resources/css/filament/admin/theme.css      # тема
deploy/systemd/                             # systemd + инструкция
database/migrations|seeders|factories
tests/Feature/
README.md
```

## Важные нюансы

- **Не перезаписывайте** `database/database.sqlite`, `.env` и `storage/` при обновлении.
- `APP_KEY` должен оставаться неизменным. Смена ключа ломает сессии и Livewire-снапшоты.
- `CorruptComponentPayloadException` обычно означает старую вкладку от другого экземпляра приложения с другим `APP_KEY`; помогает закрыть вкладку/почистить cookies.
- `php artisan migrate:fresh --seed` **удаляет все данные** и заливает демо-данные. Для production не использовать.
- Демо-сидер не идемпотентен.
- `artisan serve` подходит для одного пользователя в локальной сети, но не для публичного интернета. Для внешнего доступа позже — Nginx/Caddy + HTTPS.

## Ограничения

- Нет ролей и политик: любой авторизованный пользователь имеет полный доступ.
- Нет журнала движений склада (только текущий остаток и расход по обслуживаниям).
- Импорт обслуживаний не списывает расходники — только создаёт записи.
- Нет API и пользовательского управления кроме стандартного профиля.
- Одна панель, один контур.

## Разумные следующие шаги

1. Роли и политики доступа.
2. Журнал движений склада: приход/списание/возврат.
3. Импорт обслуживаний с расходниками или явное ограничение только UI.
4. Резервное копирование БД по расписанию.
5. При публичном доступе — Nginx + HTTPS.
