<?php

declare(strict_types=1);

/**
 * Демо: ошибка записи доски, которую приложение «проглотило».
 *
 *   /demo/write-fail.php
 *
 * Имитирует ситуацию «БД жива, но INSERT в boards не проходит» (нет прав,
 * сработал constraint, кончилось место и т.п.): запрос намеренно невалиден,
 * исключение ловится — ровно как в boards.php — и пользователь НЕ получает 5xx.
 *
 * Смысл: HighErrorRate (смотрит на 5xx) и black-box (health.php отдаёт 200,
 * пока БД доступна) молчат, а новая метрика app_errors_total{operation="board_create"}
 * растёт, и по ней срабатывает алерт BoardWriteErrors.
 */

require __DIR__ . '/../../vendor/autoload.php';

use App\Bootstrap;
use App\Logger;
use App\Metrics;

header('Content-Type: application/json; charset=utf-8');

$writeOk = false;
$error = null;

// В реальном boards.php попытка фиксируется после валидации, до INSERT.
// Здесь повторяем это, чтобы демо могло поднять и BoardWriteErrors, и BoardsNotCreated.
Metrics::boardCreateAttempt();

try {
    $connection = Bootstrap::db()->getConnection();
    // Колонки no_such_column в таблице boards нет — INSERT гарантированно упадёт.
    // Так сбой воспроизводится при живой БД, не трогая настоящие данные.
    $connection->statement('INSERT INTO boards (no_such_column) VALUES (1)');
    $writeOk = true;
} catch (\Throwable $e) {
    $error = $e->getMessage();
    Metrics::error('board_create', $e);
    Logger::make()->error('demo board write failed (swallowed)', ['error' => $error]);
}

// 200, а не 500: именно поэтому сбой не виден ни HighErrorRate, ни black-box.
// В реальном boards.php пользователь получил бы 302 и решил, что доска создана.
http_response_code(200);

echo json_encode([
    'write_ok' => $writeOk,
    'http_status' => 200,
    'note' => 'Ошибка записи проглочена: смотрите app_errors_total / алерты BoardWriteErrors и BoardsNotCreated',
    'error' => $error,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
