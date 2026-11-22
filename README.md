# WebTrello

Веб-приложение на чистом PHP 8.5 (без фреймворка) с Eloquent, мигратором и
логированием. Крутится в Docker Compose.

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
```

Приложение: http://127.0.0.1:8080/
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

Приложение читает доступы к БД из переменных окружения `DB_HOST`, `DB_PORT`,
`DB_NAME`, `DB_USER`, `DB_PASSWORD` — их пробрасывает `compose.yaml`.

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

В `boards.php` и `index.php` ошибки записи ловятся, логируются, но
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
app/public/         веб-корень (index.php, boards.php, health.php, metrics.php)
app/public/demo/    демо-эндпоинты для проверки алертов
app/src/            код приложения (PSR-4: App\ → src/)
  Bootstrap.php     инициализация Eloquent через Capsule
  Logger.php        фабрика логгера Monolog
  Metrics.php       счётчики и гистограммы Prometheus (no-op без мониторинга)
  Models/           модели Eloquent (Demo, User, Board, BoardColumn, Card)
app/instrumentation/ auto_prepend_file: RED-метрики для всех запросов
app/database/
  migrate.php       CLI-скрипт запуска миграций
  migrations/       файлы миграций схемы
app/storage/logs/   сюда пишется app.log (в .gitignore)
docker/nginx/       Dockerfile + конфиг nginx (+ status.conf для :8081)
docker/php/         Dockerfile + php.ini + пул php-fpm + monitoring.ini
docker/postgres/    Dockerfile + postgresql.conf + init-скрипты
docker/prometheus/  scrape-конфиг и правила алертов
docker/grafana/     provisioning datasource + дашборд «Обзор сервиса»
docker/alertmanager/ маршруты писем и подавление симптомов
docker/blackbox/    модули внешних HTTP-проб
docs/runbooks/      что делать по каждому алерту
compose.yaml        оркестрация сервисов
compose.monitoring.yaml  мониторинг поверх базового стека
```
