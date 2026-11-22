# Runbook-и алертов

На каждый алерт из `docker/prometheus/rules/alerts.yml` — короткая инструкция:
что значит, как проверить, что делать. Ссылка на runbook приходит в письме
(аннотация `runbook_url`), чтобы дежурный не начинал разбор с нуля.

Хороший runbook короткий и проверяемый: команды, которые можно скопировать,
и критерий «починили». Если по алерту нечего делать — это не алерт, а шум.

| Алерт | Severity | О чём |
|---|---|---|
| [TargetDown](TargetDown.md) | warning | Prometheus не видит компонент |
| [HealthCheckFailing](HealthCheckFailing.md) | critical | black-box проба не проходит |
| [HighErrorRate](HighErrorRate.md) | critical | больше 5% ответов — 5xx |
| [HighLatencyP95](HighLatencyP95.md) | warning | p95 ответа выше 1 с |
| [PhpFpmPoolSaturated](PhpFpmPoolSaturated.md) | warning | пул php-fpm исчерпан |
| [PostgresDown](PostgresDown.md) | critical | PostgreSQL недоступен |
| [PostgresTooManyConnections](PostgresTooManyConnections.md) | warning | занято >80% соединений |
| [BoardWriteErrors](BoardWriteErrors.md) | critical | ошибка записи доски, проглоченная кодом |
| [BoardsNotCreated](BoardsNotCreated.md) | warning | попытки создать доску есть, досок нет |

Почему последние два — отдельно: `boards.php` ловит исключение при записи,
логирует его и всё равно отдаёт `302`. HTTP-статус успешный, поэтому
`HighErrorRate` (смотрит на 5xx) и black-box (смотрит на `health.php`) такой
сбой не видят. Его видно только в `app_errors_total` и в бизнес-метриках.
