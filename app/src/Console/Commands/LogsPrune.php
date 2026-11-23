<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Command;
use App\Logger;

/**
 * Обслуживание логов приложения.
 *
 * Делает две вещи:
 *  1. ротирует app.log, если он вырос больше лимита (по умолчанию 10 МБ) —
 *     переименовывает в app-ГГГГММДД-ЧЧММСС.log;
 *  2. удаляет ротированные логи старше срока хранения (по умолчанию 7 дней).
 *
 *   php bin/console logs:prune [дней] [МБ]
 */
final class LogsPrune extends Command
{
    public function name(): string
    {
        return 'logs:prune';
    }

    public function description(): string
    {
        return 'Ротировать app.log по размеру и удалить старые логи';
    }

    public function usage(): string
    {
        return 'logs:prune [дней=7] [МБ=10]';
    }

    public function handle(array $args): int
    {
        $days = max(1, (int) ($args[0] ?? 7));
        $maxBytes = max(1, (int) ($args[1] ?? 10)) * 1024 * 1024;

        $dir = dirname(__DIR__, 3) . '/storage/logs';
        $current = $dir . '/app.log';
        $rotated = 0;

        if (is_file($current) && filesize($current) > $maxBytes) {
            $target = $dir . '/app-' . date('Ymd-His') . '.log';
            if (rename($current, $target)) {
                $rotated = 1;
            }
        }

        $cutoff = time() - $days * 86400;
        $deleted = 0;

        foreach (glob($dir . '/*.log') ?: [] as $file) {
            // Текущий лог не трогаем: в него пишет Monolog
            if ($file === $current) {
                continue;
            }

            if (is_file($file) && filemtime($file) < $cutoff && unlink($file)) {
                $deleted++;
            }
        }

        Logger::make()->info('logs_prune', [
            'rotated'    => $rotated,
            'deleted'    => $deleted,
            'retain_days' => $days,
            'max_mb'     => (int) ($maxBytes / 1024 / 1024),
        ]);

        echo "Ротировано: {$rotated}, удалено старых файлов: {$deleted}\n";

        return 0;
    }
}
