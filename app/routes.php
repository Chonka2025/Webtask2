<?php

declare(strict_types=1);

/**
 * Таблица маршрутов приложения (этап 1).
 *
 * Пока только fallback на старые скрипты — boards ещё не переведён на
 * контроллер, его адреса обслуживаются по-старому. В следующем этапе сюда
 * добавятся маршруты /boards и алиас /boards.php.
 *
 * Возвращает настроенный Router — его подключает public/index.php.
 */

use App\Http\Controllers\LegacyController;
use App\Http\Router;

$router = new Router();

// Всё пока обслуживают старые скрипты через fallback-прокси.
// По мере перевода на роутер этот список пустеет.
$router->fallback([LegacyController::class, 'handle']);

return $router;
