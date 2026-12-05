<?php

declare(strict_types=1);

namespace App\Session;

use App\Config\Config;
use Illuminate\Database\Capsule\Manager as Capsule;
use RuntimeException;

/**
 * Точка входа в работу с сессией.
 *
 * register() вызывается один раз из фронт-контроллера и подменяет обработчик
 * сессий PHP на DatabaseSessionHandler. start() — ленивый: сессия открывается
 * только в тех контроллерах, которым она действительно нужна. Поэтому health.php,
 * metrics.php и главная страница не создают строк в sessions на каждый запрос
 * Prometheus/healthcheck.
 */
final class Session
{
    private static bool $registered = false;

    /** Подменяет файловое хранилище сессий на таблицу sessions в PostgreSQL. */
    public static function register(Capsule $capsule): void
    {
        if (self::$registered) {
            return;
        }

        $lifetime = (int) Config::get('session.lifetime', 7200);

        $handler = new DatabaseSessionHandler($capsule->getConnection(), $lifetime);
        session_set_save_handler($handler, true);

        // use_strict_mode: идентификатор, которого нет в БД, не принимается —
        // PHP генерирует новый. Это защита от фиксации сессии.
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_cookies', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');

        // GC — только консольной командой sessions:gc по расписанию.
        // Вероятностный GC на пользовательском запросе здесь не нужен: он
        // добавил бы DELETE в случайный запрос, а у нас есть крон.
        ini_set('session.gc_probability', '0');
        ini_set('session.gc_maxlifetime', (string) $lifetime);

        session_set_cookie_params([
            'lifetime' => 0,          // сессия живёт до закрытия браузера
            'path'     => '/',
            'httponly' => true,       // cookie недоступна из JavaScript
            'samesite' => 'Lax',      // не отправляется с чужих сайтов
            'secure'   => self::isHttps(),
        ]);

        self::$registered = true;
    }

    /** Открывает сессию, если она ещё не открыта. Повторный вызов безопасен. */
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        if (!self::$registered) {
            throw new RuntimeException('Session::register() не вызван — обработчик сессий не настроен');
        }

        session_start();
    }

    /** Положить flash-сообщение: живёт до следующего показа страницы. */
    public static function flash(string $type, string $message): void
    {
        self::start();
        $_SESSION['flash'] = ['type' => $type, 'msg' => $message];
    }

    /**
     * Забрать flash-сообщение и сразу удалить его из сессии.
     *
     * @return array{type: string, msg: string}|null
     */
    public static function pullFlash(): ?array
    {
        self::start();

        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        return is_array($flash) ? $flash : null;
    }

    /** Полностью удалить сессию и cookie (используется при выходе). */
    public static function destroy(): void
    {
        self::start();
        $_SESSION = [];

        // Удаляем и cookie: иначе браузер продолжит присылать мёртвый id,
        // а строгий режим будет каждый раз генерировать новый
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();

            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $params['path'],
                'domain'   => $params['domain'],
                'secure'   => (bool) $params['secure'],
                'httponly' => (bool) $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Lax',
            ]);
        }

        session_destroy();
    }

    private static function isHttps(): bool
    {
        $https = (string) ($_SERVER['HTTPS'] ?? '');

        return $https !== '' && strtolower($https) !== 'off';
    }
}
