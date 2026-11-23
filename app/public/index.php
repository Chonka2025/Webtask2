<?php

declare(strict_types=1);

/**
 * Единственная точка входа приложения (Front Controller).
 *
 * Раньше каждая страница была отдельным скриптом в public/. Теперь nginx
 * отправляет сюда все запросы, кроме инфраструктурных эндпоинтов
 * (health.php, metrics.php, nginx-health), а дальше работает роутер.
 *
 * Порядок важен:
 *  1. автозагрузка классов;
 *  2. подключение к БД (Bootstrap — singleton, повторный вызов безопасен);
 *  3. сборка Request из суперглобальных массивов;
 *  4. разбор маршрута и вызов контроллера;
 *  5. отправка ответа — единственное место, где вызываются header() и echo.
 *
 * Исключения ловятся здесь же: ожидаемые (404/405) превращаются в страницу
 * ошибки, неожиданные — в 500 и запись в лог.
 */

require __DIR__ . '/../vendor/autoload.php';

use App\Bootstrap;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Logger;
use App\Session\Session;

$log = Logger::make();

$capsule = Bootstrap::db();

// Сессии — в PostgreSQL. Обработчик подменяем до любого вывода и до старта
// сессии: дальше контроллеры вызывают Session::start() сами, когда им нужно
Session::register($capsule);

$request = Request::fromGlobals();

/** @var Router $router */
$router = require __DIR__ . '/../routes.php';

try {
    $response = $router->dispatch($request);
} catch (HttpException $e) {
    // 404/405 — не инцидент: пишем строку без стека, чтобы не засорять лог
    $log->info('http_error', [
        'method' => $request->method(),
        'uri'    => $request->uri(),
        'status' => $e->status(),
    ]);

    $response = Response::error($e->status(), $e->getMessage());
} catch (\Throwable $e) {
    // Настоящий сбой: в лог — со стеком, клиенту — 500 без подробностей
    $log->error('unhandled_exception', [
        'method'  => $request->method(),
        'uri'     => $request->uri(),
        'error'   => $e->getMessage(),
        'file'    => $e->getFile() . ':' . $e->getLine(),
        'trace'   => $e->getTraceAsString(),
    ]);

    $response = Response::error(500, 'Подробности — в app/storage/logs/app.log');
}

$response->send();
