<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Bootstrap;
use App\Console\Command;
use App\Logger;
use App\Models\User;

/**
 * Задаёт новый пароль существующему пользователю по email.
 *
 * Нужна, в частности, для демонстрационного «Студента»: его пароль был задан
 * при ручном наполнении БД и неизвестен. Команда считает хеш тем же способом,
 * что и регистрация, поэтому вход сразу работает.
 *
 *   php bin/console user:password student@example.com новый-пароль
 *
 * Пароль передаётся аргументом и попадёт в историю оболочки — для учебного
 * стенда это допустимо; в реальном проекте лучше запрашивать его интерактивно.
 */
final class UserPassword extends Command
{
    public function name(): string
    {
        return 'user:password';
    }

    public function description(): string
    {
        return 'Задать пароль пользователю по email';
    }

    public function usage(): string
    {
        return 'user:password <email> <пароль>';
    }

    public function handle(array $args): int
    {
        if (count($args) < 2) {
            fwrite(STDERR, "Использование: php bin/console {$this->usage()}\n");

            return 1;
        }

        // Eloquent без Capsule не работает: в HTTP его поднимает фронт-контроллер,
        // в консоли это делает команда
        Bootstrap::db();

        $email = strtolower(trim($args[0]));
        $password = $args[1];

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            fwrite(STDERR, "Некорректный email: {$email}\n");

            return 1;
        }

        $length = function_exists('mb_strlen') ? mb_strlen($password, 'UTF-8') : strlen($password);

        if ($length < 8) {
            fwrite(STDERR, "Пароль должен быть не короче 8 символов\n");

            return 1;
        }

        $user = User::where('email', $email)->first();

        if ($user === null) {
            fwrite(STDERR, "Пользователь с email {$email} не найден\n");

            return 1;
        }

        $user->password_hash = password_hash($password, PASSWORD_DEFAULT);
        $user->save();

        Logger::make()->info('user_password_changed', [
            'user_id' => (int) $user->user_id,
            'email'   => $email,
        ]);

        echo "Пароль пользователя {$user->name} ({$email}) обновлён\n";

        return 0;
    }
}
