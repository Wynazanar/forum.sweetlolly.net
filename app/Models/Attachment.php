<?php
namespace App\Models;

use Core\Model;

class Attachment extends Model
{
    public function findById(int $id): ?array
    {
        return $this->findOne("SELECT * FROM attachments WHERE id = ?", [$id]);
    }

    public function findByTarget(string $type, int $targetId): array
    {
        return $this->findMany(
            "SELECT * FROM attachments
             WHERE target_type = ? AND target_id = ?
             ORDER BY id ASC",
            [$type, $targetId]
        );
    }

    public function create(array $data): int
    {
        $this->execute(
            "INSERT INTO attachments
                (target_type, target_id, field_key, user_id, original_name, stored_name, path, size, mime_type, meta)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $data['target_type'],
                (int)$data['target_id'],
                $data['field_key'] ?? null,
                (int)$data['user_id'],
                $data['original_name'],
                $data['stored_name'],
                $data['path'],
                (int)$data['size'],
                $data['mime_type'],
                isset($data['meta']) ? json_encode($data['meta'], JSON_UNESCAPED_UNICODE) : null,
            ]
        );
        $id = (int)$this->lastInsertId();
        if (!empty($data['content_hash'])) {
            try {
                $this->execute('UPDATE attachments SET content_hash = ? WHERE id = ?', [$data['content_hash'], $id]);
            } catch (\Throwable $e) {
            }
        }
        return $id;
    }

    public function findByHash(string $hash): ?array
    {
        if ($hash === '') {
            return null;
        }
        try {
            return $this->findOne(
                'SELECT * FROM attachments WHERE content_hash = ? ORDER BY id ASC LIMIT 1',
                [$hash]
            );
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function findOne(string $sql, array $params = []): ?array
    {
        return parent::findOne($sql, $params);
    }

    public function findMany(string $sql, array $params = []): array
    {
        return parent::findMany($sql, $params);
    }

    public function execute(string $sql, array $params = []): bool
    {
        return parent::execute($sql, $params);
    }

    public function deleteById(int $id): bool
    {
        $this->execute("DELETE FROM attachments WHERE id = ?", [$id]);
        return $this->affectedRows() >= 0;
    }
}
