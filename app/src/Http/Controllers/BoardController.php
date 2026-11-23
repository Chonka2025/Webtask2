<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controller;
use App\Http\HttpException;
use App\Http\Response;
use App\Logger;
use App\Metrics;
use App\Models\Board;
use App\Models\User;

/**
 * Эталонный модуль на роутере: CRUD досок.
 *
 * Логика перенесена из старого app/public/boards.php без изменения поведения:
 * та же валидация, те же метрики (attempts/created/errors) и те же записи в лог.
 * Изменилась только форма: вместо страницы-скрипта — контроллер и шаблон.
 *
 * Сессия пока нативная (session_start() + $_SESSION) — файловая, как раньше.
 * Переезд на PostgreSQL происходит на следующем этапе.
 *
 * Старый адрес /boards.php продолжает работать через legacy() — там разбирается
 * action=create|update|delete из формы, чтобы не терять закладки и POST из
 * закешированных страниц.
 */
final class BoardController extends Controller
{
    public function index(array $params = []): Response
    {
        return $this->show(null);
    }

    public function edit(array $params): Response
    {
        $board = Board::find((int) ($params['id'] ?? 0));

        if ($board === null) {
            throw new HttpException(404, 'Доска не найдена');
        }

        return $this->show($board);
    }

    public function store(array $params = []): Response
    {
        return $this->handleAction('create');
    }

    public function update(array $params): Response
    {
        return $this->handleAction('update', (int) ($params['id'] ?? 0));
    }

    public function destroy(array $params): Response
    {
        return $this->handleAction('delete', (int) ($params['id'] ?? 0));
    }

    /**
     * Совместимость со старым /boards.php: и GET (?edit=N), и POST (action=...).
     */
    public function legacy(array $params = []): Response
    {
        if ($this->request->isPost()) {
            return $this->handleAction(
                (string) $this->request->input('action', ''),
                (int) $this->request->input('board_id', 0),
            );
        }

        $editId = (int) $this->request->query('edit', 0);

        return $editId > 0 ? $this->edit(['id' => (string) $editId]) : $this->index();
    }

    private function show(?Board $editing): Response
    {
        session_start();

        $boards = Board::with('owner')->orderBy('board_id')->get();
        $users  = User::orderBy('name')->get();

        // Флеш-сообщение живёт в сессии ровно до следующего показа страницы:
        // забрали и сразу удалили
        $message = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        $response = $this->view('boards/index', [
            'title'   => 'Управление досками (CRUD)',
            'boards'  => $boards,
            'users'   => $users,
            'editing' => $editing,
            'message' => $message,
        ]);

        $this->logRequest('http_request', $response);

        return $response;
    }

    private function handleAction(string $action, int $boardId = 0): Response
    {
        session_start();

        try {
            $title    = trim((string) $this->request->input('title', ''));
            $ownerId  = (int) $this->request->input('owner_user_id', 0);
            $isPublic = (bool) $this->request->input('is_public', false);

            // Серверная валидация: не полагаемся на required в HTML.
            // Для delete название и владелец не нужны
            if (in_array($action, ['create', 'update'], true)) {
                if ($title === '') {
                    throw new \RuntimeException('Название не может быть пустым');
                }
                if (!User::where('user_id', $ownerId)->exists()) {
                    throw new \RuntimeException('Владелец (пользователь) не найден');
                }
            }

            switch ($action) {
                case 'create':
                    // Попытка — до записи, успех — после. Если INSERT упадёт,
                    // attempts будет больше created, и это увидит BoardsNotCreated
                    Metrics::boardCreateAttempt();
                    Board::create([
                        'title'         => $title,
                        'owner_user_id' => $ownerId,
                        'is_public'     => $isPublic,
                    ]);
                    Metrics::boardCreated();
                    $this->flash('ok', 'Доска создана');
                    break;

                case 'update':
                    $board = Board::find($boardId);
                    if ($board === null) {
                        throw new \RuntimeException('Доска не найдена');
                    }
                    $board->update([
                        'title'         => $title,
                        'owner_user_id' => $ownerId,
                        'is_public'     => $isPublic,
                    ]);
                    $this->flash('ok', 'Доска обновлена');
                    break;

                case 'delete':
                    $board = Board::find($boardId);
                    if ($board === null) {
                        throw new \RuntimeException('Доска не найдена');
                    }
                    $board->delete();
                    $this->flash('ok', 'Доска удалена');
                    break;

                default:
                    throw new \RuntimeException('Неизвестное действие');
            }

            Logger::make()->info('board_crud', [
                'request_id'   => $this->requestId,
                'action'       => $action,
                'method'       => $this->request->method(),
                'uri'          => $this->request->uri(),
                'request_body' => $this->request->rawBody(),
            ]);
        } catch (\Throwable $e) {
            // Ошибки валидации — не сбой сервиса: в app_errors_total их не считаем,
            // иначе алерт срабатывал бы на пустое название. PDOException и прочие
            // неожиданные ошибки считаем
            if ($e instanceof \PDOException || !$e instanceof \RuntimeException) {
                $operation = in_array($action, ['create', 'update', 'delete'], true)
                    ? 'board_' . $action
                    : 'board_unknown';
                Metrics::error($operation, $e);
            }

            Logger::make()->error('board_crud_failed', [
                'request_id' => $this->requestId,
                'action'     => $action,
                'error'      => $e->getMessage(),
            ]);

            $this->flash('err', 'Ошибка: ' . $e->getMessage());
        }

        // Post/Redirect/Get — чтобы F5 не повторял действие
        $response = $this->redirect('/boards');
        $this->logRequest('http_request', $response);

        return $response;
    }

    /** @param array{type: string, msg: string} $message */
    private function flash(string $type, string $msg): void
    {
        $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
    }

    /**
     * Лог запроса в том же формате, что был у страниц-скриптов: по нему ищут
     * инциденты в app/storage/logs/app.log.
     */
    private function logRequest(string $event, Response $response): void
    {
        Logger::make()->info($event, [
            'request_id'      => $this->requestId,
            'method'          => $this->request->method(),
            'uri'             => $this->request->uri(),
            'request_body'    => $this->request->rawBody(),
            'response_status' => $response->status(),
            'response_body'   => $response->body(),
        ]);
    }
}
