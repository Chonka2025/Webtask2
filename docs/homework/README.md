# Домашние задания: запуск и демонстрация

Один файл-шпаргалка для проверки всех заданий курса: что запустить, что открыть
и что должно получиться. Разделы идут в том же порядке, в котором задания
выполнялись; каждый можно показывать отдельно.

Всё описано для репозитория `Webtask2` (папка `local_zoo_for_vyatgu`).
Команды выполняются из корня репозитория, если не сказано иное.

## Содержание

- [0. Подготовка и быстрый старт](#0-подготовка-и-быстрый-старт)
- [1. Инфраструктура на Docker Compose](#1-инфраструктура-на-docker-compose)
- [2. Конфигурация с шифрованием секретов](#2-конфигурация-с-шифрованием-секретов)
- [3. Схема БД миграциями: 4 таблицы](#3-схема-бд-миграциями-4-таблицы)
- [4. Статическая страница «Секундомер»](#4-статическая-страница-секундомер)
- [5. Мониторинг инфраструктуры](#5-мониторинг-инфраструктуры)
- [6. Метрики приложения и демо-ошибки](#6-метрики-приложения-и-демо-ошибки)
- [7. Дашборд, алерты и runbook'и](#7-дашборд-алерты-и-runbookи)
- [8. Роутер, контроллер и модуль досок](#8-роутер-контроллер-и-модуль-досок)
- [9. Сессии в PostgreSQL](#9-сессии-в-postgresql)
- [10. Консоль и планировщик](#10-консоль-и-планировщик)
- [11. Валидируемые запросы и модели ответа](#11-валидируемые-запросы-и-модели-ответа)
- [12. Регистрация и авторизация](#12-регистрация-и-авторизация)
- [13. JSON API досок и колонок](#13-json-api-досок-и-колонок)
- [14. JSON API пользователя](#14-json-api-пользователя)
- [15. JSON API карточек](#15-json-api-карточек)
- [16. SPA: доски, колонки и карточки](#16-spa-доски-колонки-и-карточки)
- [17. Фронтенд стартера: формы входа и регистрации](#17-фронтенд-стартера-формы-входа-и-регистрации)
- [18. Остановка и очистка](#18-остановка-и-очистка)
- [19. Типичные проблемы](#19-типичные-проблемы)

---

## 0. Подготовка и быстрый старт

### Что нужно

- Docker Engine или Docker Desktop с Compose v2 — проверить:
  `docker compose version`.
- `make` — необязательно: в файле для каждой команды есть прямой аналог
  `docker compose ...`. На Windows без `make` используйте PowerShell-варианты
  или Git Bash / WSL.
- Node.js 20+ и npm — для SPA основного проекта и для стартера
  (разделы 16 и 17).
- Свободные порты:

| Что | Порт на хосте |
|---|---|
| Основное приложение (nginx) | `8080` |
| PostgreSQL основного проекта | `5433` |
| Стартер: приложение | `8090` |
| Стартер: PostgreSQL | `5434` |
| Grafana | `3000` |
| Prometheus | `9090` |
| Alertmanager | `9093` |
| Mailpit | `8025` |

Порты задаются в `.env` (`NGINX_PORT`, `POSTGRES_PORT`, ...). В этом репозитории
`.env` уже создан и настроен на `8080` / `5433`.

### Запуск основного проекта

Через `make`:

```bash
make init       # создаст .env, если его ещё нет
make up         # соберёт образы (при первом запуске) и поднимет контейнеры
make composer   # composer install внутри php-контейнера
make migrate    # применит миграции
```

То же самое без `make` (PowerShell):

```powershell
docker compose up -d
docker compose exec -u www-data php composer install
docker compose exec -u www-data php php database/migrate.php
```

Проверка:

```powershell
docker compose ps
curl.exe -sS http://127.0.0.1:8080/health.php
```

Ожидаемо:

- `nginx`, `php`, `postgres` — `Up ... (healthy)`;
- `scheduler` может показывать `unhealthy` — это нормально: у него нет
  php-fpm, который проверяет healthcheck образа, но задачи он выполняет
  (см. раздел 10);
- health-check отвечает
  `{"status":"ok","checks":{"php":"ok","database":"ok"}}`.

Приложение: <http://127.0.0.1:8080/>.

---

## 1. Инфраструктура на Docker Compose

**Что сделано.** Три сервиса приложения (`nginx`, `php-fpm`, `postgres`) и
отдельный `scheduler` описаны в `compose.yaml`; образы собираются локально из
`docker/nginx/Dockerfile`, `docker/php/Dockerfile`, `docker/postgres/Dockerfile`.
Код приложения смонтирован в контейнеры volume'ом, поэтому правки PHP видны без
пересборки. У сервисов есть healthcheck'и и зависимости `depends_on:
condition: service_healthy`.

**Что показать.**

```powershell
docker compose ps
docker compose config --services
docker compose images
curl.exe -sS -o NUL -w "HTTP %{http_code}`n" http://127.0.0.1:8080/nginx-health
```

- список сервисов: `nginx`, `php`, `scheduler`, `postgres`;
- nginx-health отвечает `200`;
- приложение доступно на `127.0.0.1:8080`, PostgreSQL — на `127.0.0.1:5433`;
- `docker compose logs php` показывает запуск php-fpm без ошибок.

**Файлы:** `compose.yaml`, `docker/nginx/`, `docker/php/`, `docker/postgres/`,
`Makefile`.

---

## 2. Конфигурация с шифрованием секретов

**Что сделано.** Настройки окружения лежат в `app/config/dev.php` и
`app/config/prod.php` (выбираются переменной `APP_ENV`). Значения с префиксом
`enc:` хранятся зашифрованными и прозрачно расшифровываются `App\Config\Config`
ключом `APP_CIPHER_KEY` из `.env`. Шифрование — AES-256-GCM
(`app/src/Crypto/Encrypter.php`). Утилита `app/bin/cipher.php` шифрует и
расшифровывает строки вручную.

**Что показать.**

В `app/config/dev.php` есть:

```php
'secrets' => [
    'api_key' => 'enc:vjZPlw7Y9CxHXIG7Burbtu8wWhhgnWPZqTYTXu7GIsVYrYYn1uxqEwPTZwnjOXhQ',
],
```

В `app/config/dev.php` есть не только `secrets.api_key`, но и доступы к БД:

```php
'db' => [
    'host'     => 'enc:...',
    'port'     => 'enc:...',
    'name'     => 'enc:...',
    'username' => 'enc:...',
    'password' => 'enc:...',
],
```

`App\Bootstrap::db()` читает их через `Config::get('db.*')`, поэтому открытых
логина и пароля в конфиге нет. Переменные `DB_*` остались запасным вариантом
для production-деплоя; в `dev` они не используются.

Шифруем строку и расшифровываем её обратно:

```powershell
docker compose exec php php bin/cipher.php encrypt "demo-secret"
docker compose exec php php bin/cipher.php decrypt "<вставьте вывод предыдущей команды>"
```

Читаем секрет через приложение — `Config` сам снимает `enc:`:

```powershell
docker compose exec php php -r "require 'vendor/autoload.php'; echo App\Config\Config::get('secrets.api_key'), PHP_EOL;"
```

Ожидаемый вывод: `dev-api-key-12345`.

**Важно:** если поменять `APP_CIPHER_KEY` в `.env`, старые значения `enc:...`
перестанут расшифровываться — их нужно зашифровать заново.

**Файлы:** `app/config/`, `app/src/Config/Config.php`,
`app/src/Crypto/Encrypter.php`, `app/bin/cipher.php`.

---

## 3. Схема БД миграциями: 4 таблицы

**Что сделано.** Мигратор `app/database/migrate.php` применяет файлы из
`app/database/migrations/` и ведёт историю в таблице `migrations`. Этим заданием
созданы четыре таблицы: `users`, `boards`, `board_columns`, `cards`
(+ `demo` и `migrations` существовали/создаются мигратором, `sessions`
добавлена отдельным заданием — см. раздел 9).

**Что показать.**

```powershell
docker compose exec -u www-data php php database/migrate.php
```

Ожидаемый вывод:

```
Выполнено миграций: 6
  - 2026_10_12_000001_add_updated_at_to_demo_table
  - 2026_10_12_000002_create_users_table
  - 2026_10_12_000003_create_boards_table
  - 2026_10_12_000004_create_board_columns_table
  - 2026_10_12_000005_create_cards_table
  - 2026_11_23_000001_create_sessions_table
```

Смотрим схему:

```powershell
docker compose exec -T postgres psql -U app -d app -c "\dt"
docker compose exec -T postgres psql -U app -d app -c "\d boards"
docker compose exec -T postgres psql -U app -d app -c "\d board_columns"
docker compose exec -T postgres psql -U app -d app -c "\d cards"
```

Ожидаемо: таблицы `users`, `boards`, `board_columns`, `cards`, а также `demo`,
`migrations`, `sessions`. Связи:

- `boards.owner_user_id → users.user_id`;
- `board_columns.board_id → boards.board_id`;
- `cards.board_id → boards.board_id`;
- `cards.column_id → board_columns.column_id`.

**Файлы:** `app/database/migrate.php`,
`app/database/migrations/2026_10_12_*.php`.

---

## 4. Статическая страница «Секундомер»

**Что сделано.** Отдельная статическая страница без сервера и без PHP:
`static/index.html` + `static/style.css` + `static/script.js`. Кнопки
«Старт», «Пауза», «Сброс», счётчик `MM:SS.cc`.

**Что показать.**

1. Открыть `static/index.html` в браузере (двойной клик или
   `start static/index.html` в PowerShell).
2. Нажать «Старт» — идёт отсчёт с сотыми.
3. Нажать «Пауза» — отсчёт останавливается, «Старт» продолжает с того же места.
4. Нажать «Сброс» — время возвращается к `00:00.00`.

Страница не связана с Docker-стеком: это самостоятельное задание по
HTML/CSS/JS.

---

## 5. Мониторинг инфраструктуры

**Что сделано.** Отдельный compose-файл `compose.monitoring.yaml` поднимает
Prometheus, Grafana, Alertmanager, Mailpit, nginx-exporter, php-fpm-exporter,
postgres-exporter и blackbox-exporter. Базовый `make up` остаётся лёгким:
мониторинг включается только вторым файлом.

**Первый запуск** (образы скачиваются, это может занять время):

```powershell
docker compose -f compose.yaml -f compose.monitoring.yaml up -d
```

Или через `make`:

```bash
make mon-up
```

Если том `pgdata` был создан раньше, чем появился мониторинг, пользователя
экспортёра и `pg_stat_statements` нужно добавить вручную:

```powershell
docker compose restart postgres
docker compose up -d --wait postgres
docker compose exec -T postgres sh /docker-entrypoint-initdb.d/02-monitoring.sh
```

Или просто `make pg-monitoring`.

Проверка конфигов:

```bash
make mon-check
```

**Что открыть.**

| Что | Адрес | Что смотреть |
|---|---|---|
| Grafana | <http://127.0.0.1:3000> | логин `admin` / `admin`, дашборд «Обзор сервиса» |
| Prometheus | <http://127.0.0.1:9090> | `/targets`, `/alerts`, `/graph` |
| Alertmanager | <http://127.0.0.1:9093> | статус и подавления алертов |
| Mailpit | <http://127.0.0.1:8025> | письма от Alertmanager |

В Prometheus → **Status → Targets** все цели должны быть `UP`
(`nginx`, `php-fpm`, `postgres`, `blackbox`, сам Prometheus).

Остановить мониторинг, оставив приложение работать:

```bash
make mon-down
```

---

## 6. Метрики приложения и демо-ошибки

**Что сделано.** `app/src/Metrics.php` и
`app/instrumentation/prepend.php` (через `auto_prepend_file`) собирают
RED-метрики всех запросов: `http_requests_total`,
`http_request_duration_seconds`. Бизнес-метрики:
`app_boards_created_total`, `app_board_create_attempts_total`,
`app_notes_created_total`, `app_errors_total{operation,error_type}`.
Без мониторинга `Metrics` — no-op, приложение работает как обычно.

**Что показать.**

`/metrics.php` снаружи отдаёт `404` — это сделано намеренно, метрики забирает
Prometheus через внутренний порт `:8081`, который не публикуется на хост:

```powershell
curl.exe -sS -o NUL -w "HTTP %{http_code}`n" http://127.0.0.1:8080/metrics.php
```

Ожидаемо: `HTTP 404`.

Демо-эндпоинты:

| Адрес | Что делает |
|---|---|
| `/demo/error.php` | отвечает `500` — для алерта `HighErrorRate` |
| `/demo/slow.php?seconds=2` | медленный запрос (`pg_sleep`) — для latency |
| `/demo/cpu.php?ms=300` | нагрузка на CPU — для php-fpm |
| `/demo/write-fail.php` | «проглоченная» ошибка записи доски: HTTP `200`, но запись не прошла |

Проверка «проглоченной» ошибки:

```powershell
make demo-write-fail
```

или:

```powershell
1..3 | ForEach-Object { curl.exe -sS http://127.0.0.1:8080/demo/write-fail.php; "" }
```

Ответ содержит `"write_ok":false` и `"http_status":200` — именно этот разрыв
и закрывает метрика `app_errors_total`. Смотреть в Prometheus:

```promql
increase(app_errors_total[10m])
```

и на дашборде Grafana в панели «Ошибки приложения».

**Файлы:** `app/src/Metrics.php`, `app/instrumentation/prepend.php`,
`app/legacy/demo/`, `compose.monitoring.yaml`.

---

## 7. Дашборд, алерты и runbook'и

**Что сделано.**

- Дашборд `docker/grafana/dashboards/service/service-overview.json` —
  доступность, RED-метрики, php-fpm, PostgreSQL, доски и «проглоченные» ошибки.
- Правила `docker/prometheus/rules/alerts.yml`:

| Алерт | Условие (кратко) | Severity |
|---|---|---|
| `TargetDown` | `up == 0` | warning |
| `HealthCheckFailing` | `probe_success == 0` | critical |
| `HighErrorRate` | доля 5xx > 5% при трафике > 0.2 RPS | critical |
| `HighLatencyP95` | p95 по route > 1 c | warning |
| `PhpFpmPoolSaturated` | очередь php-fpm или упор в `max_children` | warning |
| `PostgresDown` | `pg_up == 0` | critical |
| `PostgresTooManyConnections` | > 80% `max_connections` | warning |
| `BoardWriteErrors` | рост `app_errors_total{operation=~"board_.*"}` | critical |
| `BoardsNotCreated` | попытки создать доску есть, созданных нет | warning |

- Письма уходят в Mailpit; маршруты — `docker/alertmanager/`.
- На каждый алерт есть runbook в `docs/runbooks/`.

**Что показать.**

1. Grafana → дашборд «Обзор сервиса»: графики запросов, ошибок, latency,
   php-fpm, PostgreSQL, панель досок.
2. Prometheus → **Alerts**: список правил; часть в состоянии `inactive`.
3. Искусственно зажечь алерт:

   ```powershell
   # в отдельном окне на 3–4 минуты: 5xx и немного нормального трафика
   while ($true) {
     curl.exe -sS -o NUL http://127.0.0.1:8080/demo/error.php
     curl.exe -sS -o NUL http://127.0.0.1:8080/health.php
     Start-Sleep -Milliseconds 300
   }
   ```

   Через ~2–3 минуты в Prometheus → **Alerts** появится `HighErrorRate`
   (`pending` → `firing`), в Alertmanager — активный алерт, в Mailpit — письмо.

4. `make demo-write-fail` → через ~1 минуту `BoardWriteErrors` и письмо;
   при повторных попытках — `BoardsNotCreated`.

5. Открыть соответствующий runbook в `docs/runbooks/`, например
   `docs/runbooks/HighErrorRate.md`, и показать, что делать по алерту.

Остановить демо-нагрузку: `Ctrl+C` в окне с циклом.

---

## 8. Роутер, контроллер и модуль досок

**Что сделано.** Единая точка входа `app/public/index.php`; маршруты —
`app/routes.php`; разбор путей — `app/src/Http/Router.php`; общая база
контроллеров — `app/src/Http/Controller.php`. Модуль досок переведён с
отдельного скрипта на контроллер `BoardController` и шаблоны
`app/views/boards/`, при этом старый адрес `/boards.php` продолжает работать.

**Что показать.**

| Метод | Адрес | Действие |
|---|---|---|
| GET | `/boards` | список досок и форма создания |
| GET | `/boards/{id}/edit` | форма редактирования |
| POST | `/boards` | создать доску |
| POST | `/boards/{id}` | изменить доску |
| POST | `/boards/{id}/delete` | удалить доску |
| GET/POST | `/boards.php` | старый адрес, действие в поле `action` |

1. Открыть <http://127.0.0.1:8080/boards>.
2. Создать доску: название, владелец, галочка «публичная» → редирект и флеш
   «Доска создана».
3. Нажать «Изменить», поменять название → «Доска обновлена».
4. Удалить доску → «Доска удалена».
5. Открыть `/boards.php` — тот же интерфейс по старому адресу.
6. Проверить ошибки роутера:

   ```powershell
   curl.exe -sS -o NUL -w "unknown: HTTP %{http_code}`n" http://127.0.0.1:8080/no-such-page
   curl.exe -sS -o NUL -w "wrong method: HTTP %{http_code}`n" http://127.0.0.1:8080/boards/1/delete
   ```

   Ожидаемо: `404` для неизвестного адреса и `405` для GET на маршруте,
   который принимает только POST.

**Важно:** HTML-страница `/boards` исторически открыта без авторизации —
это демонстрационный CRUD из этого задания. Авторизация обязательна для JSON
API из задания 13.

**Файлы:** `app/routes.php`, `app/public/index.php`, `app/src/Http/Router.php`,
`app/src/Http/Controller.php`, `app/src/Http/Controllers/BoardController.php`,
`app/views/boards/`.

---

## 9. Сессии в PostgreSQL

**Что сделано.** Сессии хранятся не в файлах, а в таблице `sessions`
(`app/src/Session/`): обработчик реализует `SessionHandlerInterface` и
`SessionUpdateTimestampHandlerInterface`, параллельные запросы с одной cookie
сериализуются через `pg_advisory_lock`. Включены `session.use_strict_mode`,
cookie `HttpOnly` + `SameSite=Lax`. Просроченные сессии удаляет команда
`sessions:gc` по расписанию.

**Что показать.**

1. Войти (если пользователя нет — сначала зарегистрироваться, см. раздел 12):

   ```powershell
   $BASE = 'http://127.0.0.1:8080'
   $JAR  = 'D:\Temp\fjodo\opencode\sessions-cookies.txt'
   Remove-Item $JAR -ErrorAction SilentlyContinue

   curl.exe -sS -c $JAR -b $JAR -o NUL -w "HTTP %{http_code}`n" `
     --data-urlencode "email=student@example.com" `
     --data-urlencode "password=student123" `
     "$BASE/login"
   ```

   Ожидаемо: `302` на `/boards`.

2. В PostgreSQL появилась строка с `user_id`:

   ```powershell
   docker compose exec -T postgres psql -U app -d app -c "select id, user_id, last_activity from sessions order by last_activity desc limit 5;"
   ```

3. Перезапустить php-контейнер и убедиться, что сессия жива:

   ```powershell
   docker compose restart php
   curl.exe -sS -b $JAR -o NUL -w "after restart: HTTP %{http_code}`n" "$BASE/api/boards"
   ```

   Ожидаемо: `200` — сессия пережила пересоздание контейнера, потому что лежит
   в БД, а не в файлах контейнера.

4. Выйти и показать, что строка сессии удалена:

   ```powershell
   curl.exe -sS -c $JAR -b $JAR -o NUL -w "logout: HTTP %{http_code}`n" -X POST "$BASE/logout"
   curl.exe -sS -b $JAR -o NUL -w "after logout: HTTP %{http_code}`n" "$BASE/api/boards"
   ```

   Ожидаемо: `302`, затем `401`.

5. Очистка просроченных сессий:

   ```powershell
   docker compose exec -u www-data php php bin/console sessions:gc
   ```

**Файлы:** `app/src/Session/`, `app/src/Auth/Auth.php`,
`app/database/migrations/2026_11_23_000001_create_sessions_table.php`.

---

## 10. Консоль и планировщик

**Что сделано.** `app/bin/console` — единая консольная точка входа. Сервис
`scheduler` в `compose.yaml` раз в минуту запускает `schedule:run`; тот по
интервалам выполняет `sessions:gc`, `logs:prune`, `demo:cleanup`. Наложение
запусков исключает `pg_try_advisory_lock`, состояние хранится в
`app/storage/cache/schedule.json`.

**Что показать.**

Список команд:

```powershell
docker compose exec -u www-data php php bin/console list
```

Ожидаемо:

```
sessions:gc     Удалить сессии, не менявшиеся дольше session.lifetime
logs:prune      Ротировать app.log по размеру и удалить старые логи
demo:cleanup    Удалить записи demo старше N дней (по умолчанию 30)
user:password   Задать пароль пользователю по email
schedule:run    Выполнить задачи, время которых пришло
```

Один запуск планировщика и его логи:

```powershell
docker compose exec -u www-data php php bin/console schedule:run
docker compose logs --tail 20 scheduler
```

Ожидаемо: в логах видны строки «Нет задач, время которых пришло» или названия
выполненных задач; контейнер тикает раз в минуту.

Смена пароля существующему пользователю:

```powershell
docker compose exec -u www-data php php bin/console user:password student@example.com student123
```

`make`-аналоги: `make console ARGS="list"`, `make cron-run`, `make cron-logs`.

**Файлы:** `app/bin/console`, `app/src/Console/`, `compose.yaml` (сервис
`scheduler`).

---

## 11. Валидируемые запросы и модели ответа

**Что сделано.** Параметры форм проверяются классом
`app/src/Http/Validation/Validator.php` по правилам из
`app/src/Http/Requests/*Request.php` (`required`, `string`, `email`, `min`,
`max`, `confirmed`, `unique`). Результат бизнес-логики возвращается моделью из
`app/src/Http/Responses/` (`SuccessResponse` / `ErrorResponse`), а контроллер
только превращает её в HTML-ответ: успех — редирект с флешем, ошибка — та же
форма со статусом `422`, ошибками по полям и сохранёнными значениями.

**Что показать.**

Невалидная регистрация — пустое имя, плохой email, короткий пароль и
несовпадение подтверждения:

```powershell
curl.exe -sS -o NUL -w "HTTP %{http_code}`n" `
  --data-urlencode "name=" `
  --data-urlencode "email=bad" `
  --data-urlencode "password=123" `
  --data-urlencode "password_confirmation=456" `
  http://127.0.0.1:8080/register
```

Ожидаемо: `HTTP 422`; в браузере на `/register` — сообщения у полей, введённые
значения не потеряны.

Неверный вход:

```powershell
curl.exe -sS -o NUL -w "HTTP %{http_code}`n" `
  --data-urlencode "email=student@example.com" `
  --data-urlencode "password=wrong-password" `
  http://127.0.0.1:8080/login
```

Ожидаемо: `422` и общее сообщение «Неверный email или пароль» (без подсказки,
существует ли пользователь).

Валидные данные дают `302` на `/boards` и флеш-сообщение.

**Файлы:** `app/src/Http/Validation/`, `app/src/Http/Requests/`,
`app/src/Http/Responses/`, `app/views/auth/`.

---

## 12. Регистрация и авторизация

**Что сделано.** Регистрация (`/register`) и вход (`/login`) работают через
валидируемые запросы; после регистрации пользователь сразу авторизован.
Пароли хранятся как `password_hash()`, в сессии лежит `user_id`, при входе
идентификатор сессии перегенерируется, при выходе сессия и cookie удаляются.
Выход — только `POST /logout` (ссылка GET недостаточна, чтобы завершить
сессию).

**Что показать.**

Если в БД уже есть тестовый пользователь `student@example.com` / `student123`
(в текущем окружении он есть), можно использовать его. Иначе зарегистрируйте
нового:

```powershell
$BASE = 'http://127.0.0.1:8080'
$JAR  = 'D:\Temp\fjodo\opencode\auth-cookies.txt'
$email = "demo-$([guid]::NewGuid().ToString('N').Substring(0,8))@example.com"
Remove-Item $JAR -ErrorAction SilentlyContinue

# регистрация: сразу логин + редирект на /boards
curl.exe -sS -c $JAR -b $JAR -o NUL -w "register: HTTP %{http_code} -> %{redirect_url}`n" `
  --data-urlencode "name=Demo User" `
  --data-urlencode "email=$email" `
  --data-urlencode "password=password123" `
  --data-urlencode "password_confirmation=password123" `
  "$BASE/register"

# пользователь появился, пароль — хеш
docker compose exec -T postgres psql -U app -d app -c "select user_id, email, left(password_hash, 7) as hash_prefix from users where email='$email';"

# выход
curl.exe -sS -c $JAR -b $JAR -o NUL -w "logout: HTTP %{http_code}`n" -X POST "$BASE/logout"

# после выхода API снова требует авторизацию
curl.exe -sS -b $JAR -o NUL -w "api after logout: HTTP %{http_code}`n" "$BASE/api/boards"

# вход
curl.exe -sS -c $JAR -b $JAR -o NUL -w "login: HTTP %{http_code} -> %{redirect_url}`n" `
  --data-urlencode "email=$email" `
  --data-urlencode "password=password123" `
  "$BASE/login"

# уборка тестового пользователя
docker compose exec -T postgres psql -U app -d app -c "DELETE FROM sessions WHERE user_id IN (SELECT user_id FROM users WHERE email='$email'); DELETE FROM users WHERE email='$email';"
```

Ожидаемо: `302` / `422` в нужных местах, `401` после выхода, строка в `users`
с хешем вместо пароля.

В браузере: `/register` → после успеха главная с приветствием и флешем;
шапка → «Выйти» → `/login`; неверный пароль → `422` с сообщением.

**Файлы:** `app/src/Auth/Auth.php`, `app/src/Http/Requests/`,
`app/src/Http/Controllers/FrontendController.php`, `app/views/auth/`.

---

## 13. JSON API досок и колонок

**Что сделано.** Под `/api/` добавлен JSON API для досок и колонок. Все методы
требуют авторизованного пользователя (сессионная cookie). Ответы — конверт
`{is_successful, time, ...}`; ошибки — `401`, `403`, `404`, `422` в том же
конверте, с `error`, `errors` (`поле → сообщение`) и `parameter_errors`
(`поле → [сообщение]`).

**Доступ:**

- читать можно свои доски и публичные (`is_public = true`);
- создавать, менять и удалять — только владелец доски;
- чужая доска на запись → `403`, приватная на чтение → `404`.

**Колонки:** порядок хранится в `ordinal_position`. Перестановка — на соседнюю
позицию (`direction=left|right`), а не приём всей карты новых позиций. На краю
списка move — no-op.

**Эндпоинты:**

| Метод | Путь | Тело / параметры | Ответ |
|---|---|---|---|
| GET | `/api/boards` | — | `boards` |
| POST | `/api/boards` | `title`, `is_public?` | `board` |
| POST | `/api/boards/{id}` | `title`, `is_public?` | `board` |
| POST | `/api/boards/{id}/delete` | — | пусто |
| GET | `/api/boards/{board_id}/columns` | — | `board_columns` |
| POST | `/api/boards/{board_id}/columns` | `title`, `color?` | `board_column` |
| POST | `/api/boards/{board_id}/columns/{column_id}` | `title`, `color?` | `board_column` |
| POST | `/api/boards/{board_id}/columns/{column_id}/delete` | — | пусто |
| POST | `/api/boards/{board_id}/columns/{column_id}/move` | `direction`: `left` / `right` | `board_columns` |

Тело — `application/x-www-form-urlencoded` или JSON
(`Content-Type: application/json`).

### Демонстрация

Все команды ниже — PowerShell. Для bash те же вызовы, только переменные
задаются как `BASE=...`, `JAR=...`.

```powershell
$BASE = 'http://127.0.0.1:8080'
$JAR  = 'D:\Temp\fjodo\opencode\api-cookies.txt'
Remove-Item $JAR -ErrorAction SilentlyContinue
```

**1. Без авторизации — `401`:**

```powershell
curl.exe -sS -w "`nHTTP %{http_code}`n" "$BASE/api/boards"
```

```json
{"is_successful":false,"time":"...","error":"Требуется авторизация"}
```

**2. Вход и список досок:**

```powershell
curl.exe -sS -c $JAR -b $JAR -o NUL -w "login: HTTP %{http_code}`n" `
  --data-urlencode "email=student@example.com" `
  --data-urlencode "password=student123" `
  "$BASE/login"

curl.exe -sS -b $JAR -w "`nHTTP %{http_code}`n" "$BASE/api/boards"
```

Ожидаемо: `200` и массив `boards` — свои доски и публичные.

**3. Создать доску (приватную) и запомнить её id:**

```powershell
$created = curl.exe -sS -b $JAR `
  --data-urlencode "title=Демо-доска" `
  "$BASE/api/boards" | ConvertFrom-Json

$BOARD = $created.board.board_id
"BOARD=$BOARD"
```

Ожидаемо: `is_successful = true`, `board.board_id` — число; переменная
`$BOARD` задана. Без `is_public` доска приватная.

**4. Изменить доску и сделать её публичной:**

```powershell
$updated = curl.exe -sS -b $JAR `
  --data-urlencode "title=Демо-доска (обновлена)" `
  --data-urlencode "is_public=1" `
  "$BASE/api/boards/$BOARD" | ConvertFrom-Json

$updated.board | Format-Table board_id, title, is_public
```

Ожидаемо: `is_successful = true`, новое название, `is_public = True`.

**5. Создать три колонки и запомнить их id:**

```powershell
$columns = foreach ($title in @('Todo', 'Doing', 'Done')) {
  (curl.exe -sS -b $JAR `
    --data-urlencode "title=$title" `
    --data-urlencode "color=336699" `
    "$BASE/api/boards/$BOARD/columns" | ConvertFrom-Json).board_column
}

$columns | Format-Table column_id, ordinal_position, title
$C1, $C2, $C3 = $columns.column_id
```

Ожидаемо: три колонки с `ordinal_position` = `0`, `1`, `2`; в `$C1`, `$C2`,
`$C3` — их `column_id`.

**6. Список колонок:**

```powershell
curl.exe -sS -b $JAR "$BASE/api/boards/$BOARD/columns" |
  ConvertFrom-Json | Select-Object -ExpandProperty board_columns |
  Format-Table column_id, ordinal_position, title
```

Ожидаемо: `Todo`, `Doing`, `Done` в порядке `0, 1, 2`.

**7. Перестановка влево-вправо:**

```powershell
$moved = curl.exe -sS -b $JAR `
  --data-urlencode "direction=left" `
  "$BASE/api/boards/$BOARD/columns/$C2/move" | ConvertFrom-Json
$moved.board_columns | Format-Table column_id, ordinal_position, title

$moved = curl.exe -sS -b $JAR `
  --data-urlencode "direction=right" `
  "$BASE/api/boards/$BOARD/columns/$C2/move" | ConvertFrom-Json
$moved.board_columns | Format-Table column_id, ordinal_position, title
```

Ожидаемо: `200`, в ответе полный `board_columns`; после `left` вторая колонка
встала перед первой, после `right` — вернулась. Позиции всегда `0, 1, 2`.

**8. Изменить колонку:**

```powershell
$columnJson = curl.exe -sS -b $JAR `
  --data-urlencode "title=Finished" `
  --data-urlencode "color=ff0000" `
  "$BASE/api/boards/$BOARD/columns/$C3" | ConvertFrom-Json

$columnJson.board_column | Format-Table column_id, ordinal_position, title, color
```

Ожидаемо: `title = Finished`, `color = ff0000`.

**9. Удалить колонку — оставшиеся перенумеруются:**

```powershell
curl.exe -sS -b $JAR -o NUL -w "delete: HTTP %{http_code}`n" `
  -X POST "$BASE/api/boards/$BOARD/columns/$C2/delete"

curl.exe -sS -b $JAR "$BASE/api/boards/$BOARD/columns" |
  ConvertFrom-Json | Select-Object -ExpandProperty board_columns |
  Format-Table column_id, ordinal_position, title
```

Ожидаемо: `200`, затем две колонки с позициями `0` и `1` (дыр нет).

**10. Ошибки валидации — `422`:**

```powershell
# пустое название
curl.exe -sS -b $JAR -w "`nHTTP %{http_code}`n" --data-urlencode "title=" "$BASE/api/boards"

# плохой цвет
curl.exe -sS -b $JAR -w "`nHTTP %{http_code}`n" `
  --data-urlencode "title=Bad" --data-urlencode "color=xyz" `
  "$BASE/api/boards/$BOARD/columns"

# плохое направление
curl.exe -sS -b $JAR -w "`nHTTP %{http_code}`n" `
  --data-urlencode "direction=up" `
  "$BASE/api/boards/$BOARD/columns/$C3/move"
```

Ожидаемо: `422` и в теле `errors` / `parameter_errors` с сообщением по полю.

**11. Чужая доска и приватность:**

Создадим приватную доску первого пользователя и второго пользователя в
отдельной cookie-банке:

```powershell
$privateJson = curl.exe -sS -b $JAR `
  --data-urlencode "title=Приватная доска" `
  "$BASE/api/boards" | ConvertFrom-Json
$PRIVATE = $privateJson.board.board_id

$JAR2   = 'D:\Temp\fjodo\opencode\api-cookies2.txt'
$email2 = "second-$([guid]::NewGuid().ToString('N').Substring(0,8))@example.com"
Remove-Item $JAR2 -ErrorAction SilentlyContinue

curl.exe -sS -c $JAR2 -b $JAR2 -o NUL -w "register2: HTTP %{http_code}`n" `
  --data-urlencode "name=Second User" `
  --data-urlencode "email=$email2" `
  --data-urlencode "password=password123" `
  --data-urlencode "password_confirmation=password123" `
  "$BASE/register"
```

Теперь проверяем доступ второго пользователя:

```powershell
# публичную доску первого читать можно
curl.exe -sS -b $JAR2 -o NUL -w "read public: HTTP %{http_code}`n" `
  "$BASE/api/boards/$BOARD/columns"

# но менять нельзя
curl.exe -sS -b $JAR2 -w "`nHTTP %{http_code}`n" `
  --data-urlencode "title=Hacked" "$BASE/api/boards/$BOARD"

# приватная доска чужому не видна
curl.exe -sS -b $JAR2 -w "`nHTTP %{http_code}`n" `
  "$BASE/api/boards/$PRIVATE/columns"
```

Ожидаемо: `200` (колонки публичной доски), `403` («Нет доступа к доске»),
`404` («Доска не найдена»).

Уборка второго пользователя:

```powershell
docker compose exec -T postgres psql -U app -d app -c "DELETE FROM sessions WHERE user_id IN (SELECT user_id FROM users WHERE email='$email2'); DELETE FROM users WHERE email='$email2';"
```

**12. Неизвестный маршрут и неверный метод:**

```powershell
curl.exe -sS -w "`nHTTP %{http_code}`n" "$BASE/api/nope"
curl.exe -sS -w "`nHTTP %{http_code}`n" "$BASE/api/boards/1/delete"
```

Ожидаемо: `404` и `405` — оба в JSON, без HTML-страницы ошибки.

**13. Удалить доску — колонки и карточки удаляются каскадом:**

Добавим карточку в колонку `$C3` напрямую в БД (через API карточки не
создаются), затем удалим доску:

```powershell
docker compose exec -T postgres psql -U app -d app -c "insert into cards (board_id, column_id, sort_index, title, content, is_archived, created_datetime) values ($BOARD, $C3, 0, 'Card', 'x', false, now());"

curl.exe -sS -b $JAR -o NUL -w "delete board: HTTP %{http_code}`n" `
  -X POST "$BASE/api/boards/$BOARD/delete"

# вторая доска из шага 11 — тоже уберём
curl.exe -sS -b $JAR -o NUL -w "delete private: HTTP %{http_code}`n" `
  -X POST "$BASE/api/boards/$PRIVATE/delete"

docker compose exec -T postgres psql -U app -d app -c "select (select count(*) from boards where board_id in ($BOARD, $PRIVATE)) as boards, (select count(*) from board_columns where board_id in ($BOARD, $PRIVATE)) as columns, (select count(*) from cards where board_id in ($BOARD, $PRIVATE)) as cards;"
```

Ожидаемо: `200`, `200` и строка `boards | columns | cards` = `0 | 0 | 0`.

**Файлы:** `app/src/Http/Controllers/Api/BoardApiController.php`,
`app/src/Http/Controllers/Api/ApiController.php`,
`app/src/Http/ApiException.php`, `app/routes.php`,
`app/src/Http/Request.php` (разбор JSON-тела), `app/public/index.php`
(JSON-ответы на ошибки).

---

## 14. JSON API пользователя

**Что сделано.** В основном проекте появился JSON API пользователя с тем же
контрактом, что у стартера: `/api/frontend/*`. Он нужен SPA: клиент один раз
спрашивает «кто я?», входит, регистрируется и выходит. Сессия та же, что у
HTML-форм: cookie `PHPSESSID` и запись в таблице `sessions`.

**Эндпоинты:**

| Метод | Путь | Тело | Ответ |
|---|---|---|---|
| POST | `/api/frontend/register` | `name`, `email`, `password` | поля пользователя, `201` |
| POST | `/api/frontend/login` | `email`, `password` | поля пользователя |
| GET | `/api/frontend/user` | — | поля пользователя; `401`, если гость |
| GET / POST | `/api/frontend/logout` | — | пусто |

Поля пользователя лежат плоско рядом с конвертом: `user_id`, `email`, `name`,
`created_datetime`, `updated_datetime`. Пароль и хеш не возвращаются.

### Демонстрация

```powershell
$BASE = 'http://127.0.0.1:8080'
$JAR  = 'D:\Temp\fjodo\opencode\spa-cookies.txt'
Remove-Item $JAR -ErrorAction SilentlyContinue

# гость
curl.exe -sS -b $JAR -w "`nHTTP %{http_code}`n" "$BASE/api/frontend/user"

# вход (form-urlencoded тоже принимается)
curl.exe -sS -c $JAR -b $JAR -w "`nHTTP %{http_code}`n" `
  --data-urlencode "email=student@example.com" `
  --data-urlencode "password=student123" `
  "$BASE/api/frontend/login"

# кто я
curl.exe -sS -b $JAR "$BASE/api/frontend/user"

# выход
curl.exe -sS -b $JAR -c $JAR -o NUL -w "logout: HTTP %{http_code}`n" "$BASE/api/frontend/logout"

# снова гость
curl.exe -sS -b $JAR -o NUL -w "user after logout: HTTP %{http_code}`n" "$BASE/api/frontend/user"
```

Ожидаемо: `401` → `200` с `user_id` и `email` → `200` → `200` → `401`.
Неверный пароль даёт `401` и `parameter_errors.email`.

**Файлы:** `app/src/Http/Controllers/Api/UserApiController.php`,
`app/routes.php`, `app/src/Auth/Auth.php`.

---

## 15. JSON API карточек

**Что сделано.** Добавлен CRUD карточек. Маршрут вложенный: карточка всегда
принадлежит колонке конкретной доски.

**Доступ:** тот же, что у досок и колонок — читать можно свои и публичные
доски, создавать, менять и удалять — только владелец. Колонка проверяется на
принадлежность доске, карточка — колонке.

**Эндпоинты:**

| Метод | Путь | Тело | Ответ |
|---|---|---|---|
| GET | `/api/boards/{board_id}/columns/{column_id}/cards` | — | `cards` |
| POST | `/api/boards/{board_id}/columns/{column_id}/cards` | `title`, `content?`, `color?` | `card`, `201` |
| POST | `/api/boards/{board_id}/columns/{column_id}/cards/{card_id}` | `title`, `content?`, `color?` | `card` |
| POST | `/api/boards/{board_id}/columns/{column_id}/cards/{card_id}/delete` | — | пусто |

`sort_index` при создании ставится в конец колонки; после удаления позиции
схлопываются (`0, 1, 2, ...`). Удаление колонки и доски каскадно удаляет
карточки.

### Демонстрация

```powershell
$BASE = 'http://127.0.0.1:8080'
$JAR  = 'D:\Temp\fjodo\opencode\cards-cookies.txt'
Remove-Item $JAR -ErrorAction SilentlyContinue

curl.exe -sS -c $JAR -b $JAR -o NUL `
  --data-urlencode "email=student@example.com" `
  --data-urlencode "password=student123" `
  "$BASE/api/frontend/login"

# берём первую доступную доску или создаём новую
$BOARD = (curl.exe -sS -b $JAR "$BASE/api/boards" | ConvertFrom-Json).boards[0].board_id
if (-not $BOARD) {
  $BOARD = (curl.exe -sS -b $JAR `
    --data-urlencode "title=Доска для карточек" `
    --data-urlencode "is_public=true" `
    "$BASE/api/boards" | ConvertFrom-Json).board.board_id
}

# колонка
$COLUMN = (curl.exe -sS -b $JAR `
  --data-urlencode "title=В работе" `
  --data-urlencode "color=aabbcc" `
  "$BASE/api/boards/$BOARD/columns" | ConvertFrom-Json).board_column.column_id

# карточка
$CARD = (curl.exe -sS -b $JAR `
  --data-urlencode "title=Первая карточка" `
  --data-urlencode "content=Проверить CRUD" `
  "$BASE/api/boards/$BOARD/columns/$COLUMN/cards" | ConvertFrom-Json).card.card_id

# список
curl.exe -sS -b $JAR "$BASE/api/boards/$BOARD/columns/$COLUMN/cards"

# редактирование
curl.exe -sS -b $JAR `
  --data-urlencode "title=Первая карточка (изменена)" `
  --data-urlencode "content=Новый текст" `
  --data-urlencode "color=00ff00" `
  "$BASE/api/boards/$BOARD/columns/$COLUMN/cards/$CARD"

# удаление карточки и колонки
curl.exe -sS -b $JAR -o NUL -w "delete card: HTTP %{http_code}`n" `
  -X POST "$BASE/api/boards/$BOARD/columns/$COLUMN/cards/$CARD/delete"
curl.exe -sS -b $JAR -o NUL -w "delete column: HTTP %{http_code}`n" `
  -X POST "$BASE/api/boards/$BOARD/columns/$COLUMN/delete"
```

Ожидаемо: `201` при создании, `200` при чтении/редактировании, `200` при
удалении, `404` на чужую или несуществующую колонку.

**Файлы:** `app/src/Http/Controllers/Api/CardApiController.php`,
`app/src/Models/Card.php`, `app/routes.php`.

---

## 16. SPA: доски, колонки и карточки

**Что сделано.** В основной проект добавлен фронтенд на Vite + React +
TypeScript + React Router + Tailwind. Структура — упрощённый Feature-Sliced
Design: `app`, `pages`, `features`, `widgets`, `shared`.

Реализовано:

- `AuthProvider` и `RequireAuth`: состояние пользователя из `/api/frontend/user`,
  защищённые маршруты, редирект гостя на `/login`;
- страницы `/login`, `/register`, `/boards`, `/boards/:boardId`;
- список досок: создание, удаление своей доски, переход в доску;
- доска: создание и переименование колонок, удаление колонки, создание,
  редактирование и удаление карточек;
- публичные доски открываются только для просмотра.

SPA живёт по префиксу **`/app/`**, чтобы не перекрывать HTML-страницы
заданий (`/boards`, `/login`, `/register`). React Router получает `basename`
из `import.meta.env.BASE_URL`.

**Сборка и запуск.** Собранная SPA попадает в `app/public/app/` и раздаётся
nginx:

```powershell
cd frontend
npm install
npm run build
```

Открыть <http://127.0.0.1:8080/app/>. Регистрация → вход → создание доски →
открыть доску → создать колонку и карточку.

**Dev-режим** (Vite с HMR, `/api` проксируется на nginx `:8080`):

```powershell
cd frontend
npm run dev
```

Открыть <http://localhost:5173/app/>. Хост должен совпадать с тем, куда идут
запросы (`localhost`), иначе браузер не отправит cookie сессии.

**Проверки качества:**

```powershell
npm run lint         # oxlint
npm run format:check # prettier
npm run lint:fsd     # steiger, правила FSD
npm run build        # tsc + vite
```

Ожидаемо: все команды завершаются без ошибок. В `steiger.config.js` отключены
четыре структурных правила, которые конфликтуют с упрощённой раскладкой
стартера; проверка запрещённых импортов между слоями остаётся включённой.

**Файлы:** `frontend/src/app/`, `frontend/src/pages/boards/`,
`frontend/src/pages/board/`, `frontend/src/shared/lib/api/boards.ts`,
`frontend/vite.config.ts`, `frontend/steiger.config.js`,
`docker/nginx/conf.d/default.conf`.

---

## 17. Фронтенд стартера: формы входа и регистрации

**Что сделано.** В отдельном проекте `vyatgu-web-app-starter/` восстановлена
отправка форм: в `useLoginForm.ts` и `useRegisterForm.ts` вместо `// TODO`
вызываются `login()` / `register()` из `shared/lib/api/auth.ts`, ошибки API
показываются в форме, успех — редирект на главную. Главная страница пока
заглушка «Здесь будут ваши доски» — доски и колонки в этом задании не
требовались.

Стартер — **отдельный git-репозиторий** внутри папки; в основной репозиторий
он не коммитится.

**Запуск.** У стартера свой `.env` (порты `8090` / `5434`, отдельное имя
compose-проекта), поэтому он не конфликтует с основным стеком.

```powershell
cd vyatgu-web-app-starter

docker compose up -d
docker compose exec -u www-data php composer install

# миграции + карта контроллеров
docker compose exec -u www-data php php ./src/console/build-backend.php

cd frontend
npm install
```

Или через `make` (если есть): `make up`, `make composer`, `make bb`.

**Демонстрация.**

Вариант через Vite (удобно для правок):

```powershell
cd vyatgu-web-app-starter\frontend
npm run dev
```

Открыть <http://localhost:5173>: регистрация → главная с приветствием →
«Выйти» → вход. Ошибки (короткий пароль, занятый email, неверный пароль)
показываются прямо в форме.

Вариант через nginx (прод-сборка):

```powershell
cd vyatgu-web-app-starter\frontend
npm run build     # соберёт app/public/dist
```

Открыть <http://127.0.0.1:8090>.

Проверки качества:

```powershell
npm run lint
npm run format:check
npm run build
```

Ожидаемо: все три команды завершаются без ошибок.

**Важно про cookie:** PHP-сессия привязана к хосту, а не к порту. Открывайте и
`localhost:5173`, и `localhost:8090` на одном хосте (`localhost` или
`127.0.0.1`), иначе браузер не отправит cookie и пользователь «потеряется».

**Файлы:** `vyatgu-web-app-starter/frontend/src/features/login/useLoginForm.ts`,
`.../features/register/useRegisterForm.ts`,
`.../shared/lib/api/auth.ts`, `.../pages/main/index.tsx`.

---

## 18. Остановка и очистка

Основной проект:

```powershell
# если поднимали мониторинг
docker compose -f compose.yaml -f compose.monitoring.yaml down --remove-orphans

# остановить приложение и БД (данные в volume сохраняются)
docker compose down
```

Через `make`: `make mon-down` (остановит мониторинг и оставит приложение),
`make down`.

Полная очистка с удалением данных PostgreSQL:

```powershell
docker compose down -v
```

Через `make`: `make clean` — **удалит все данные БД**.

Стартер:

```powershell
cd vyatgu-web-app-starter
docker compose down
# при необходимости вместе с данными:
docker compose down -v
```

---

## 19. Типичные проблемы

| Симптом | Причина и решение |
|---|---|
| `docker compose` не подключается к движку | Не запущен Docker Desktop / служба Docker. Запустить и дождаться статуса Running. |
| `502 Bad Gateway` | `php` не healthy или не установлены зависимости: `docker compose ps`, `make composer`, логи `docker compose logs php`. |
| Порт занят (`bind: address already in use`) | Поменять `NGINX_PORT` / `POSTGRES_PORT` в `.env`, затем `docker compose down && docker compose up -d`. |
| Ошибка БД «relation does not exist» | Не применены миграции: `docker compose exec -u www-data php php database/migrate.php`. |
| `make: command not found` | Использовать прямые команды `docker compose ...` или Git Bash / WSL. |
| `scheduler` в статусе `unhealthy` | Так и задумано: у контейнера нет php-fpm, который проверяет healthcheck образа. Работоспособность видна в `docker compose logs scheduler`. |
| `/metrics.php` отдаёт `404` | Так и задумано: снаружи метрики закрыты, Prometheus берёт их через внутренний `:8081`. |
| Мониторинг не видит PostgreSQL | На существующем томе не выполнился initdb: `make pg-monitoring` (или команды из раздела 5). |
| Алерт не срабатывает сразу | У правил есть `for` (1–3 минуты) и окна `rate`/`increase`; нужно подержать нагрузку 2–4 минуты. |
| Стартер на `:8090` отдаёт `404` на `/` | Не собрана SPA: `cd frontend && npm run build`. |
| Вход в стартере «слетает» | Открыты разные хосты (`localhost` и `127.0.0.1`) — cookie привязана к хосту. Использовать один. |
| API отвечает `401`, хотя вход выполнен | Запрос без cookie-банки: добавить `-b cookies.txt` (и `-c cookies.txt` при входе). |
| SPA на `/app/` отдаёт `404` или пустую страницу | Не собрана SPA: `cd frontend && npm run build`; проверить, что существует `app/public/app/index.html`. |
| `npm run build` падает на типах | Обновить зависимости: `cd frontend && npm install`, затем повторить сборку. |

---

## Короткий сценарий показа (8–10 минут)

1. `docker compose ps` + `curl /health.php` — инфраструктура жива.
2. `docker compose exec php php bin/cipher.php encrypt "x"` и
   `Config::get('secrets.api_key')` — шифрование; там же зашифрованные
   доступы к БД в `config/dev.php`.
3. `\dt` в psql — 4 таблицы задания (+ служебные).
4. Открыть `static/index.html` — секундомер.
5. `make mon-up` → Grafana, Prometheus `/targets`; `make demo-write-fail` →
   метрика и письмо.
6. `/boards` — HTML CRUD; `404`/`405` на неизвестных адресах.
7. Вход → строка в `sessions` → `docker compose restart php` → сессия жива.
8. `bin/console list` и `schedule:run` — консоль и крон.
9. `/register` с ошибками → `422`; успешная регистрация → `302`.
10. API: `401` → логин → создание доски, колонок → move → карточки → удаление.
11. `/api/frontend/*`: гость `401` → вход → `user` → выход.
12. `/app/` — SPA: регистрация, доска, колонки и карточки.
13. Стартер: `npm run dev`, регистрация и вход на `localhost:5173`.
