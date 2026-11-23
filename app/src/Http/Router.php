<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Таблица маршрутов и их разбор.
 *
 * Маршрут — это метод + шаблон пути + обработчик вида [Controller::class, 'method'].
 * Параметры в шаблоне пишутся фигурными скобками: /boards/{id}. Роутер компилирует
 * шаблон в регулярное выражение, поэтому лишних зависимостей не нужно.
 *
 * Обработчик — именно класс, а не готовый объект: роутер сам создаёт контроллер,
 * передавая ему Request. Так у контроллеров единый конструктор (см. Controller).
 */
final class Router
{
    /**
     * @var list<array{
     *     method: string,
     *     pattern: string,
     *     regex: string,
     *     params: list<string>,
     *     handler: array{0: class-string<Controller>, 1: string}
     * }>
     */
    private array $routes = [];

    /** @var array{0: class-string<Controller>, 1: string}|null */
    private ?array $fallback = null;

    /** @param array{0: class-string<Controller>, 1: string} $handler */
    public function get(string $pattern, array $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    /** @param array{0: class-string<Controller>, 1: string} $handler */
    public function post(string $pattern, array $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    /** @param array{0: class-string<Controller>, 1: string} $handler */
    public function add(string $method, string $pattern, array $handler): void
    {
        [$regex, $params] = self::compile($pattern);

        $this->routes[] = [
            'method'  => strtoupper($method),
            'pattern' => $pattern,
            'regex'   => $regex,
            'params'  => $params,
            'handler' => $handler,
        ];
    }

    /**
     * Куда отдавать запросы, не попавшие ни в один маршрут. Пока там живут
     * старые страницы (см. LegacyController) — это позволяет переводить проект
     * на роутер постепенно, не ломая рабочие адреса.
     *
     * @param array{0: class-string<Controller>, 1: string} $handler
     */
    public function fallback(array $handler): void
    {
        $this->fallback = $handler;
    }

    public function dispatch(Request $request): Response
    {
        $allowed = [];

        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $request->path(), $matches) !== 1) {
                continue;
            }

            // Путь совпал, а метод — нет: запоминаем и в конце отдадим 405,
            // а не 404. Так клиент понимает, что страница есть, но не для POST.
            if ($route['method'] !== $request->method()) {
                $allowed[$route['method']] = true;
                continue;
            }

            $params = [];
            foreach ($route['params'] as $index => $name) {
                $params[$name] = $matches[$index + 1];
            }

            // Метка route для метрик: шаблон, а не конкретный путь. Иначе
            // /boards/1 и /boards/2 стали бы двумя разными временными рядами
            // (см. комментарий про кардинальность в instrumentation/prepend.php)
            $_SERVER['APP_ROUTE'] = $route['pattern'];

            return $this->invoke($route['handler'], $request, $params);
        }

        if ($allowed !== []) {
            throw new HttpException(405, 'Поддерживаемые методы: ' . implode(', ', array_keys($allowed)));
        }

        if ($this->fallback !== null) {
            return $this->invoke($this->fallback, $request, []);
        }

        throw new HttpException(404, 'Такой страницы нет');
    }

    /**
     * @param array{0: class-string<Controller>, 1: string} $handler
     * @param array<string, string> $params
     */
    private function invoke(array $handler, Request $request, array $params): Response
    {
        [$class, $method] = $handler;

        /** @var Controller $controller */
        $controller = new $class($request);

        return $controller->{$method}($params);
    }

    /**
     * /boards/{id} → '#^/boards/([^/]+)$#', params: ['id'].
     * Значение параметра не может содержать слэш — иначе /boards/1/delete
     * ошибочно совпал бы с /boards/{id}.
     *
     * @return array{0: string, 1: list<string>}
     */
    private static function compile(string $pattern): array
    {
        $params = [];

        $regex = preg_replace_callback(
            '#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#',
            static function (array $m) use (&$params): string {
                $params[] = $m[1];

                return '([^/]+)';
            },
            $pattern,
        );

        return ['#^' . $regex . '$#', $params];
    }
}
