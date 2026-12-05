<?php

declare(strict_types=1);

namespace App\Http\Responses;

/**
 * Неуспешный результат: ошибки по полям и старые значения формы.
 */
final class ErrorResponse extends ResponseModel
{
    /**
     * @param array<string, string> $errors
     * @param array<string, mixed>  $old
     */
    public function __construct(
        string $message,
        private readonly array $errors = [],
        private readonly array $old = [],
    ) {
        parent::__construct($message);
    }

    public function success(): bool
    {
        return false;
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function old(): array
    {
        return $this->old;
    }
}
