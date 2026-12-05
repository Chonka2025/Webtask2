<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Auth\Auth;
use App\Http\Responses\ErrorResponse;
use App\Http\Responses\ResponseModel;
use App\Http\Responses\SuccessResponse;

/**
 * Вход: email и пароль.
 *
 * Валидатор проверяет только формат. Существование пользователя и совпадение
 * пароля — уже логика (execute), поэтому неверные данные не раскрывают, что
 * именно неправильно: всегда одно сообщение «Неверный email или пароль».
 */
final class LoginRequest extends AbstractRequest
{
    protected function rules(): array
    {
        return [
            'email'    => 'required|string|email|max:255',
            'password' => 'required|string|max:72',
        ];
    }

    protected function execute(array $data): ResponseModel
    {
        $user = Auth::attempt($data['email'], $data['password']);

        if ($user === null) {
            return new ErrorResponse(
                'Неверный email или пароль',
                ['email' => 'Неверный email или пароль'],
                ['email' => $data['email']],
            );
        }

        Auth::login($user);

        return new SuccessResponse(
            'Вы вошли как ' . $user->name,
            ['user_id' => (int) $user->user_id],
        );
    }
}
