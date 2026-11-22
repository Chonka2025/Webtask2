# BoardWriteErrors

**Что значит.** За последние 5 минут хотя бы одна операция с доской завершилась
ошибкой, которую приложение поймало (метрика
`app_errors_total{operation=~"board_.*"}`). HTTP-статус при этом не 5xx:
`boards.php` ловит исключение и всё равно делает редирект `302`, поэтому
`HighErrorRate` и black-box молчат, а пользователь думает, что доска сохранена.

Метка `operation` — это `board_create`, `board_update`, `board_delete` или
`board_unknown` (действие не распознано). Ошибки валидации (пустое название,
несуществующий владелец) в метрику не попадают: это не сбой сервиса.

**Как проверить.**
- Grafana «Обзор сервиса» → блок «Ошибки приложения» → панель
  «Ошибки по operation / error_type».
- В Prometheus: `increase(app_errors_total{operation=~"board_.*"}[5m])`.
- Логи: `docker compose exec php tail -n 100 /var/www/html/storage/logs/app.log`
  (ищите `board_crud_failed`; там же `request_id`).
- Если `error_type="db"` — смотреть PostgreSQL: права, место на диске,
  `pg_stat_activity`.
- Если `error_type="app"` — ошибка не в БД, а в коде (например, `TypeError`
  или обращение к несуществующему полю).

**Что делать.**
- Проверить, что БД доступна и пишется: `make psql`, затем
  `INSERT INTO boards (title, owner_user_id, is_public) VALUES ('test', 1, false);`
  (владелец `1` должен существовать — см. таблицу `users`).
- Ошибка прав — проверить роль приложения (`GRANT INSERT, UPDATE, DELETE ON boards`).
- Кончилось место/лимиты — освободить диск, проверить `pg_wal`.
- Если причина в свежем изменении кода или схемы — откатить.

**Воспроизвести.** `make demo-write-fail` (три запроса к `/demo/write-fail.php`)
или вручную:

```bash
curl http://127.0.0.1:8080/demo/write-fail.php
```

Эндпоинт намеренно делает невалидный `INSERT` в `boards`, ловит ошибку и отдаёт
`200`. Через ~1 минуту в Mailpit придёт `[FIRING] BoardWriteErrors`, а следом —
`BoardsNotCreated` (попытка была, доска не создалась).
