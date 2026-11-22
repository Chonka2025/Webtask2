# BoardsNotCreated

**Что значит.** За 10 минут были попытки создать доску
(`app_board_create_attempts_total` рос), но ни одна доска не сохранилась
(`app_boards_created_total` не вырос). Технически сервис отвечает, а данные
теряются молча.

Попытка фиксируется в `boards.php` после валидации, но до `INSERT`, поэтому
сравнение «попытки vs создано» ловит и те сбои, которые не бросают исключение
(запрос «прошёл», но ничего не записал).

**Как проверить.**
- Grafana «Обзор сервиса» → «Попытки создать доску vs созданные доски»:
  линии разошлись.
- В Prometheus:
  - `sum(rate(app_board_create_attempts_total[10m]))`
  - `sum(increase(app_boards_created_total[10m]))`
- Если параллельно растёт `app_errors_total` — причина в ошибках записи
  (см. [BoardWriteErrors](BoardWriteErrors.md)).
- Логи: `docker compose exec php tail -n 100 /var/www/html/storage/logs/app.log`.

**Что делать.**
- Проверить `app_errors_total` и логи php: `docker compose exec php tail -f /var/www/html/storage/logs/app.log`.
- Проверить БД: доступность, права, место.
- Если ошибок нет, а доски не создаются — искать логику, которая «успешно»
  завершается, ничего не записав (например, `create()` вернул модель, но
  транзакция откатилась, или запись ушла не в ту таблицу).

**Воспроизвести.** `make demo-write-fail` — каждый вызов увеличивает попытки,
но не создаёт доску. Через ~2 минуты в Mailpit придёт `[FIRING] BoardsNotCreated`
(вместе с `BoardWriteErrors`: демо специально поднимает оба алерта).
