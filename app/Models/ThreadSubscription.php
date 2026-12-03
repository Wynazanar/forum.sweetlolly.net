<?php
namespace App\Models;

use Core\Model;

/**
 * Подписки на темы: PRIMARY KEY (user_id, thread_id).
 */
class ThreadSubscription extends Model
{
    public function isSubscribed(int $userId, int $threadId): bool
    {
        if ($userId <= 0 || $threadId <= 0) {
            return false;
        }
        $row = $this->findOne(
            'SELECT user_id FROM thread_subscriptions WHERE user_id = ? AND thread_id = ? LIMIT 1',
            [$userId, $threadId]
        );
        return $row !== null;
    }

    public function subscribe(int $userId, int $threadId): void
    {
        if ($userId <= 0 || $threadId <= 0) {
            return;
        }
        $this->execute(
            'INSERT IGNORE INTO thread_subscriptions (user_id, thread_id) VALUES (?, ?)',
            [$userId, $threadId]
        );
    }

    public function unsubscribe(int $userId, int $threadId): void
    {
        if ($userId <= 0 || $threadId <= 0) {
            return;
        }
        $this->execute(
            'DELETE FROM thread_subscriptions WHERE user_id = ? AND thread_id = ?',
            [$userId, $threadId]
        );
    }

    /** Toggle → true если теперь подписан */
    public function toggle(int $userId, int $threadId): bool
    {
        if ($this->isSubscribed($userId, $threadId)) {
            $this->unsubscribe($userId, $threadId);
            return false;
        }
        $this->subscribe($userId, $threadId);
        return true;
    }

    /**
     * user_id подписчиков темы, кроме $excludeUserId.
     * @return int[]
     */
    public function subscriberIds(int $threadId, int $excludeUserId = 0): array
    {
        $rows = $this->findMany(
            'SELECT user_id FROM thread_subscriptions WHERE thread_id = ?',
            [$threadId]
        );
        $ids = [];
        foreach ($rows as $r) {
            $uid = (int)$r['user_id'];
            if ($uid > 0 && $uid !== $excludeUserId) {
                $ids[] = $uid;
            }
        }
        return $ids;
    }

    /**
     * Подписки пользователя с данными темы.
     * @return array{items: array, total: int, page: int, pages: int}
     */
    public function listForUser(int $userId, int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(50, $perPage));
        $offset = ($page - 1) * $perPage;

        $totalRow = $this->findOne(
            'SELECT COUNT(*) AS c FROM thread_subscriptions WHERE user_id = ?',
            [$userId]
        );
        $total = (int)($totalRow['c'] ?? 0);
        $pages = max(1, (int)ceil($total / $perPage));

        $items = $this->findMany(
            "SELECT s.thread_id, s.created_at AS subscribed_at,
                    t.title, t.slug, t.posts_count, t.views, t.last_post_at, t.status,
                    c.title AS category_title
             FROM thread_subscriptions s
             JOIN threads t ON t.id = s.thread_id
             JOIN categories c ON c.id = t.category_id
             WHERE s.user_id = ?
             ORDER BY COALESCE(t.last_post_at, t.created_at) DESC
             LIMIT ? OFFSET ?",
            [$userId, $perPage, $offset]
        );

        return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }
}
