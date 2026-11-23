<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Bootstrap;
use App\Console\Command;
use App\Logger;

/**
 * Чистит демонстрационную таблицу demo от старых записей.
 *
 * Таблица появилась в первых заданиях и растёт от каждого запуска demo-страниц.
 * Команда удаляет строки старше срока хранения (по умолчанию 30 дней).
 *
 *   php bin/console demo:cleanup [дней]
 */
final class DemoCleanup extends Command
{
    public function name(): string
    {
        return 'demo:cleanup';
    }

    public function description(): string
    {
        return 'Удалить записи demo старше N дней (по умолчанию 30)';
    }

    public function usage(): string
    {
        return 'demo:cleanup [дней=30]';
    }

    public function handle(array $args): int
    {
        $days = max(1, (int) ($args[0] ?? 30));
        $cutoff = date('Y-m-d H:i:s', time() - $days * 86400);

        $deleted = Bootstrap::db()->getConnection()
            ->table('demo')
            ->where('created_at', '<', $cutoff)
            ->delete();

        Logger::make()->info('demo_cleanup', [
            'deleted' => $deleted,
            'days'    => $days,
        ]);

        echo "Удалено записей demo: {$deleted} (старше {$days} дн.)\n";

        return 0;
    }
}
