<?php
namespace App\Models;

use Core\Model;

/**
 * Прочтение темы: ОДНА строка на пару (user_id, thread_id).
 * Не на каждый пост и не на каждый просмотр — UPSERT last_read_post_id.
 *
 * Масштаб: 90 игроков × 500 тем ≈ 45k строк max — для InnoDB нормально.
 * Чистка: опционально удалять записи users, не заходивших N месяцев (JOIN last_seen).
 */
class ThreadRead extends Model
{
    /**
     * Отметить тему прочитанной до $lastPostId (обычно max post id на странице).
     */
    public function mark(int $userId, int $threadId, int $lastPostId): void
    {
        if ($userId <= 0 || $threadId <= 0) {
            return;
        }
        $this->execute(
            'INSERT INTO thread_reads (user_id, thread_id, last_read_post_id)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE
                last_read_post_id = GREATEST(COALESCE(last_read_post_id, 0), VALUES(last_read_post_id))',
            [$userId, $threadId, $lastPostId]
        );
    }

    public function get(int $userId, int $threadId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        return $this->findOne(
            'SELECT * FROM thread_reads WHERE user_id = ? AND thread_id = ? LIMIT 1',
            [$userId, $threadId]
        );
    }

    /**
     * Есть ли непрочитанные ответы после last_read_post_id.
     */
    public function hasUnread(int $userId, int $threadId, int $latestPostId): bool
    {
        $row = $this->get($userId, $threadId);
        if (!$row) {
            return $latestPostId > 0;
        }
        return $latestPostId > (int)($row['last_read_post_id'] ?? 0);
    }
}
