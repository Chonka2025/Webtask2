# PhpFpmPoolSaturated

**Что значит.** Все воркеры php-fpm заняты (`pm.max_children` = 5 в
`docker/php/www.conf`), новые запросы ждут в очереди. Это опережающий
сигнал: дальше вырастут latency и появятся таймауты.

**Как проверить.**
- Дашборд «Обзор сервиса» → «Воркеры php-fpm» и «Очередь и упор в max_children».
- Что именно делает каждый воркер:

```bash
docker compose exec php sh -c "SCRIPT_NAME=/status SCRIPT_FILENAME=/status QUERY_STRING=full REQUEST_METHOD=GET cgi-fcgi -bind -connect 127.0.0.1:9000"
```

**Что делать.**
- Воркеры висят на медленных запросах (БД, внешние API) — лечить причину,
  а не увеличивать пул: больше воркеров = больше соединений к той же медленной БД.
- Воркеры реально заняты CPU — масштабировать (`pm.max_children`, реплики php)
  с оглядкой на память и `max_connections` PostgreSQL.

**Воспроизвести.** Двадцать параллельных CPU-запросов против пяти воркеров:

```bash
for i in $(seq 1 20); do curl -s "http://127.0.0.1:8080/demo/cpu.php?ms=2000" >/dev/null & done; wait
```

Повторить 2–3 раза подряд, чтобы очередь продержалась дольше `for: 2m`.
