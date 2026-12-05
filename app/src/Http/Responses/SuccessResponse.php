<?php

declare(strict_types=1);

namespace App\Http\Responses;

/**
 * Успешный результат: сообщение и данные операции.
 */
final class SuccessResponse extends ResponseModel
{
    /** @param array<string, mixed> $data */
    public function __construct(string $message = 'Готово', private readonly array $data = [])
    {
        parent::__construct($message);
    }

    public function success(): bool
    {
        return true;
    }

    public function data(): array
    {
        return $this->data;
    }
}
