<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\User;
use App\Session\Session;

/**
 * Аутентификация на сессии.
 *
 * Пароли хранятся только как хеш password_hash() (bcrypt по умолчанию), в
 * сессии лежит один user_id. При успешном входе идентификатор сессии
 * перегенерируется — так украденная до входа cookie не станет авторизованной.
 *
 * В таблице sessions есть колонка user_id: DatabaseSessionHandler заполняет её
 * при записи сессии автоматически, поэтому в БД видно, какая сессия кому
 * принадлежит. Данные сессии по-прежнему остаются источником истины.
 */
final class Auth
{
    /** Кэш на время запроса: layout и контроллер не делают лишних SELECT. */
    private static bool $resolved = false;
    private static ?User $user = null;

    /**
     * Создать пользователя. Пароль хешируется здесь и дальше не хранится.
     *
     * @param array<string, mixed> $data
     */
    public static function register(array $data): User
    {
        return User::create([
            'email'         => self::lower((string) $data['email']),
            'password_hash' => password_hash((string) $data['password'], PASSWORD_DEFAULT),
            'name'          => (string) $data['name'],
        ]);
    }

    /** Проверить email и пароль. Возвращает пользователя или null. */
    public static function attempt(string $email, string $password): ?User
    {
        $user = User::where('email', self::lower($email))->first();

        if ($user === null || !password_verify($password, (string) $user->password_hash)) {
            return null;
        }

        // Параметры хеширования со временем меняются (стоимость bcrypt).
        // При удачном входе есть открытый пароль — самое время обновить хеш.
        if (password_needs_rehash((string) $user->password_hash, PASSWORD_DEFAULT)) {
            $user->password_hash = password_hash($password, PASSWORD_DEFAULT);
            $user->save();
        }

        return $user;
    }

    /** Запомнить пользователя в сессии. */
    public static function login(User $user): void
    {
        Session::start();

        // Защита от фиксации сессии: старый id становится недействительным,
        // клиент получает новый. Данные сессии при этом сохраняются.
        session_regenerate_id(true);

        $_SESSION['user_id'] = (int) $user->user_id;

        self::$user = $user;
        self::$resolved = true;
    }

    /** Выйти: удалить сессию и cookie. */
    public static function logout(): void
    {
        Session::destroy();

        self::$user = null;
        self::$resolved = true;
    }

    /** Текущий пользователь или null. */
    public static function user(): ?User
    {
        if (self::$resolved) {
            return self::$user;
        }

        self::$resolved = true;

        // Нет cookie — нет сессии: не создаём строку в БД ради проверки
        // «а вдруг вошёл». Это сохраняет ленивость сессий (см. Session).
        if (!isset($_COOKIE[session_name()])) {
            return null;
        }

        Session::start();

        $id = (int) ($_SESSION['user_id'] ?? 0);

        if ($id <= 0) {
            return null;
        }

        $user = User::find($id);

        // Пользователя могли удалить, пока сессия жива — подчищаем ссылку
        if ($user === null) {
            unset($_SESSION['user_id']);

            return null;
        }

        return self::$user = $user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): ?int
    {
        $user = self::user();

        return $user === null ? null : (int) $user->user_id;
    }

    private static function lower(string $value): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }
}
