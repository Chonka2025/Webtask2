<?php

declare(strict_types=1);

/**
 * Хелперы шаблонов. Подключается из Controller::render() через require_once,
 * поэтому в шаблоне доступен сразу.
 */

if (!function_exists('e')) {
    /**
     * Экранирование для HTML. Короткое имя — чтобы в шаблонах не писать
     * htmlspecialchars(..., ENT_QUOTES, 'UTF-8') в каждой строке.
     */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}
