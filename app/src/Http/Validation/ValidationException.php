<?php

declare(strict_types=1);

namespace App\Http\Validation;

use RuntimeException;

/**
 * Ошибка валидации параметров запроса.
 *
 * Несёт карту «поле → сообщение», чтобы контроллер мог показать ошибки прямо
 * в форме. Код 422 зарезервирован для случая, когда запрос понятен серверу,
 * но данные не прошли проверку.
 */
final class ValidationException extends RuntimeException
{
    /**
     * @param array<string, string> $errors
     */
    public function __construct(private readonly array $errors)
    {
        parent::__construct('Ошибка валидации параметров запроса');
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }
}
