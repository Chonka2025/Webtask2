<?php

declare(strict_types=1);

namespace App;

use Prometheus\CollectorRegistry;
use Prometheus\Storage\APCng;

/**
 * Единая точка доступа к метрикам приложения.
 *
 * Метрики включаются только вместе со стеком мониторинга (APP_METRICS_ENABLED=1
 * задаётся в compose.monitoring.yaml). В базовом окружении все методы — no-op,
 * поэтому код приложения можно инструментировать, не думая, запущен ли сейчас
 * Prometheus.
 */
final class Metrics
{
    private static ?CollectorRegistry $registry = null;

    public static function enabled(): bool
    {
        return getenv('APP_METRICS_ENABLED') === '1'
            && extension_loaded('apcu')
            && apcu_enabled();
    }

    public static function registry(): CollectorRegistry
    {
        // APCng — хранилище в общей памяти APCu, общей для всех воркеров php-fpm
        // (зачем оно вообще нужно — см. комментарий в docker/php/Dockerfile).
        // Точность 6 знаков: суммы гистограмм хранятся как целые числа, и при
        // точности по умолчанию (3, т.е. миллисекунды) быстрые запросы округлялись бы в ноль.
        // Стандартную метрику php_info отключаем — она бы перезаписывалась на каждый запрос
        return self::$registry ??= new CollectorRegistry(new APCng(decimalPrecision: 6), false);
    }

    /**
     * Бизнес-метрика: сколько досок создали пользователи.
     * Технические метрики (RPS, ошибки, latency) говорят, жив ли сервис; бизнес-метрики —
     * делает ли он то, ради чего существует. «Ошибок нет, но доски перестали
     * создаваться» — поломка, которую видно только так.
     */
    public static function boardCreated(): void
    {
        self::safely(static function (): void {
            self::registry()
                ->getOrRegisterCounter('app', 'boards_created_total', 'Количество созданных досок')
                ->inc();
        });
    }

    /**
     * Попытка создать доску после валидации. Сравнение attempts vs created
     * показывает «пользователь нажал „Создать“, а доска не появилась» — даже
     * если код не бросил исключение.
     */
    public static function boardCreateAttempt(): void
    {
        self::safely(static function (): void {
            self::registry()
                ->getOrRegisterCounter('app', 'board_create_attempts_total', 'Попытки создать доску после валидации')
                ->inc();
        });
    }

    /**
     * Бизнес-метрика: сколько заметок создали на главной странице.
     */
    public static function noteCreated(): void
    {
        self::safely(static function (): void {
            self::registry()
                ->getOrRegisterCounter('app', 'notes_created_total', 'Количество созданных заметок')
                ->inc();
        });
    }

    /**
     * Ошибка, которую код поймал и обработал (например, не удалось сохранить доску,
     * а пользователю всё равно показали «успех»). HTTP-статус при этом остаётся
     * 2xx/3xx, поэтому ни HighErrorRate (5xx), ни black-box (health.php) её не видят —
     * единственный след остаётся здесь.
     *
     * error_type — это класс ошибки, а не её текст: текст содержал бы id и значения
     * из запроса и взорвал бы кардинальность Prometheus (см. комментарий в prepend.php).
     */
    public static function error(string $operation, \Throwable $e): void
    {
        self::safely(static function () use ($operation, $e): void {
            // Eloquent заворачивает PDOException в QueryException, поэтому смотрим
            // и на само исключение, и на предыдущее — иначе ошибка БД стала бы «app»
            $previous = $e->getPrevious();
            $type = ($e instanceof \PDOException || $previous instanceof \PDOException) ? 'db' : 'app';

            self::registry()
                ->getOrRegisterCounter('app', 'errors_total', 'Ошибки, пойманные кодом приложения', ['operation', 'error_type'])
                ->inc([$operation, $type]);
        });
    }

    /**
     * Метрики не должны ломать приложение: если хранилище недоступно или переполнено,
     * запрос пользователя всё равно должен отработать — теряем только точку на графике.
     */
    public static function safely(callable $fn): void
    {
        if (!self::enabled()) {
            return;
        }

        try {
            $fn();
        } catch (\Throwable $e) {
            error_log('metrics: ' . $e->getMessage());
        }
    }
}
