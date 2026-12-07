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
use App\Http\ApiException;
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
} catch (ApiException $e) {
    // Ошибки JSON API: 401/403/404/422. Для клиента — тот же конверт, что
    // и у успешных ответов, только с is_successful = false.
    $log->info('api_error', [
        'method' => $request->method(),
        'uri'    => $request->uri(),
        'status' => $e->status(),
        'error'  => $e->getMessage(),
    ]);

    $payload = [
        'is_successful' => false,
        'time'          => date('c'),
        'error'         => $e->getMessage(),
    ];

    if ($e->errors() !== []) {
        $payload['errors'] = $e->errors();
        // Дублируем в формате фронтенда: поле => список сообщений.
        $payload['parameter_errors'] = array_map(
            static fn (string $message): array => [$message],
            $e->errors(),
        );
    }

    $response = Response::json($payload, $e->status());
} catch (HttpException $e) {
    // 404/405 — не инцидент: пишем строку без стека, чтобы не засорять лог
    $log->info('http_error', [
        'method' => $request->method(),
        'uri'    => $request->uri(),
        'status' => $e->status(),
    ]);

    // Для /api/ даже служебные ошибки отдаём JSON, а не HTML-страницу.
    $response = str_starts_with($request->path(), '/api/')
        ? Response::json([
            'is_successful' => false,
            'time'          => date('c'),
            'error'         => $e->getMessage(),
        ], $e->status())
        : Response::error($e->status(), $e->getMessage());
} catch (\Throwable $e) {
    // Настоящий сбой: в лог — со стеком, клиенту — 500 без подробностей
    $log->error('unhandled_exception', [
        'method'  => $request->method(),
        'uri'     => $request->uri(),
        'error'   => $e->getMessage(),
        'file'    => $e->getFile() . ':' . $e->getLine(),
        'trace'   => $e->getTraceAsString(),
    ]);

    $response = str_starts_with($request->path(), '/api/')
        ? Response::json([
            'is_successful' => false,
            'time'          => date('c'),
            'error'         => 'Внутренняя ошибка сервера',
        ], 500)
        : Response::error(500, 'Подробности — в app/storage/logs/app.log');
}

$response->send();
