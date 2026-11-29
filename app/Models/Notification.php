<?php
namespace App\Models;

use Core\Model;

/**
 * Уведомления сайта.
 *
 * Два режима:
 *  - personal: user_id заполнен, target_permission = NULL
 *  - group:    user_id = NULL, target_permission = право (например applications.review)
 *
 * Прочитанность — в notification_reads (per-user).
 * is_dismissed — глобально «снято» (заявка/репорт уже обработаны → пропадает у всех).
 */
class Notification extends Model
{
    private static bool $schemaReady = false;

    public function ensureSchema(): void
    {
        if (self::$schemaReady) {
            return;
        }

        // Основная таблица (миграция + безопасный апгрейд со старой схемы)
        $this->execute("
            CREATE TABLE IF NOT EXISTS notifications (
                id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id           BIGINT UNSIGNED NULL,
                target_permission VARCHAR(64) NULL,
                type              VARCHAR(50) NOT NULL,
                data              JSON NOT NULL,
                related_type      VARCHAR(50) NULL,
                related_id        BIGINT UNSIGNED NULL,
                is_dismissed      TINYINT(1) NOT NULL DEFAULT 0,
                created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_user_active (user_id, is_dismissed, created_at),
                INDEX idx_perm_active (target_permission, is_dismissed, created_at),
                INDEX idx_related (related_type, related_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // Добавляем колонки, если таблица уже была в старом виде
        $cols = $this->findMany("SHOW COLUMNS FROM notifications");
        $names = array_column($cols, 'Field');
        $alters = [];
        if (!in_array('target_permission', $names, true)) {
            $alters[] = 'ADD COLUMN target_permission VARCHAR(64) NULL AFTER user_id';
        }
        if (!in_array('related_type', $names, true)) {
            $alters[] = 'ADD COLUMN related_type VARCHAR(50) NULL AFTER data';
        }
        if (!in_array('related_id', $names, true)) {
            $alters[] = 'ADD COLUMN related_id BIGINT UNSIGNED NULL AFTER related_type';
        }
        if (!in_array('is_dismissed', $names, true)) {
            $alters[] = 'ADD COLUMN is_dismissed TINYINT(1) NOT NULL DEFAULT 0 AFTER related_id';
        }
        if (!in_array('claimed_by', $names, true)) {
            $alters[] = 'ADD COLUMN claimed_by BIGINT UNSIGNED NULL AFTER is_dismissed';
        }
        if (!in_array('claimed_at', $names, true)) {
            $alters[] = 'ADD COLUMN claimed_at TIMESTAMP NULL AFTER claimed_by';
        }
        // Старые колонки type/data могут называться иначе — нормализуем мягко
        if (in_array('event_type', $names, true) && !in_array('type', $names, true)) {
            $alters[] = 'CHANGE COLUMN event_type type VARCHAR(50) NOT NULL';
        }
        if (in_array('payload', $names, true) && !in_array('data', $names, true)) {
            $alters[] = 'CHANGE COLUMN payload data JSON NOT NULL';
        }
        if ($alters) {
            try {
                $this->execute('ALTER TABLE notifications ' . implode(', ', $alters));
            } catch (\Throwable $e) {
                // ignore race / already applied
            }
        }

        $this->execute("
            CREATE TABLE IF NOT EXISTS notification_reads (
                notification_id BIGINT UNSIGNED NOT NULL,
                user_id         BIGINT UNSIGNED NOT NULL,
                read_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (notification_id, user_id),
                INDEX (user_id, read_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        self::$schemaReady = true;
    }

    /**
     * Создать personal-уведомление.
     */
    public function createForUser(int $userId, string $type, array $data, ?string $relatedType = null, ?int $relatedId = null): int
    {
        $this->ensureSchema();
        $json = json_encode($data, JSON_UNESCAPED_UNICODE);
        $this->execute(
            'INSERT INTO notifications (user_id, target_permission, type, data, related_type, related_id)
             VALUES (?, NULL, ?, ?, ?, ?)',
            [$userId, $type, $json, $relatedType, $relatedId]
        );
        return $this->lastInsertId();
    }

    /**
     * Создать group-уведомление (видно всем с указанным правом).
     * Одна запись на событие — не N строк на каждого модератора.
     */
    public function createForPermission(string $permission, string $type, array $data, ?string $relatedType = null, ?int $relatedId = null): int
    {
        $this->ensureSchema();
        $json = json_encode($data, JSON_UNESCAPED_UNICODE);
        $this->execute(
            'INSERT INTO notifications (user_id, target_permission, type, data, related_type, related_id)
             VALUES (NULL, ?, ?, ?, ?, ?)',
            [$permission, $type, $json, $relatedType, $relatedId]
        );
        return $this->lastInsertId();
    }

    /**
     * Снять группу (заявка принята / репорт закрыт и т.д.).
     */
    public function dismissRelated(string $relatedType, int $relatedId): void
    {
        $this->ensureSchema();
        $this->execute(
            'UPDATE notifications SET is_dismissed = 1
             WHERE related_type = ? AND related_id = ? AND is_dismissed = 0',
            [$relatedType, $relatedId]
        );
    }

    /**
     * Найти уведомление по id (для claim / ACL).
     */
    public function findById(int $id): ?array
    {
        $this->ensureSchema();
        $row = $this->findOne(
            'SELECT * FROM notifications WHERE id = ? LIMIT 1',
            [$id]
        );
        return $row ? $this->normalizeRow($row) : null;
    }

    /**
     * «Работать»: group-уведомление → is_dismissed у всех.
     * Снимает и дубликаты по related_type + related_id.
     */
    public function claim(int $id, int $userId): bool
    {
        $this->ensureSchema();
        $row = $this->findOne(
            'SELECT id, related_type, related_id, is_dismissed, target_permission
             FROM notifications WHERE id = ? LIMIT 1',
            [$id]
        );
        if (!$row || empty($row['target_permission'])) {
            return false;
        }

        // Сама запись
        $this->execute(
            'UPDATE notifications
             SET is_dismissed = 1, claimed_by = ?, claimed_at = NOW()
             WHERE id = ? AND target_permission IS NOT NULL',
            [$userId, $id]
        );

        // Все group по тому же объекту (дубликаты / старые)
        $relatedType = $row['related_type'] ?? null;
        $relatedId = isset($row['related_id']) ? (int)$row['related_id'] : 0;
        if ($relatedType && $relatedId > 0) {
            $this->execute(
                'UPDATE notifications
                 SET is_dismissed = 1,
                     claimed_by = COALESCE(claimed_by, ?),
                     claimed_at = COALESCE(claimed_at, NOW())
                 WHERE related_type = ?
                   AND related_id = ?
                   AND target_permission IS NOT NULL
                   AND is_dismissed = 0',
                [$userId, $relatedType, $relatedId]
            );
        }

        return true;
    }

    /**
     * Список уведомлений для пользователя (personal + group по его правам).
     *
     * @param string[] $permissions  ключи прав текущего юзера (уже с учётом isAdmin)
     */
    public function listForUser(int $userId, array $permissions, int $limit = 30): array
    {
        $this->ensureSchema();
        $limit = max(1, min(50, $limit));

        // params order: JOIN user_id, WHERE user_id, [perms...], LIMIT
        $permPlaceholders = [];
        $params = [$userId, $userId];
        foreach ($permissions as $p) {
            $permPlaceholders[] = '?';
            $params[] = $p;
        }
        $params[] = $limit;

        $permSql = $permPlaceholders
            ? 'OR (n.target_permission IN (' . implode(',', $permPlaceholders) . '))'
            : '';

        $sql = "
            SELECT
                n.id,
                n.user_id,
                n.target_permission,
                n.type,
                n.data,
                n.related_type,
                n.related_id,
                n.created_at,
                CASE
                    WHEN n.target_permission IS NOT NULL THEN 0
                    WHEN nr.user_id IS NOT NULL THEN 1
                    ELSE 0
                END AS is_read
            FROM notifications n
            LEFT JOIN notification_reads nr
                ON nr.notification_id = n.id AND nr.user_id = ?
            WHERE n.is_dismissed = 0
              AND (
                    n.user_id = ?
                    $permSql
                  )
            ORDER BY n.id DESC
            LIMIT ?
        ";

        $rows = $this->findMany($sql, $params);
        return array_map([$this, 'normalizeRow'], $rows);
    }

    public function unreadCount(int $userId, array $permissions): int
    {
        $this->ensureSchema();

        // JOIN user_id, WHERE user_id, [perms...]
        $permPlaceholders = [];
        $params = [$userId, $userId];
        foreach ($permissions as $p) {
            $permPlaceholders[] = '?';
            $params[] = $p;
        }
        $permSql = $permPlaceholders
            ? 'OR (n.target_permission IN (' . implode(',', $permPlaceholders) . '))'
            : '';

        // Personal: непрочитанные без notification_reads
        // Group: любые не dismissed (общая очередь, «прочитать» не снимает)
        $row = $this->findOne("
            SELECT COUNT(*) AS c
            FROM notifications n
            LEFT JOIN notification_reads nr
                ON nr.notification_id = n.id AND nr.user_id = ?
            WHERE n.is_dismissed = 0
              AND (
                    (n.user_id = ? AND nr.user_id IS NULL)
                    $permSql
                  )
        ", $params);

        return (int)($row['c'] ?? 0);
    }

    public function markRead(int $notificationId, int $userId): void
    {
        $this->ensureSchema();
        $this->execute(
            'INSERT IGNORE INTO notification_reads (notification_id, user_id) VALUES (?, ?)',
            [$notificationId, $userId]
        );
    }

    /**
     * Пометить все видимые пользователю как прочитанные.
     */
    public function markAllRead(int $userId, array $permissions): void
    {
        $this->ensureSchema();

        $permPlaceholders = [];
        $params = [$userId, $userId, $userId]; // SELECT n.id, ?  + JOIN user_id = ? + n.user_id = ?
        foreach ($permissions as $p) {
            $permPlaceholders[] = '?';
            $params[] = $p;
        }
        $permSql = $permPlaceholders
            ? 'OR (n.target_permission IN (' . implode(',', $permPlaceholders) . '))'
            : '';

        // Только personal — group снимается кнопкой «Работать» / dismissRelated
        $this->execute("
            INSERT IGNORE INTO notification_reads (notification_id, user_id)
            SELECT n.id, ?
            FROM notifications n
            LEFT JOIN notification_reads nr
                ON nr.notification_id = n.id AND nr.user_id = ?
            WHERE n.is_dismissed = 0
              AND n.user_id = ?
              AND n.target_permission IS NULL
              AND nr.user_id IS NULL
        ", [$userId, $userId, $userId]);
    }

    /**
     * Пометить friend_request от конкретного пользователя прочитанным (после accept/reject).
     */
    public function markFriendRequestRead(int $toUserId, int $fromUserId): void
    {
        $this->ensureSchema();
        $rows = $this->findMany(
            "SELECT id FROM notifications
             WHERE user_id = ?
               AND type = 'friend_request'
               AND is_dismissed = 0
               AND JSON_UNQUOTE(JSON_EXTRACT(data, '$.from_user_id')) = ?",
            [$toUserId, (string)$fromUserId]
        );
        foreach ($rows as $r) {
            $this->markRead((int)$r['id'], $toUserId);
            $this->execute(
                'UPDATE notifications SET is_dismissed = 1 WHERE id = ?',
                [(int)$r['id']]
            );
        }
    }

    private function normalizeRow(array $row): array
    {
        $data = $row['data'] ?? '{}';
        if (is_string($data)) {
            $data = json_decode($data, true) ?: [];
        }
        $row['data'] = $data;
        $row['payload'] = $data; // совместимость с UI
        $row['event_type'] = $row['type'] ?? '';
        $row['is_read'] = (int)($row['is_read'] ?? 0);
        $row['is_dismissed'] = (int)($row['is_dismissed'] ?? 0);
        $row['claimed_by'] = isset($row['claimed_by']) && $row['claimed_by'] !== null
            ? (int)$row['claimed_by'] : null;
        $row['id'] = (int)$row['id'];
        return $row;
    }
}
