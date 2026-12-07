<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Auth\Auth;
use App\Http\ApiException;
use App\Http\Controller;
use App\Http\Response;
use App\Http\Validation\ValidationException;
use App\Http\Validation\Validator;
use App\Models\User;

/**
 * База для JSON-контроллеров.
 *
 * Все методы API требуют авторизации, поэтому user() вызывается первой строкой
 * каждого действия. Валидация и успешный ответ тоже собраны здесь, чтобы
 * контроллер занимался только ресурсом.
 */
abstract class ApiController extends Controller
{
    /** Текущий пользователь или 401. */
    protected function user(): User
    {
        $user = Auth::user();

        if ($user === null) {
            throw new ApiException(401, 'Требуется авторизация');
        }

        return $user;
    }

    /**
     * Проверить данные и вернуть только поля из правил.
     *
     * @param array<string, mixed>  $data
     * @param array<string, string> $rules
     * @return array<string, mixed>
     */
    protected function validate(array $data, array $rules): array
    {
        try {
            return (new Validator($data, $rules))->validate();
        } catch (ValidationException $e) {
            throw new ApiException(422, 'Ошибка валидации параметров', $e->errors());
        }
    }

    /**
     * Успешный ответ в общем конверте: удобно и фронту, и тестам.
     *
     * @param array<string, mixed> $data
     */
    protected function ok(array $data = [], int $status = 200): Response
    {
        return $this->json([
            'is_successful' => true,
            'time'          => date('c'),
        ] + $data, $status);
    }

    /**
     * Числовой параметр маршрута. Невалидный id — это 404, а не 422:
     * такого ресурса всё равно нет.
     *
     * @param array<string, string> $params
     */
    protected function intParam(array $params, string $name): int
    {
        $value = filter_var($params[$name] ?? null, FILTER_VALIDATE_INT);

        if ($value === false || $value < 1) {
            throw new ApiException(404, 'Ресурс не найден');
        }

        return $value;
    }

    /** Булево поле запроса: понимает true/false, 1/0 и строки "true"/"false". */
    protected function boolInput(string $key, bool $default = false): bool
    {
        if (!$this->request->has($key)) {
            return $default;
        }

        return filter_var($this->request->input($key), FILTER_VALIDATE_BOOLEAN);
    }
}
