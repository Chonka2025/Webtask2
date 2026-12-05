<?php

declare(strict_types=1);

namespace App\Session;

use Illuminate\Database\ConnectionInterface;

/**
 * Хранилище сессий в PostgreSQL.
 *
 * Заменяет стандартный файловый обработчик PHP (session.save_handler=files).
 * Реализует оба интерфейса:
 *  - SessionHandlerInterface — обязательный минимум (open/close/read/write/
 *    destroy/gc);
 *  - SessionUpdateTimestampHandlerInterface — без него не работают
 *    session.use_strict_mode и «ленивая» запись (lazy_write): PHP на каждом
 *    запросе обновлял бы весь payload, даже если данные не изменились.
 *
 * Блокировка. Файловый обработчик сам лочит файл сессии, поэтому два
 * параллельных запроса с одной cookie выполняются по очереди. У БД такого
 * поведения нет: два запроса прочитают строку, оба запишут — и flash-сообщение
 * одного затрёт другое. Поэтому в read() берём рекомендательную блокировку
 * PostgreSQL (pg_advisory_lock) по хэшу идентификатора сессии, а в close() её
 * снимаем. Это именно сессионный лок: он не блокирует другие сессии и другие
 * таблицы, а при обрыве соединения PostgreSQL снимает его сам.
 */
final class DatabaseSessionHandler implements \SessionHandlerInterface, \SessionUpdateTimestampHandlerInterface
{
    /** Идентификатор, на который сейчас взята advisory-блокировка. */
    private ?string $lockedId = null;

    public function __construct(
        private readonly ConnectionInterface $connection,
        private readonly int $lifetime,
    ) {
    }

    /** Каталог сессий не нужен: данные лежат в БД. */
    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        if ($this->lockedId !== null) {
            // hashtext() даёт int4; PostgreSQL неявно приведёт его к bigint.
            // Коллизия хэшей теоретически возможна, но лишь сериализует две
            // сессии между собой — данные при этом не теряются.
            $this->connection->selectOne('select pg_advisory_unlock(hashtext(?))', [$this->lockedId]);
            $this->lockedId = null;
        }

        return true;
    }

    public function read(string $id): string|false
    {
        $this->lock($id);

        $payload = $this->connection->table('sessions')
            ->where('id', $id)
            ->value('payload');

        return is_string($payload) ? $payload : '';
    }

    public function write(string $id, string $data): bool
    {
        // user_id дублируется в отдельную колонку: payload остаётся источником
        // истины, но по таблице sessions видно, какая сессия авторизована.
        // Auth::login() кладёт user_id в $_SESSION, дальше это делает обработчик.
        $userId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;

        // ON CONFLICT вместо update+insert: строка создаётся и обновляется
        // одним запросом, без гонки между проверкой и вставкой
        $this->connection->statement(
            'insert into sessions (id, payload, last_activity, ip, user_agent, user_id)
             values (?, ?, ?, ?, ?, ?)
             on conflict (id) do update set
                 payload       = excluded.payload,
                 last_activity = excluded.last_activity,
                 ip            = excluded.ip,
                 user_agent    = excluded.user_agent,
                 user_id       = excluded.user_id',
            [
                $id,
                $data,
                time(),
                $this->clientIp(),
                $this->clientUserAgent(),
                $userId,
            ],
        );

        return true;
    }

    public function destroy(string $id): bool
    {
        $this->connection->table('sessions')->where('id', $id)->delete();

        return true;
    }

    /**
     * Сборка мусора. Вызывается только из консоли (sessions:gc): в php.ini
     * выставлено session.gc_probability=0, чтобы GC не срабатывал случайно
     * на пользовательском запросе и не добавлял ему задержку.
     */
    public function gc(int $max_lifetime): int|false
    {
        return $this->connection->table('sessions')
            ->where('last_activity', '<', time() - $max_lifetime)
            ->delete();
    }

    /**
     * Проверка идентификатора для session.use_strict_mode.
     *
     * Недостаточно проверить формат: иначе клиент мог бы подставить любой
     * «красивый» id и зафиксировать сессию. Строгий режим должен принимать
     * только тот идентификатор, который уже есть в хранилище.
     */
    public function validateId(string $id): bool
    {
        if (preg_match('/^[A-Za-z0-9,-]{22,128}$/', $id) !== 1) {
            return false;
        }

        return $this->connection->table('sessions')->where('id', $id)->exists();
    }

    /**
     * Данные не изменились — достаточно продлить last_activity.
     * Так работает lazy_write: не перезаписываем payload зря.
     */
    public function updateTimestamp(string $id, string $data): bool
    {
        $this->connection->table('sessions')
            ->where('id', $id)
            ->update(['last_activity' => time()]);

        return true;
    }

    private function lock(string $id): void
    {
        $this->connection->selectOne('select pg_advisory_lock(hashtext(?))', [$id]);
        $this->lockedId = $id;
    }

    private function clientIp(): ?string
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

        return $ip === '' ? null : substr($ip, 0, 45);
    }

    private function clientUserAgent(): ?string
    {
        $agent = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');

        return $agent === '' ? null : substr($agent, 0, 255);
    }
}
