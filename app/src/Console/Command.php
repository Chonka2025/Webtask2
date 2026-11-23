<?php

declare(strict_types=1);

namespace App\Console;

/**
 * Базовая команда консоли.
 *
 * Команда — обычный класс с тремя вещами: именем, описанием и методом handle().
 * Возвращаемое значение — код выхода процесса (0 — успех, не 0 — ошибка),
 * поэтому команды можно использовать в cron и в скриптах.
 */
abstract class Command
{
    abstract public function name(): string;

    abstract public function description(): string;

    /** Как вызывать команду (для `php bin/console help <команда>`). */
    public function usage(): string
    {
        return $this->name();
    }

    /**
     * @param list<string> $args аргументы после имени команды
     * @return int код выхода
     */
    abstract public function handle(array $args): int;
}
