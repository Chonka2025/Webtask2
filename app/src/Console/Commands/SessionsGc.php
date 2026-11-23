<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Bootstrap;
use App\Config\Config;
use App\Console\Command;
use App\Logger;

/**
 * Удаляет просроченные сессии из таблицы sessions.
 *
 * Штатный GC PHP отключён (session.gc_probability=0): чистка выполняется этой
 * командой по расписанию. Так DELETE не попадает в случайный пользовательский
 * запрос и время его выполнения предсказуемо.
 *
 *   php bin/console sessions:gc
 */
final class SessionsGc extends Command
{
    public function name(): string
    {
        return 'sessions:gc';
    }

    public function description(): string
    {
        return 'Удалить сессии, не менявшиеся дольше session.lifetime';
    }

    public function handle(array $args): int
    {
        $lifetime = (int) Config::get('session.lifetime', 7200);
        $threshold = time() - $lifetime;

        $deleted = Bootstrap::db()->getConnection()
            ->table('sessions')
            ->where('last_activity', '<', $threshold)
            ->delete();

        Logger::make()->info('sessions_gc', [
            'deleted'   => $deleted,
            'lifetime'  => $lifetime,
            'threshold' => $threshold,
        ]);

        echo "Удалено просроченных сессий: {$deleted} (старше {$lifetime} с)\n";

        return 0;
    }
}
