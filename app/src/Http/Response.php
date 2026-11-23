<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Ответ приложения: статус, заголовки, тело.
 *
 * Контроллер возвращает Response, а отправляет его фронт-контроллер — единственное
 * место, где вызываются header() и echo. Так проще менять поведение (например,
 * добавлять общий заголовок ко всем ответам) и видеть поток данных.
 */
final class Response
{
    /** @param array<string, string> $headers */
    public function __construct(
        private readonly string $body = '',
        private readonly int $status = 200,
        private readonly array $headers = [],
    ) {
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public static function json(mixed $data, int $status = 200): self
    {
        $body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return new self((string) $body, $status, ['Content-Type' => 'application/json; charset=utf-8']);
    }

    public static function redirect(string $to, int $status = 302): self
    {
        return new self('', $status, ['Location' => $to]);
    }

    /**
     * Готовая страница ошибки. Используется роутером (404/405) и фронт-контроллером
     * (необработанное исключение → 500), когда контроллера ещё нет.
     */
    public static function error(int $status, string $detail = ''): self
    {
        $file = dirname(__DIR__, 2) . '/views/errors/http.php';
        $title = match ($status) {
            404 => 'Страница не найдена',
            405 => 'Метод не поддерживается',
            default => 'Внутренняя ошибка',
        };

        ob_start();
        require $file;

        return self::html((string) ob_get_clean(), $status);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }

    public function send(): void
    {
        http_response_code($this->status);

        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }

        echo $this->body;
    }
}
