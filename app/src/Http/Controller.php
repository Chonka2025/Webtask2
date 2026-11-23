<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Базовый контроллер: общее для всех модулей.
 *
 * Даёт три вещи, чтобы контроллеры не дублировали код:
 *  - Request в конструкторе (роутер создаёт контроллер сам);
 *  - view() — рендер шаблона в общий layout;
 *  - redirect()/json()/abort() — готовые ответы.
 *
 * Роутер ожидает именно такой конструктор, поэтому все контроллеры обязаны
 * наследоваться от этого класса (или повторять сигнатуру).
 */
abstract class Controller
{
    /** Шаблон-обёртка; контроллер может переопределить его для своего раздела. */
    protected string $layout = 'layout';

    /** Идентификатор запроса — один на весь запрос, попадает во все записи лога. */
    protected readonly string $requestId;

    public function __construct(protected readonly Request $request)
    {
        $this->requestId = bin2hex(random_bytes(8));
    }

    /**
     * Рендер шаблона в layout. $data доступен и шаблону, и layout.
     *
     * @param array<string, mixed> $data
     */
    protected function view(string $template, array $data = [], int $status = 200): Response
    {
        $data['title'] ??= 'WebTrello';

        $content = $this->render($template, $data);
        $body = $this->render($this->layout, $data + ['content' => $content]);

        return Response::html($body, $status);
    }

    /**
     * Подключение PHP-шаблона. Обычный PHP, без шаблонизатора: extract() делает
     * ключи массива переменными, ob_start() собирает вывод в строку.
     *
     * @param array<string, mixed> $data
     */
    protected function render(string $template, array $data): string
    {
        $file = dirname(__DIR__, 2) . '/views/' . $template . '.php';

        if (!is_file($file)) {
            throw new \RuntimeException("Нет шаблона: {$file}");
        }

        // Хелперы нужны и layout'у, и вложенному шаблону — подключаем до extract
        require_once dirname(__DIR__, 2) . '/views/helpers.php';

        extract($data, EXTR_SKIP);

        ob_start();
        require $file;

        return (string) ob_get_clean();
    }

    protected function redirect(string $to, int $status = 302): Response
    {
        return Response::redirect($to, $status);
    }

    protected function json(mixed $data, int $status = 200): Response
    {
        return Response::json($data, $status);
    }

    /** Прервать обработку с HTTP-статусом (404, 405, 403...). */
    protected function abort(int $status, string $message = ''): never
    {
        throw new HttpException($status, $message);
    }
}
