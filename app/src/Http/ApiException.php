<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Ожидаемая ошибка JSON API.
 *
 * В отличие от HttpException (её фронт-контроллер превращает в HTML-страницу),
 * эта ошибка несёт статус и карту ошибок по полям, а ответ собирается в JSON.
 * Так контроллеры API не дублируют проверку авторизации и валидацию.
 */
final class ApiException extends \RuntimeException
{
    /**
     * @param array<string, string> $errors
     */
    public function __construct(
        private readonly int $status,
        string $message = '',
        private readonly array $errors = [],
    ) {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }
}
