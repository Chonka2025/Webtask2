<?php

declare(strict_types=1);

namespace App\Console;

use App\Console\Commands\DemoCleanup;
use App\Console\Commands\LogsPrune;
use App\Console\Commands\ScheduleRun;
use App\Console\Commands\SessionsGc;
use App\Console\Commands\UserPassword;
use App\Logger;
use Throwable;

/**
 * Ядро консоли: разбирает argv и вызывает нужную команду.
 *
 * Единая точка входа (bin/console) нужна, чтобы фоновые задачи не расползались
 * по отдельным скриптам: у них общий запуск, общие коды возврата и общий лог.
 * Именно её вызывает scheduler-контейнер раз в минуту.
 */
final class Kernel
{
    /** @var array<string, Command> */
    private array $commands = [];

    public function __construct()
    {
        $this->add(new SessionsGc());
        $this->add(new LogsPrune());
        $this->add(new DemoCleanup());
        $this->add(new UserPassword());
        $this->add(new ScheduleRun($this));
    }

    /** @param list<string> $argv */
    public function run(array $argv): int
    {
        $name = $argv[1] ?? 'list';
        $args = array_slice($argv, 2);

        if ($name === 'list' || $name === '') {
            return $this->listCommands();
        }

        if ($name === 'help') {
            return $this->help($args[0] ?? null);
        }

        return $this->runCommand($name, $args);
    }

    /**
     * Вызов команды по имени — используется schedule:run, чтобы не запускать
     * отдельные процессы и не дублировать разбор argv.
     *
     * @param list<string> $args
     */
    public function runCommand(string $name, array $args = []): int
    {
        $command = $this->commands[$name] ?? null;

        if ($command === null) {
            fwrite(STDERR, "Неизвестная команда: {$name}. Список: php bin/console list\n");

            return 1;
        }

        try {
            return $command->handle($args);
        } catch (Throwable $e) {
            fwrite(STDERR, "Ошибка в {$name}: {$e->getMessage()}\n");

            Logger::make()->error('console_failed', [
                'command' => $name,
                'error'   => $e->getMessage(),
                'file'    => $e->getFile() . ':' . $e->getLine(),
            ]);

            return 1;
        }
    }

    private function add(Command $command): void
    {
        $this->commands[$command->name()] = $command;
    }

    private function listCommands(): int
    {
        echo "Доступные команды:\n";

        $width = max(array_map(static fn (string $name): int => strlen($name), array_keys($this->commands)));
        foreach ($this->commands as $command) {
            printf("  %-{$width}s  %s\n", $command->name(), $command->description());
        }

        echo "\nphp bin/console help <команда> — подробнее о команде\n";

        return 0;
    }

    private function help(?string $name): int
    {
        if ($name === null) {
            return $this->listCommands();
        }

        $command = $this->commands[$name] ?? null;
        if ($command === null) {
            fwrite(STDERR, "Неизвестная команда: {$name}\n");

            return 1;
        }

        echo $command->name() . "\n";
        echo "  " . $command->description() . "\n";
        echo "  Использование: php bin/console " . $command->usage() . "\n";

        return 0;
    }
}
