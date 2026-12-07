<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Входящий HTTP-запрос в виде объекта.
 *
 * Фронт-контроллер собирает его один раз из суперглобальных массивов и передаёт
 * дальше по цепочке: Router → Controller. Контроллеры не трогают $_GET/$_POST
 * напрямую — так проще тестировать и видно, откуда берутся данные.
 */
final class Request
{
    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $server
     * @param ?string              $rawBody сырое тело запроса (для JSON и логов)
     */
    private function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly string $uri,
        private readonly array $query,
        private readonly array $post,
        private readonly array $server,
        private ?string $rawBody = null,
    ) {
    }

    public static function fromGlobals(): self
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

        // REQUEST_URI содержит query string и иногда фрагмент — для маршрутизации
        // нужен только путь. trim() схлопывает /boards/ и //boards в /boards:
        // иначе пришлось бы заводить по маршруту на каждое написание слэша
        $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $path = '/' . trim($path, '/');

        $post    = $_POST;
        $rawBody = null;

        // JSON-API: PHP сам заполняет $_POST только для form-urlencoded и
        // multipart. Для application/json разбираем тело вручную, иначе
        // Request::input() не увидит ни одного поля.
        $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
        if (stripos($contentType, 'application/json') !== false) {
            $rawBody = (string) file_get_contents('php://input');
            $decoded = json_decode($rawBody, true);

            if (is_array($decoded)) {
                $post = $decoded;
            }
        }

        return new self(
            $method,
            $path,
            (string) ($_SERVER['REQUEST_URI'] ?? '/'),
            $_GET,
            $post,
            $_SERVER,
            $rawBody,
        );
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    /** Полный URI с query string — для логов, а не для маршрутизации. */
    public function uri(): string
    {
        return $this->uri;
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    /** Параметр query string. */
    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    /**
     * Параметр запроса: сначала POST, потом query string.
     * Для форм это привычное поведение, а для GET — просто чтение query.
     */
    public function input(string $key, mixed $default = null): mixed
    {
        return $this->post[$key] ?? $this->query[$key] ?? $default;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->post) || array_key_exists($key, $this->query);
    }

    /**
     * Все параметры запроса одним массивом: query + POST.
     * POST приоритетнее — для форм это привычное поведение.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return array_merge($this->query, $this->post);
    }

    public function server(string $key, mixed $default = null): mixed
    {
        return $this->server[$key] ?? $default;
    }

    public function ip(): string
    {
        return (string) ($this->server['REMOTE_ADDR'] ?? '');
    }

    public function userAgent(): string
    {
        return (string) ($this->server['HTTP_USER_AGENT'] ?? '');
    }

    /** Сырое тело запроса (для логов и будущего JSON-API). */
    public function rawBody(): string
    {
        return $this->rawBody ??= (string) file_get_contents('php://input');
    }
}
