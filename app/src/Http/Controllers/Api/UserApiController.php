<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Auth\Auth;
use App\Http\ApiException;
use App\Http\Response;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * JSON API пользователя.
 *
 * Контракт совпадает со стартером: SPA обращается к /api/frontend/*
 * и читает поля пользователя «плоско», рядом с конвертом is_successful.
 * Сессия та же, что и у HTML-входа: cookie, запись в таблице sessions.
 */
final class UserApiController extends ApiController
{
    public function registerAction(array $params = []): Response
    {
        if (Auth::check()) {
            throw new ApiException(422, 'Пользователь уже авторизован');
        }

        $data = $this->validate($this->request->all(), [
            'name'     => 'required|string|min:2|max:255',
            'email'    => 'required|string|email|max:255|unique:users,email',
            // 72 — предел bcrypt: всё, что длиннее, молча отбрасывалось бы
            'password' => 'required|string|min:8|max:72',
        ]);

        try {
            $user = Auth::register($data);
        } catch (UniqueConstraintViolationException) {
            throw new ApiException(422, 'Проверьте правильность заполнения формы', [
                'email' => 'Такой email уже зарегистрирован',
            ]);
        }

        // Регистрация сразу авторизует — как в HTML-форме и в стартере
        Auth::login($user);

        return $this->ok($this->userData($user), 201);
    }

    public function loginAction(array $params = []): Response
    {
        $data = $this->validate($this->request->all(), [
            'email'    => 'required|string|email|max:255',
            'password' => 'required|string|max:72',
        ]);

        $user = Auth::attempt((string) $data['email'], (string) $data['password']);

        if ($user === null) {
            throw new ApiException(401, 'Неверный email или пароль', [
                'email' => 'Неверный email или пароль',
            ]);
        }

        Auth::login($user);

        return $this->ok($this->userData($user));
    }

    public function userAction(array $params = []): Response
    {
        return $this->ok($this->userData($this->user()));
    }

    public function logoutAction(array $params = []): Response
    {
        Auth::logout();

        return $this->ok();
    }

    /**
     * Поля пользователя для SPA. Пароль и его хеш сюда не попадают.
     *
     * @return array<string, mixed>
     */
    private function userData(User $user): array
    {
        return [
            'user_id'          => (int) $user->user_id,
            'email'            => (string) $user->email,
            'name'             => (string) $user->name,
            'created_datetime' => $this->dateTime($user->created_datetime),
            'updated_datetime' => $this->dateTime($user->updated_datetime),
        ];
    }

    private function dateTime(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return $value instanceof \DateTimeInterface
            ? $value->format('c')
            : (string) $value;
    }
}
