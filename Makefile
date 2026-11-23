# Учебное окружение: nginx + php-fpm + PostgreSQL

# Подтягиваем .env как переменные make (нужно, например, для `make psql`).
# Docker Compose сам читает .env для подстановки в compose.yaml — это отдельно, для Makefile.
ifneq (,$(wildcard .env))
include .env
export
endif

.DEFAULT_GOAL := help
.PHONY: help init build up down ps logs clean composer migrate sh psql \
	console cron-run cron-logs \
	mon-up mon-down mon-ps mon-check mon-reload pg-monitoring demo-write-fail

# Базовый стек — только compose.yaml. Мониторинг подключается вторым файлом через -f:
# compose склеивает их в одну модель, сервисы мониторинга попадают в ту же сеть
COMPOSE     = docker compose
COMPOSE_MON = docker compose -f compose.yaml -f compose.monitoring.yaml

# Адреса UI — для подсказок в `make help` и демо-целях
MAILPIT_URL    = http://127.0.0.1:$(or $(MAILPIT_PORT),8025)
GRAFANA_URL    = http://127.0.0.1:$(or $(GRAFANA_PORT),3000)
PROMETHEUS_URL = http://127.0.0.1:$(or $(PROMETHEUS_PORT),9090)

help:
	@echo "make init      — создать .env из .env.example (с UID/GID текущего пользователя)"
	@echo "make build     — собрать образы"
	@echo "make up        — поднять контейнеры (в фоне)"
	@echo "make down      — остановить и удалить контейнеры"
	@echo "make ps        — статус контейнеров"
	@echo "make logs      — логи всех сервисов (follow)"
	@echo "make clean     — down -v: остановить и удалить volume pgdata (данные будут потеряны)"
	@echo "make composer  — composer install внутри php-контейнера"
	@echo "make migrate   — применить миграции схемы БД"
	@echo "make sh        — shell в php-контейнере"
	@echo "make psql      — консоль psql к postgres"
	@echo "make console   — консольная команда: make console ARGS=\"list\""
	@echo "make cron-run  — выполнить schedule:run один раз (как это делает крон)"
	@echo "make cron-logs — логи scheduler-контейнера (follow)"
	@echo ""
	@echo "Мониторинг (Prometheus + Grafana + Alertmanager + Mailpit):"
	@echo "make mon-up    — поднять базу + мониторинг"
	@echo "make mon-down  — остановить мониторинг, база продолжит работать"
	@echo "make mon-ps    — статус контейнеров базы и мониторинга"
	@echo "make mon-check — проверить конфиги Prometheus, Alertmanager и blackbox"
	@echo "make mon-reload — перечитать конфиги Prometheus и Alertmanager без рестарта"
	@echo "make pg-monitoring — подготовить PostgreSQL к мониторингу на уже поднятом томе"
	@echo ""
	@echo "Демо (уже после make mon-up):"
	@echo "make demo-write-fail — ошибка записи доски, которую приложение проглотило: app_errors_total, BoardWriteErrors"

# Создаёт .env из примера и подставляет реальные UID/GID текущего пользователя,
# чтобы файлы, которые php-fpm пишет в bind mount (например app/vendor), на Linux-хосте
# принадлежали не root/произвольному системному uid, а текущему пользователю
init:
	@if [ -f .env ]; then \
		echo ".env уже существует, пропускаю"; \
	else \
		cp .env.example .env; \
		CURRENT_UID=$$(id -u); \
		CURRENT_GID=$$(id -g); \
		sed -i.bak "s/^UID=.*/UID=$$CURRENT_UID/" .env; \
		sed -i.bak "s/^GID=.*/GID=$$CURRENT_GID/" .env; \
		rm -f .env.bak; \
		echo ".env создан (UID=$$CURRENT_UID, GID=$$CURRENT_GID)"; \
	fi

build:
	docker compose build

up:
	docker compose up -d

down:
	docker compose down

ps:
	docker compose ps

logs:
	docker compose logs -f

clean:
	docker compose down -v

# Ставим зависимости от имени www-data — тогда vendor/ на хосте получит
# владельца из UID/GID, заданных при `make init`, а не root
composer:
	docker compose exec -u www-data php composer install

# Применяем миграции схемы (работает только когда контейнеры подняты: make up)
migrate:
	docker compose exec -u www-data php php database/migrate.php

sh:
	docker compose exec php sh

psql:
	docker compose exec postgres psql -U $(POSTGRES_USER) -d $(POSTGRES_DB)

# Единая консольная точка входа. ARGS — имя команды и её аргументы:
#   make console ARGS="list"
#   make console ARGS="sessions:gc"
console:
	docker compose exec -u www-data php php bin/console $(ARGS)

# Один запуск планировщика — ровно то, что делает сервис scheduler раз в минуту
cron-run:
	docker compose exec -u www-data php php bin/console schedule:run

# Логи планировщика: видно, что крон тикает и какие задачи выполняет
cron-logs:
	docker compose logs -f scheduler

mon-up:
	$(COMPOSE_MON) up -d

# Останавливает весь стек (базу и мониторинг) и поднимает обратно только базу:
# приложение продолжает работать, а Prometheus/Grafana/экспортеры — уже нет.
mon-down:
	$(COMPOSE_MON) down --remove-orphans
	$(COMPOSE) up -d

mon-ps:
	$(COMPOSE_MON) ps

# promtool проверяет конфиг и правила в том виде, в каком их увидит Prometheus
# (из volume'ов), а не в рабочей копии — так ловятся ошибки монтирования
mon-check:
	$(COMPOSE_MON) run --rm --no-deps --entrypoint promtool prometheus check config /etc/prometheus/prometheus.yml
	$(COMPOSE_MON) run --rm --no-deps --entrypoint promtool prometheus check rules /etc/prometheus/rules/alerts.yml
	$(COMPOSE_MON) run --rm --no-deps blackbox-exporter --config.file=/etc/blackbox_exporter/blackbox.yml --config.check
	$(COMPOSE_MON) run --rm --no-deps --entrypoint amtool alertmanager check-config /etc/alertmanager/alertmanager.yml

mon-reload:
	curl -fsS -X POST http://127.0.0.1:$(or $(PROMETHEUS_PORT),9090)/-/reload && echo "Prometheus: конфиг и правила перезагружены"
	curl -fsS -X POST http://127.0.0.1:$(or $(ALERTMANAGER_PORT),9093)/-/reload && echo "Alertmanager: конфиг перезагружен"

# initdb-скрипты выполняются только на самом первом старте pgdata. Чтобы не делать
# `make clean` (потеря данных), на уже поднятом окружении запускаем тот же скрипт вручную:
#  1) restart — shared_preload_libraries читается только при старте сервера;
#  2) --wait — ждём healthy, иначе psql не к чему подключаться;
#  3) сам скрипт идемпотентный, как и при initdb
pg-monitoring:
	$(COMPOSE) restart postgres
	$(COMPOSE) up -d --wait postgres
	$(COMPOSE) exec -T postgres sh /docker-entrypoint-initdb.d/02-monitoring.sh
	@echo "Готово: пользователь экспортера и pg_stat_statements на месте"

# Демонстрация пробела: запись не сохраняется, но HTTP-статус остаётся 200,
# поэтому HighErrorRate и black-box молчат. Виден только app_errors_total.
demo-write-fail:
	@echo "Имитируем ошибку записи доски, которую приложение проглотит (HTTP 200, не 5xx)."
	@echo "Смотреть: $(PROMETHEUS_URL) — app_errors_total; $(GRAFANA_URL) — «Ошибки приложения»;"
	@echo "через ~1 мин письмо BoardWriteErrors в $(MAILPIT_URL)."
	@for i in 1 2 3; do curl -s "http://127.0.0.1:$(or $(NGINX_PORT),8080)/demo/write-fail.php"; echo; done
