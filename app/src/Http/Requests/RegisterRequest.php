<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Auth\Auth;
use App\Http\Responses\ErrorResponse;
use App\Http\Responses\ResponseModel;
use App\Http\Responses\SuccessResponse;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Регистрация: имя, email, пароль с подтверждением.
 *
 * После создания пользователя сразу выполняем вход — это привычное поведение
 * и заодно проверяет, что сессия и пароль настроены правильно.
 */
final class RegisterRequest extends AbstractRequest
{
    protected function rules(): array
    {
        return [
            'name'     => 'required|string|max:255',
            // unique проверяет таблицу users до INSERT, а UNIQUE-индекс в БД
            // дополнительно закрывает гонку двух одновременных регистраций
            'email'    => 'required|string|email|max:255|unique:users,email',
            // 72 — предел bcrypt: всё, что длиннее, молча отбрасывалось бы
            'password' => 'required|string|min:8|max:72|confirmed',
        ];
    }

    protected function execute(array $data): ResponseModel
    {
        try {
            $user = Auth::register($data);
        } catch (UniqueConstraintViolationException) {
            return new ErrorResponse(
                'Проверьте правильность заполнения формы',
                ['email' => 'Такой email уже зарегистрирован'],
                ['name' => $data['name'], 'email' => $data['email']],
            );
        }

        Auth::login($user);

        return new SuccessResponse(
            'Регистрация прошла успешно. Добро пожаловать, ' . $user->name . '!',
            ['user_id' => (int) $user->user_id],
        );
    }
}
