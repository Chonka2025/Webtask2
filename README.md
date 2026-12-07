# WebTrello

Веб-приложение на чистом PHP 8.5 (без фреймворка) с Eloquent, мигратором,
логированием, единой точкой входа, сессиями в БД и консолью. Крутится в
Docker Compose.

## Стек

| Компонент | Технология |
|---|---|
| Веб-сервер | nginx 1.30 |
| Приложение | PHP 8.5-FPM, Eloquent (illuminate/database), Monolog |
| База данных | PostgreSQL 18 |

Все три образа собираются локально из Dockerfile в `docker/`.

## Быстрый старт

```bash
make init       # создать .env из .env.example
make up         # собрать (если нужно) и запустить контейнеры
make composer   # установить PHP-зависимости
make migrate    # применить миграции схемы

# SPA (нужна для /app/)
cd frontend && npm install && npm run build
```

Приложение (HTML-страницы заданий): http://127.0.0.1:8080/
SPA: http://127.0.0.1:8080/app/
Health-check: http://127.0.0.1:8080/health.php

## Команды

| Команда | Что делает |
|---|---|
| `make init` | создаёт `.env` из `.env.example` |
| `make build` | пересобрать образы |
| `make up` / `make down` | запустить / остановить контейнеры |
| `make ps` | статус контейнеров |
| `make logs` | логи всех сервисов (follow) |
| `make composer` | `composer install` в php-контейнере |
| `make migrate` | применить миграции БД |
| `make psql` | консоль `psql` к PostgreSQL |
| `make sh` | shell в php-контейнере |
| `make console` | консольная команда: `make console ARGS="list"` |
| `make cron-run` | один запуск планировщика (`schedule:run`) |
| `make cron-logs` | логи сервиса `scheduler` (follow) |
| `make clean` | остановить и удалить volume с данными БД |
| `make mon-up` / `make mon-down` | поднять / остановить стек мониторинга |
| `make mon-check` | проверить конфиги Prometheus, Alertmanager и blackbox |
| `make mon-reload` | перечитать конфиги Prometheus и Alertmanager без рестарта |
| `make pg-monitoring` | подготовить PostgreSQL к мониторингу на уже поднятом томе |
| `make demo-write-fail` | проглоченная ошибка записи доски (демо алертов) |

Полный список — `make help`.

## Конфигурация

Настройки в `.env` (создаётся из `.env.example`):

| Переменная | Назначение | По умолчанию |
|---|---|---|
| `NGINX_PORT` | порт приложения на хосте | `8080` |
| `POSTGRES_PORT` | порт PostgreSQL на хосте | `5432`* |
| `POSTGRES_DB` / `POSTGRES_USER` / `POSTGRES_PASSWORD` | доступы к БД | `app` / `app` / `app_dev_password` |
| `UID` / `GID` | владелец файлов в контейнере | текущий пользователь |

\* в этом проекте используется `5433`.

После правки `.env` перезапустите контейнеры: `make down && make up`.

Приложение читает доступы к БД из `app/config/dev.php`, где они записаны как
`enc:...` и расшифровываются `App\Config\Config` ключом `APP_CIPHER_KEY`.
`Bootstrap::db()` больше не ходит в `DB_*` напрямую: переменные окружения
остались запасным вариантом для production-деплоя.

## Приложение

**Eloquent** подключён через `Capsule\Manager` (`app/src/Bootstrap.php`) —
фасады Laravel не используются, вместо них — статические вызовы
`Capsule::schema()` / модель `App\Models\Demo`.

**Миграции** лежат в `app/database/migrations/`, запускаются скриптом
`app/database/migrate.php`. История хранится в
таблице `migrations`. Новая миграция — файл `YYYY_MM_DD_HHMMSS_описание.php`,
возвращающий анонимный класс `Migration` с методами `up()` / `down()`.

**Логирование** (Monolog) пишет в `app/storage/logs/app.log` — файл виден на
хосте. Каждый HTTP-запрос логируется записью `http_request` с методом, путём,
телом запроса, кодом и телом ответа. Смотреть в реальном времени:

```bash
docker compose exec php tail -f /var/www/html/storage/logs/app.log
```

### Маршрутизация

Единственная точка входа — `app/public/index.php`: nginx отправляет туда все
запросы, кроме инфраструктурных (`/health.php`, `/nginx-health`). Маршруты
описаны в `app/routes.php`, разбор — `app/src/Http/Router.php`, общая база
контроллеров — `app/src/Http/Controller.php`.

- `/boards`, `/boards/{id}/edit`, `POST /boards`, `POST /boards/{id}`,
  `POST /boards/{id}/delete` — эталонный модуль на контроллере.
- `/boards.php` оставлен рабочим как совместимый адрес: разбирает `action=...`
  из старых форм.
- `/register`, `/login` (GET — форма, POST — обработка), `POST /logout` —
  регистрация и сессионная аутентификация.
- Остальные страницы пока обслуживает `LegacyController` по белому списку из
  `app/legacy/` — так проект переводится на роутер постепенно, без поломки
  рабочих адресов.
- Неизвестный адрес теперь отдаёт честный `404` (раньше отдавалась главная
  с кодом `200`).

### JSON API: пользователь, доски, колонки, карточки

API живёт под `/api/` и требует авторизованного пользователя (сессионная
cookie). Ответы — JSON-конверт:

```json
{"is_successful": true, "time": "2026-12-07T12:00:00+03:00", "boards": []}
```

Ошибки: `401` — нет авторизации, `403` — чужая доска, `404` — ресурс не
найден, `422` — ошибка валидации. В ошибках есть `error`, `errors`
(`поле => сообщение`) и `parameter_errors` (`поле => [сообщение]`).

| Метод | Путь | Тело / параметры | Ответ |
|---|---|---|---|
| GET | `/api/boards` | — | `boards` — свои и публичные доски |
| POST | `/api/boards` | `title`, `is_public?` | `board` |
| POST | `/api/boards/{id}` | `title`, `is_public?` | `board` |
| POST | `/api/boards/{id}/delete` | — | пусто |
| GET | `/api/boards/{board_id}/columns` | — | `board_columns` |
| POST | `/api/boards/{board_id}/columns` | `title`, `color?` | `board_column` |
| POST | `/api/boards/{board_id}/columns/{column_id}` | `title`, `color?` | `board_column` |
| POST | `/api/boards/{board_id}/columns/{column_id}/delete` | — | пусто |
| POST | `/api/boards/{board_id}/columns/{column_id}/move` | `direction`: `left` или `right` | `board_columns` |
| POST | `/api/frontend/register` | `name`, `email`, `password` | поля пользователя, `201` |
| POST | `/api/frontend/login` | `email`, `password` | поля пользователя |
| GET | `/api/frontend/user` | — | поля пользователя; `401` для гостя |
| GET / POST | `/api/frontend/logout` | — | пусто |
| GET | `/api/boards/{board_id}/columns/{column_id}/cards` | — | `cards` |
| POST | `/api/boards/{board_id}/columns/{column_id}/cards` | `title`, `content?`, `color?` | `card`, `201` |
| POST | `/api/boards/{board_id}/columns/{column_id}/cards/{card_id}` | `title`, `content?`, `color?` | `card` |
| POST | `/api/boards/{board_id}/columns/{column_id}/cards/{card_id}/delete` | — | пусто |

Создавать, менять и удалять доски/колонки/карточки может только владелец доски;
читать — владелец и все авторизованные пользователи, если доска публичная.
Тело запроса — JSON (`Content-Type: application/json`), но form-urlencoded
тоже поддерживается.

### SPA

Фронтенд лежит в `frontend/`: Vite, React, TypeScript, React Router, Tailwind,
oxlint, Prettier и Steiger для проверки Feature-Sliced Design. Собранная SPA
раздаётся nginx по префиксу `/app/` и не перекрывает HTML-страницы заданий
(`/boards`, `/login`, `/register`).

```bash
cd frontend
npm install
npm run build   # tsc + vite → app/public/app/
npm run dev     # http://localhost:5173/app/, /api проксируется на :8080
```

Проверки: `npm run lint`, `npm run format:check`, `npm run lint:fsd`,
`npm run build`.

Маршруты: `/app/login`, `/app/register`, `/app/boards`,
`/app/boards/:boardId`. `AuthProvider` держит пользователя из
`/api/frontend/user`, `RequireAuth` закрывает доски от гостя. На странице
доски создаются и переименовываются колонки, создаются, редактируются и
удаляются карточки; публичная чужая доска открывается только для просмотра.

### Сессии

Сессии хранятся в таблице `sessions` PostgreSQL (`app/src/Session`), а не в
файлах: переживают пересоздание контейнера и видны из `psql`. Обработчик
реализует `SessionHandlerInterface` и `SessionUpdateTimestampHandlerInterface`,
параллельные запросы с одной cookie сериализуются через `pg_advisory_lock`.
Включены `session.use_strict_mode`, cookie `HttpOnly` + `SameSite=Lax`;
вероятностный GC в PHP отключён — просроченные сессии удаляет `sessions:gc`
по расписанию.

### Аутентификация

Формы `/register` и `/login` работают через валидируемые запросы
(`app/src/Http/Requests`): параметры проверяются по правилам, затем выполняется
логика и возвращается модель результата (`app/src/Http/Responses`). Контроллер
только превращает её в страницу с ошибками `422` или в редирект с флешем.

Пароли хранятся как хеш `password_hash()`; в сессии лежит `user_id`. При входе
идентификатор сессии перегенерируется, при выходе сессия и cookie удаляются.
Колонка `sessions.user_id` показывает, какая сессия авторизована. Пароль
существующего пользователя можно задать командой
`make console ARGS="user:password <email> <пароль>"`.

### Консоль и крон

`app/bin/console` — единая консольная точка входа:

```bash
make console ARGS="list"
make console ARGS="sessions:gc"
make console ARGS="user:password student@example.com новый-пароль"
make cron-run
```

Сервис `scheduler` в `compose.yaml` раз в минуту запускает `schedule:run`;
тот по интервалам выполняет `sessions:gc`, `logs:prune`, `demo:cleanup`.
Наложение запусков исключает `pg_try_advisory_lock`, логи — `make cron-logs`.

## Мониторинг

Мониторинг подключается поверх базового стека отдельным compose-файлом —
`make up` остаётся лёгким:

```bash
make init       # если ещё не делали
make mon-up     # база + Prometheus, Grafana, Alertmanager, Mailpit, экспортеры
make composer   # prometheus_client_php и APCu
make migrate
```

| Что | Адрес |
|---|---|
| Grafana — дашборд «Обзор сервиса» | http://127.0.0.1:3000 |
| Prometheus | http://127.0.0.1:9090 |
| Alertmanager | http://127.0.0.1:9093 |
| Mailpit — письма алертов | http://127.0.0.1:8025 |

### Что нашёл

В формах досок и на главной странице ошибки записи ловятся, логируются, но
пользователь всё равно получает `302`. То есть `INSERT` не прошёл, а
HTTP-статус успешный: `HighErrorRate` (смотрит на 5xx) и black-box
(смотрит на `health.php`) такой сбой не видят. Метрики приложения закрывают
этот пробел: ошибка, которую код поймал, всё равно попадает в
`app_errors_total`, а бизнес-метрики показывают, что доски перестали
создаваться.

### Что добавил

- `compose.monitoring.yaml` — Prometheus, Grafana, Alertmanager, Mailpit,
  nginx-exporter, php-fpm-exporter, postgres-exporter, blackbox-exporter.
- `app/src/Metrics.php` + `app/instrumentation/prepend.php` — RED-метрики
  (`http_requests_total`, `http_request_duration_seconds`) для всех скриптов
  через `auto_prepend_file`, без правки каждого эндпоинта.
- Бизнес-метрики: `app_boards_created_total`,
  `app_board_create_attempts_total`, `app_notes_created_total` и
  `app_errors_total{operation,error_type}` — ошибки, которые код поймал.
- Дашборд `docker/grafana/dashboards/service/service-overview.json`:
  доступность, RED, php-fpm, PostgreSQL, доски и «проглоченные» ошибки.
- Алерты `docker/prometheus/rules/alerts.yml`, письма — в Mailpit;
  runbook'и — `docs/runbooks/`.
- Демо-эндпоинты `/demo/write-fail.php`, `/demo/error.php`,
  `/demo/slow.php`, `/demo/cpu.php`.

`/metrics.php` снаружи (порт 80) отдаёт `404`: Prometheus забирает метрики
через внутренний `:8081` (`docker/nginx/conf.d/status.conf`), который не
публикуется на хост.

### Как проверить

```bash
make mon-up
make mon-check                                # promtool + amtool + blackbox
curl -s http://127.0.0.1:8080/health.php
curl -s http://127.0.0.1:8080/demo/error.php  # 500 → HighErrorRate
make demo-write-fail                          # BoardWriteErrors + BoardsNotCreated
```

Письма — в Mailpit. Метрики приложения включаются только вместе с
мониторингом (`APP_METRICS_ENABLED=1` в `compose.monitoring.yaml`): в базовом
окружении `Metrics` — no-op, и приложение работает как раньше.

Остановить мониторинг, оставив базу: `make mon-down`.

## Структура

```
app/public/         веб-корень: index.php (фронт-контроллер), health.php, metrics.php
app/public/app/     собранная SPA (в .gitignore), раздаётся по /app/
app/legacy/         старые страницы вне web-корня (их подключает LegacyController)
app/routes.php      таблица маршрутов
app/views/          PHP-шаблоны: layout, boards, auth, страницы ошибок
app/src/            код приложения (PSR-4: App\ → src/)
  Bootstrap.php     инициализация Eloquent через Capsule
  Logger.php        фабрика логгера Monolog
  Metrics.php       счётчики и гистограммы Prometheus (no-op без мониторинга)
  Http/             Request, Response, Router, Controller, контроллеры
  Http/Requests/    валидируемые запросы: правила + execute()
  Http/Responses/   модели результата: успех и ошибки
  Http/Validation/  валидатор параметров и исключение валидации
  Auth/             регистрация, вход и выход на сессии
  Session/          сессии в PostgreSQL (обработчик + точка входа)
  Console/          ядро консоли и команды (sessions:gc, logs:prune, ...)
  Models/           модели Eloquent (Demo, User, Board, BoardColumn, Card)
app/bin/console     единая консольная точка входа
app/instrumentation/ auto_prepend_file: RED-метрики для всех запросов
app/database/
  migrate.php       CLI-скрипт запуска миграций
  migrations/       файлы миграций схемы
app/storage/logs/   сюда пишется app.log (в .gitignore)
app/storage/cache/  состояние планировщика, schedule.json (в .gitignore)
docker/nginx/       Dockerfile + конфиг nginx (+ status.conf для :8081)
docker/php/         Dockerfile + php.ini + пул php-fpm + monitoring.ini
docker/postgres/    Dockerfile + postgresql.conf + init-скрипты
docker/prometheus/  scrape-конфиг и правила алертов
docker/grafana/     provisioning datasource + дашборд «Обзор сервиса»
docker/alertmanager/ маршруты писем и подавление симптомов
docker/blackbox/    модули внешних HTTP-проб
docs/runbooks/      что делать по каждому алерту
docs/homework/      инструкция запуска и демонстрации всех заданий
frontend/           SPA: React + Vite + TS + Router + Tailwind + Steiger
compose.yaml        оркестрация сервисов (включая scheduler)
compose.monitoring.yaml  мониторинг поверх базового стека
```
