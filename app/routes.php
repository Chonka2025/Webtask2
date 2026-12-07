<?php

declare(strict_types=1);

/**
 * Таблица маршрутов приложения (этап 2).
 *
 * Возвращает настроенный Router — его подключает public/index.php.
 * Обработчик задаётся парой [класс контроллера, метод]: роутер сам создаст
 * контроллер и передаст ему Request.
 */

use App\Http\Controllers\Api\BoardApiController;
use App\Http\Controllers\Api\CardApiController;
use App\Http\Controllers\Api\UserApiController;
use App\Http\Controllers\BoardController;
use App\Http\Controllers\FrontendController;
use App\Http\Controllers\LegacyController;
use App\Http\Router;

$router = new Router();

// --- Эталонный модуль: доски ---
// REST-подобные адреса: путь отвечает за ресурс, метод — за действие.
// Параметр {id} ограничен одним сегментом, поэтому /boards/1/delete
// не совпадёт с /boards/{id}
$router->get('/boards', [BoardController::class, 'index']);
$router->get('/boards/{id}/edit', [BoardController::class, 'edit']);
$router->post('/boards', [BoardController::class, 'store']);
$router->post('/boards/{id}', [BoardController::class, 'update']);
$router->post('/boards/{id}/delete', [BoardController::class, 'destroy']);

// Старый адрес оставлен рабочим: на него ссылаются README, закладки и
// закешированные формы (там действие передаётся полем action=...)
$router->get('/boards.php', [BoardController::class, 'legacy']);
$router->post('/boards.php', [BoardController::class, 'legacy']);

// --- Аутентификация ---
// GET показывает форму, POST обрабатывает её. Выход — только POST:
// перехода по ссылке недостаточно, чтобы завершить сессию.
$router->get('/register', [FrontendController::class, 'showRegister']);
$router->post('/register', [FrontendController::class, 'register']);
$router->get('/login', [FrontendController::class, 'showLogin']);
$router->post('/login', [FrontendController::class, 'login']);
$router->post('/logout', [FrontendController::class, 'logout']);

// --- JSON API: пользователь ---
// Тот же контракт, что у стартера: SPA работает с /api/frontend/*.
// Поля пользователя лежат плоско, ошибки — с parameter_errors.
$router->post('/api/frontend/register', [UserApiController::class, 'registerAction']);
$router->post('/api/frontend/login', [UserApiController::class, 'loginAction']);
$router->get('/api/frontend/user', [UserApiController::class, 'userAction']);
$router->get('/api/frontend/logout', [UserApiController::class, 'logoutAction']);
$router->post('/api/frontend/logout', [UserApiController::class, 'logoutAction']);

// --- JSON API: доски и колонки ---
// Все методы требуют авторизации. Ответ — конверт
// {is_successful, time, ...}; ошибки — 401/403/404/422 в том же формате.
// Порядок колонок меняется перемещением на соседнюю позицию (direction=left|right),
// а не приёмом карты новых ordinal_position.
$router->get('/api/boards', [BoardApiController::class, 'boardsAction']);
$router->post('/api/boards', [BoardApiController::class, 'createBoardAction']);
$router->post('/api/boards/{id}', [BoardApiController::class, 'editBoardAction']);
$router->post('/api/boards/{id}/delete', [BoardApiController::class, 'deleteBoardAction']);

$router->get('/api/boards/{board_id}/columns', [BoardApiController::class, 'boardColumnsAction']);
$router->post('/api/boards/{board_id}/columns', [BoardApiController::class, 'createBoardColumnAction']);
$router->post('/api/boards/{board_id}/columns/{column_id}', [BoardApiController::class, 'editBoardColumnAction']);
$router->post('/api/boards/{board_id}/columns/{column_id}/delete', [BoardApiController::class, 'deleteBoardColumnAction']);
$router->post('/api/boards/{board_id}/columns/{column_id}/move', [BoardApiController::class, 'moveBoardColumnAction']);

// --- JSON API: карточки ---
// Карточка всегда вложена в колонку конкретной доски. Доступ проверяется
// по доске, а колонка и карточка — на принадлежность этой доске/колонке.
$router->get('/api/boards/{board_id}/columns/{column_id}/cards', [CardApiController::class, 'cardsAction']);
$router->post('/api/boards/{board_id}/columns/{column_id}/cards', [CardApiController::class, 'createCardAction']);
$router->post('/api/boards/{board_id}/columns/{column_id}/cards/{card_id}', [CardApiController::class, 'editCardAction']);
$router->post('/api/boards/{board_id}/columns/{column_id}/cards/{card_id}/delete', [CardApiController::class, 'deleteCardAction']);

// --- Всё остальное пока обслуживают старые скрипты ---
// Так проект переводится на единую точку входа постепенно: роутер уже работает,
// но непереведённые страницы не ломаются. По мере перевода fallback пустеет.
$router->fallback([LegacyController::class, 'handle']);

return $router;
