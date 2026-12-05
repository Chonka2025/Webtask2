<?php

declare(strict_types=1);

namespace App\Http\Responses;

/**
 * Модель результата выполнения запроса.
 *
 * Это не HTTP-ответ (см. App\Http\Response), а «смысл» операции: успех или
 * ошибка, сообщение и полезные данные. Так бизнес-логика (execute() в
 * Request-классах) не знает про заголовки, редиректы и HTML — этим занимается
 * контроллер, превращая модель в конкретный HTTP-ответ.
 */
abstract class ResponseModel
{
    public function __construct(private readonly string $message = '')
    {
    }

    /** Успешно ли выполнена операция. */
    abstract public function success(): bool;

    /** Сообщение для пользователя (флеш или заголовок ошибки). */
    public function message(): string
    {
        return $this->message;
    }

    /**
     * Ошибки по полям формы: поле => сообщение.
     *
     * @return array<string, string>
     */
    public function errors(): array
    {
        return [];
    }

    /**
     * Введённые значения для повторного заполнения формы после ошибки.
     * Пароли сюда не попадают.
     *
     * @return array<string, mixed>
     */
    public function old(): array
    {
        return [];
    }

    /**
     * Полезная нагрузка операции (например, созданный пользователь).
     *
     * @return array<string, mixed>
     */
    public function data(): array
    {
        return [];
    }
}
