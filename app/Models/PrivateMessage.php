<?php
namespace App\Models;

use Core\Model;

class PrivateMessage extends Model
{
    /**
     * Список диалогов текущего пользователя.
     * @return array<int, array>
     */
    public function listConversations(int $userId, int $limit = 50): array
    {
        $limit = max(1, min(100, $limit));

        // peer + last message id + unread count
        $rows = $this->findMany(
            "SELECT
                CASE WHEN m.sender_id = ? THEN m.recipient_id ELSE m.sender_id END AS peer_id,
                MAX(m.id) AS last_id,
                SUM(CASE WHEN m.recipient_id = ? AND m.is_read = 0 THEN 1 ELSE 0 END) AS unread
             FROM private_messages m
             WHERE m.sender_id = ? OR m.recipient_id = ?
             GROUP BY peer_id
             ORDER BY last_id DESC
             LIMIT ?",
            [$userId, $userId, $userId, $userId, $limit]
        );

        if ($rows === []) {
            return [];
        }

        $peerIds = array_map(static fn($r) => (int)$r['peer_id'], $rows);
        $lastIds = array_map(static fn($r) => (int)$r['last_id'], $rows);

        $users = $this->usersByIds($peerIds);
        $messages = $this->messagesByIds($lastIds);

        $out = [];
        foreach ($rows as $r) {
            $peerId = (int)$r['peer_id'];
            $lastId = (int)$r['last_id'];
            $user = $users[$peerId] ?? null;
            if (!$user) {
                continue;
            }
            $msg = $messages[$lastId] ?? null;
            $preview = '';
            if ($msg) {
                $plain = trim(preg_replace('/\s+/u', ' ', strip_tags((string)$msg['content'])));
                $preview = mb_strlen($plain) > 80 ? mb_substr($plain, 0, 77) . '…' : $plain;
            }
            $out[] = [
                'peer'           => $user,
                'last_id'        => $lastId,
                'last_at'        => $msg['created_at'] ?? null,
                'last_sender_id' => $msg ? (int)$msg['sender_id'] : 0,
                'preview'        => $preview,
                'unread'         => (int)($r['unread'] ?? 0),
            ];
        }
        return $out;
    }

    public function countUnread(int $userId): int
    {
        $row = $this->findOne(
            'SELECT COUNT(*) AS c FROM private_messages WHERE recipient_id = ? AND is_read = 0',
            [$userId]
        );
        return (int)($row['c'] ?? 0);
    }

    /**
     * История переписки между двумя пользователями (по возрастанию).
     * @return array{items: array, total: int, page: int, pages: int}
     */
    public function conversation(int $userId, int $peerId, int $page = 1, int $perPage = 40): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $totalRow = $this->findOne(
            "SELECT COUNT(*) AS c FROM private_messages
             WHERE (sender_id = ? AND recipient_id = ?)
                OR (sender_id = ? AND recipient_id = ?)",
            [$userId, $peerId, $peerId, $userId]
        );
        $total = (int)($totalRow['c'] ?? 0);
        $pages = max(1, (int)ceil($total / $perPage));

        // Для чата удобнее показывать последние сообщения: берём с конца
        $items = $this->findMany(
            "SELECT id, sender_id, recipient_id, content, is_read, created_at
             FROM private_messages
             WHERE (sender_id = ? AND recipient_id = ?)
                OR (sender_id = ? AND recipient_id = ?)
             ORDER BY created_at DESC, id DESC
             LIMIT ? OFFSET ?",
            [$userId, $peerId, $peerId, $userId, $perPage, $offset]
        );

        // В UI — от старых к новым
        $items = array_reverse($items);

        return [
            'items' => $items,
            'total' => $total,
            'page'  => $page,
            'pages' => $pages,
        ];
    }

    /**
     * Отправить сообщение.
     * @return array{ok:bool, id?:int, error?:string}
     */
    public function send(int $senderId, int $recipientId, string $content): array
    {
        if ($senderId <= 0 || $recipientId <= 0 || $senderId === $recipientId) {
            return ['ok' => false, 'error' => 'Некорректный получатель'];
        }

        $content = trim($content);
        if ($content === '') {
            return ['ok' => false, 'error' => 'Пустое сообщение'];
        }
        if (mb_strlen($content) > 5000) {
            return ['ok' => false, 'error' => 'Слишком длинное сообщение (макс. 5000)'];
        }

        // Простая защита от спама: не чаще 1 сообщения в 1.5 сек одному
        $last = $this->findOne(
            "SELECT created_at FROM private_messages
             WHERE sender_id = ? AND recipient_id = ?
             ORDER BY id DESC LIMIT 1",
            [$senderId, $recipientId]
        );
        if ($last && !empty($last['created_at'])) {
            $ago = time() - strtotime($last['created_at']);
            if ($ago >= 0 && $ago < 2) {
                return ['ok' => false, 'error' => 'Слишком быстро, подождите секунду'];
            }
        }

        $this->execute(
            'INSERT INTO private_messages (sender_id, recipient_id, content, is_read) VALUES (?, ?, ?, 0)',
            [$senderId, $recipientId, $content]
        );

        return ['ok' => true, 'id' => (int)$this->lastInsertId()];
    }

    /** Пометить входящие от peer как прочитанные */
    public function markReadFrom(int $userId, int $peerId): int
    {
        $this->execute(
            "UPDATE private_messages
             SET is_read = 1
             WHERE recipient_id = ? AND sender_id = ? AND is_read = 0",
            [$userId, $peerId]
        );
        return $this->affectedRows();
    }

    /** Пользователь участник сообщения? */
    public function isParticipant(int $messageId, int $userId): bool
    {
        $row = $this->findOne(
            'SELECT id FROM private_messages WHERE id = ? AND (sender_id = ? OR recipient_id = ?) LIMIT 1',
            [$messageId, $userId, $userId]
        );
        return (bool)$row;
    }

    /** @param int[] $ids */
    private function usersByIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $rows = $this->findMany(
            "SELECT u.id, u.username, u.avatar, u.is_banned, u.is_active, r.name AS role_name
             FROM users u
             LEFT JOIN roles r ON r.id = u.role_id
             WHERE u.id IN ($ph)",
            $ids
        );
        $map = [];
        foreach ($rows as $r) {
            $map[(int)$r['id']] = $r;
        }
        return $map;
    }

    /** @param int[] $ids */
    private function messagesByIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $rows = $this->findMany(
            "SELECT id, sender_id, recipient_id, content, created_at FROM private_messages WHERE id IN ($ph)",
            $ids
        );
        $map = [];
        foreach ($rows as $r) {
            $map[(int)$r['id']] = $r;
        }
        return $map;
    }
}
