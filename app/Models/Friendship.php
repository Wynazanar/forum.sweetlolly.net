<?php
namespace App\Models;

use Core\Model;

/**
 * Одна запись на пару: user_id = кто отправил заявку, friend_id = кому.
 * Зеркальные (A→B и B→A) не создаём.
 */
class Friendship extends Model
{
    /** Найти любую связь между двумя пользователями */
    public function findBetween(int $a, int $b): ?array
    {
        if ($a <= 0 || $b <= 0 || $a === $b) {
            return null;
        }
        return $this->findOne(
            "SELECT * FROM friendships
             WHERE (user_id = ? AND friend_id = ?)
                OR (user_id = ? AND friend_id = ?)
             LIMIT 1",
            [$a, $b, $b, $a]
        );
    }

    /**
     * Убрать возможные дубликаты пары (оставить одну запись с наименьшим id).
     * Полезно после старого кода, который писал зеркала.
     */
    public function dedupePair(int $a, int $b): void
    {
        $rows = $this->findMany(
            "SELECT id, status FROM friendships
             WHERE (user_id = ? AND friend_id = ?)
                OR (user_id = ? AND friend_id = ?)
             ORDER BY id ASC",
            [$a, $b, $b, $a]
        );
        if (count($rows) <= 1) {
            return;
        }
        // Если есть accepted — предпочитаем её как «главную»
        $keep = $rows[0];
        foreach ($rows as $r) {
            if (($r['status'] ?? '') === 'accepted') {
                $keep = $r;
                break;
            }
        }
        $keepId = (int)$keep['id'];
        foreach ($rows as $r) {
            if ((int)$r['id'] !== $keepId) {
                $this->execute('DELETE FROM friendships WHERE id = ?', [(int)$r['id']]);
            }
        }
        // Если оставили pending, а среди удалённых был accepted — уже обработано выше
    }

    /**
     * @return array<int, array>
     */
    public function listAccepted(int $userId, int $limit = 24): array
    {
        $limit = max(1, min(200, $limit));
        return $this->findMany(
            "SELECT u.id, u.username, u.avatar, r.name AS role_name
             FROM friendships f
             JOIN users u ON u.id = IF(f.user_id = ?, f.friend_id, f.user_id)
             LEFT JOIN roles r ON r.id = u.role_id
             WHERE (f.user_id = ? OR f.friend_id = ?)
               AND f.status = 'accepted'
               AND COALESCE(u.is_active, 1) = 1
             ORDER BY u.username ASC
             LIMIT ?",
            [$userId, $userId, $userId, $limit]
        );
    }

    public function countAccepted(int $userId): int
    {
        $row = $this->findOne(
            "SELECT COUNT(*) AS c FROM friendships f
             WHERE (f.user_id = ? OR f.friend_id = ?) AND f.status = 'accepted'",
            [$userId, $userId]
        );
        return (int)($row['c'] ?? 0);
    }

    /** @return string none|pending_out|pending_in|accepted|blocked */
    public function statusBetween(int $viewerId, int $targetId): string
    {
        $row = $this->findBetween($viewerId, $targetId);
        if (!$row) {
            return 'none';
        }
        $status = (string)($row['status'] ?? 'pending');
        if ($status === 'accepted') {
            return 'accepted';
        }
        if ($status === 'blocked') {
            return 'blocked';
        }
        if ($status === 'rejected') {
            return 'none';
        }
        // pending: user_id = отправитель
        if ((int)$row['user_id'] === $viewerId) {
            return 'pending_out';
        }
        return 'pending_in';
    }

    /**
     * @return array{ok:bool, error?:string, status?:string}
     */
    public function sendRequest(int $fromId, int $toId): array
    {
        if ($fromId <= 0 || $toId <= 0 || $fromId === $toId) {
            return ['ok' => false, 'error' => 'Некорректный запрос'];
        }

        $this->dedupePair($fromId, $toId);
        $existing = $this->findBetween($fromId, $toId);

        if ($existing) {
            $st = (string)$existing['status'];
            if ($st === 'accepted') {
                return ['ok' => false, 'error' => 'Уже в друзьях', 'status' => 'accepted'];
            }
            if ($st === 'blocked') {
                return ['ok' => false, 'error' => 'Невозможно', 'status' => 'blocked'];
            }
            if ($st === 'pending') {
                // Встречная заявка → принимаем существующую
                if ((int)$existing['user_id'] === $toId && (int)$existing['friend_id'] === $fromId) {
                    $this->execute(
                        "UPDATE friendships SET status = 'accepted', updated_at = NOW() WHERE id = ?",
                        [(int)$existing['id']]
                    );
                    return ['ok' => true, 'status' => 'accepted'];
                }
                return ['ok' => false, 'error' => 'Заявка уже отправлена', 'status' => 'pending_out'];
            }
            // rejected → одна новая запись
            $this->execute('DELETE FROM friendships WHERE id = ?', [(int)$existing['id']]);
        }

        $this->execute(
            "INSERT INTO friendships (user_id, friend_id, status, created_at) VALUES (?, ?, 'pending', NOW())",
            [$fromId, $toId]
        );

        return ['ok' => true, 'status' => 'pending_out'];
    }

    /**
     * Принять входящую заявку (fromId отправил toId).
     * @return array{ok:bool, error?:string}
     */
    public function accept(int $fromId, int $toId): array
    {
        if ($fromId <= 0 || $toId <= 0 || $fromId === $toId) {
            return ['ok' => false, 'error' => 'Некорректный запрос'];
        }

        $this->dedupePair($fromId, $toId);
        $row = $this->findBetween($fromId, $toId);

        if (!$row) {
            return ['ok' => false, 'error' => 'Заявка не найдена'];
        }

        $st = (string)($row['status'] ?? '');
        if ($st === 'accepted') {
            return ['ok' => true]; // уже друзья
        }
        if ($st === 'blocked') {
            return ['ok' => false, 'error' => 'Заблокировано'];
        }
        if ($st !== 'pending') {
            return ['ok' => false, 'error' => 'Заявка не найдена'];
        }

        // Принимать может только получатель (friend_id)
        if ((int)$row['friend_id'] !== $toId || (int)$row['user_id'] !== $fromId) {
            // Если направления перепутаны в UI — но pending в обратную сторону
            if ((int)$row['user_id'] === $toId && (int)$row['friend_id'] === $fromId) {
                // toId сам отправил — это не входящая для toId
                return ['ok' => false, 'error' => 'Это ваша исходящая заявка'];
            }
            return ['ok' => false, 'error' => 'Заявка не найдена'];
        }

        $this->execute(
            "UPDATE friendships SET status = 'accepted', updated_at = NOW() WHERE id = ?",
            [(int)$row['id']]
        );
        // На всякий случай снести зеркала, если остались
        $this->dedupePair($fromId, $toId);

        return ['ok' => true];
    }

    /**
     * Отклонить входящую заявку.
     * @return array{ok:bool, error?:string}
     */
    public function reject(int $fromId, int $toId): array
    {
        if ($fromId <= 0 || $toId <= 0 || $fromId === $toId) {
            return ['ok' => false, 'error' => 'Некорректный запрос'];
        }

        $this->dedupePair($fromId, $toId);
        $row = $this->findBetween($fromId, $toId);
        if (!$row || (string)($row['status'] ?? '') !== 'pending') {
            return ['ok' => false, 'error' => 'Заявка не найдена'];
        }
        if ((int)$row['friend_id'] !== $toId || (int)$row['user_id'] !== $fromId) {
            return ['ok' => false, 'error' => 'Заявка не найдена'];
        }

        // Удаляем, чтобы можно было отправить снова позже
        $this->execute('DELETE FROM friendships WHERE id = ?', [(int)$row['id']]);
        return ['ok' => true];
    }

    /** @return array<int, array> */
    public function listIncoming(int $userId): array
    {
        return $this->findMany(
            "SELECT f.id AS friendship_id, f.created_at AS requested_at,
                    u.id, u.username, u.avatar, r.name AS role_name
             FROM friendships f
             JOIN users u ON u.id = f.user_id
             LEFT JOIN roles r ON r.id = u.role_id
             WHERE f.friend_id = ? AND f.status = 'pending'
             ORDER BY f.created_at DESC",
            [$userId]
        );
    }

    /** @return array<int, array> */
    public function listOutgoing(int $userId): array
    {
        return $this->findMany(
            "SELECT f.id AS friendship_id, f.created_at AS requested_at,
                    u.id, u.username, u.avatar, r.name AS role_name
             FROM friendships f
             JOIN users u ON u.id = f.friend_id
             LEFT JOIN roles r ON r.id = u.role_id
             WHERE f.user_id = ? AND f.status = 'pending'
             ORDER BY f.created_at DESC",
            [$userId]
        );
    }

    /** @return array{ok:bool, error?:string} */
    public function remove(int $userId, int $otherId): array
    {
        if ($userId <= 0 || $otherId <= 0 || $userId === $otherId) {
            return ['ok' => false, 'error' => 'Некорректный запрос'];
        }
        $row = $this->findBetween($userId, $otherId);
        if (!$row) {
            return ['ok' => false, 'error' => 'Связь не найдена'];
        }
        // Удаляем все записи пары (на случай старых дублей)
        $this->execute(
            "DELETE FROM friendships
             WHERE (user_id = ? AND friend_id = ?)
                OR (user_id = ? AND friend_id = ?)",
            [$userId, $otherId, $otherId, $userId]
        );
        return ['ok' => true];
    }
}
