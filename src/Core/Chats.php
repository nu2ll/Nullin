<?php

final class Chats
{
    public static function see(array $chat): void
    {
        $id = (int) ($chat['id'] ?? 0);
        if ($id >= 0 || !in_array($chat['type'] ?? '', ['group', 'supergroup'], true)) {
            return;
        }
        $now = time();
        try {
            Db::run(
                'INSERT INTO chats (id, title, active, added_at, last_seen)
                 VALUES (?, ?, 1, ?, ?)
                 ON CONFLICT (id) DO UPDATE SET
                    title     = excluded.title,
                    active    = 1,
                    last_seen = excluded.last_seen
                 WHERE chats.last_seen < excluded.last_seen - 3600 OR chats.active = 0',
                [$id, mb_substr((string) ($chat['title'] ?? ''), 0, 255), $now, $now]
            );
        } catch (\Throwable $e) {
            logError('db', 'chats see: ' . $e->getMessage());
        }
    }

    public static function setActive(int $id, bool $active): void
    {
        try {
            Db::run('UPDATE chats SET active = ? WHERE id = ?', [$active ? 1 : 0, $id]);
        } catch (\Throwable $e) {
            logError('db', 'chats active: ' . $e->getMessage());
        }
    }

    public static function eachActive(callable $fn): void
    {
        $ids = Db::run('SELECT id FROM chats WHERE active = 1 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) {
            $fn((int) $id);
        }
    }
}
