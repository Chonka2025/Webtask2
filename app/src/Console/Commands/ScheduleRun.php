<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Bootstrap;
use App\Console\Command;
use App\Console\Kernel;
use App\Logger;

/**
 * «Крон» приложения: одна команда, которая решает, что пора запустить.
 *
 * Внешний планировщик (сервис scheduler в compose.yaml) просто вызывает
 * `php bin/console schedule:run` раз в минуту. Здесь же лежат интервалы задач:
 * так расписание живёт в коде, а не в crontab конкретной машины, и его видно
 * на защите.
 *
 * Защита от наложения: pg_try_advisory_lock. Если предыдущий запуск ещё не
 * закончился, второй процесс сразу выходит, не выполняя задачи дважды.
 */
final class ScheduleRun extends Command
{
    /** Произвольный, но постоянный ключ блокировки планировщика. */
    private const LOCK_KEY = 918273645;

    /**
     * Задачи и их интервалы в секундах.
     *
     * @var list<array{command: string, interval: int, args: list<string>}>
     */
    private const TASKS = [
        ['command' => 'sessions:gc',  'interval' => 3600,  'args' => []],
        ['command' => 'logs:prune',   'interval' => 86400, 'args' => []],
        ['command' => 'demo:cleanup', 'interval' => 86400, 'args' => []],
    ];

    public function __construct(private readonly Kernel $kernel)
    {
    }

    public function name(): string
    {
        return 'schedule:run';
    }

    public function description(): string
    {
        return 'Выполнить задачи, время которых пришло (вызывается кроном раз в минуту)';
    }

    public function handle(array $args): int
    {
        $connection = Bootstrap::db()->getConnection();

        $lock = $connection->selectOne('select pg_try_advisory_lock(?) as locked', [self::LOCK_KEY]);
        if ($lock === null || !$lock->locked) {
            echo "Предыдущий schedule:run ещё выполняется — пропускаю\n";

            return 0;
        }

        try {
            $state = $this->readState();
            $now = time();
            $ran = [];

            foreach (self::TASKS as $task) {
                $last = (int) ($state[$task['command']] ?? 0);

                if ($now - $last < $task['interval']) {
                    continue;
                }

                $code = $this->kernel->runCommand($task['command'], $task['args']);

                if ($code === 0) {
                    $state[$task['command']] = $now;
                    $ran[] = $task['command'];
                } else {
                    // Не отмечаем задачу выполненной — она повторится через минуту
                    Logger::make()->warning('schedule_task_failed', [
                        'command'  => $task['command'],
                        'exit_code' => $code,
                    ]);
                }
            }

            if ($ran !== []) {
                $this->writeState($state);
            }

            Logger::make()->info('schedule_run', ['ran' => $ran]);

            echo $ran === []
                ? "Нет задач, время которых пришло\n"
                : 'Выполнено: ' . implode(', ', $ran) . "\n";

            return 0;
        } finally {
            $connection->selectOne('select pg_advisory_unlock(?)', [self::LOCK_KEY]);
        }
    }

    /**
     * Время последнего успешного запуска каждой задачи.
     *
     * Храним в файле, а не в БД: это состояние планировщика, а не данные
     * приложения, и отдельная таблица ради трёх чисел не нужна. Файл лежит
     * в app/storage — каталог смонтирован и переживает перезапуск контейнера.
     *
     * @return array<string, int>
     */
    private function readState(): array
    {
        $file = $this->stateFile();

        if (!is_file($file)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($file), true);

        return is_array($data) ? $data : [];
    }

    /** @param array<string, int> $state */
    private function writeState(array $state): void
    {
        $dir = dirname($this->stateFile());
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        file_put_contents(
            $this->stateFile(),
            json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL,
        );
    }

    private function stateFile(): string
    {
        return dirname(__DIR__, 3) . '/storage/cache/schedule.json';
    }
}
