<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Исключение, которое несёт HTTP-статус.
 *
 * Контроллер бросает его через Controller::abort() (404 для несуществующей доски,
 * 405 для неверного метода), а фронт-контроллер превращает в страницу ошибки.
 * Отдельный класс нужен, чтобы не путать ожидаемые ошибки (404) с настоящими
 * сбоями (500), которые надо логировать как инцидент.
 */
final class HttpException extends \RuntimeException
{
    public function __construct(private readonly int $status, string $message = '')
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }
}
