<?php
namespace App\Models;

use Core\Model;

class Reaction extends Model
{
    /** Допустимые типы (расширяемо) */
    public static function allowedTypes(): array
    {
        return ['like', 'love', 'laugh', 'wow', 'sad', 'angry'];
    }

    /**
     * Toggle: если такая реакция уже есть — снять, иначе поставить.
     * Один тип на пользователя на пост (UNIQUE post_id,user_id,type).
     * @return array{ok:bool, active:bool, counts:array<string,int>, mine:array<string,bool>}
     */
    public function toggle(int $postId, int $userId, string $type): array
    {
        $type = strtolower(trim($type));
        if (!in_array($type, self::allowedTypes(), true)) {
            return ['ok' => false, 'active' => false, 'counts' => [], 'mine' => []];
        }

        $exists = $this->findOne(
            'SELECT id FROM reactions WHERE post_id = ? AND user_id = ? AND type = ? LIMIT 1',
            [$postId, $userId, $type]
        );

        if ($exists) {
            $this->execute(
                'DELETE FROM reactions WHERE post_id = ? AND user_id = ? AND type = ?',
                [$postId, $userId, $type]
            );
            $active = false;
        } else {
            $this->execute(
                'INSERT INTO reactions (post_id, user_id, type) VALUES (?, ?, ?)',
                [$postId, $userId, $type]
            );
            $active = true;
        }

        return [
            'ok'     => true,
            'active' => $active,
            'counts' => $this->countsForPost($postId),
            'mine'   => $this->mineForPost($postId, $userId),
        ];
    }

    /** @return array<string,int> type => count */
    public function countsForPost(int $postId): array
    {
        $rows = $this->findMany(
            'SELECT type, COUNT(*) AS c FROM reactions WHERE post_id = ? GROUP BY type',
            [$postId]
        );
        $out = [];
        foreach ($rows as $r) {
            $out[(string)$r['type']] = (int)$r['c'];
        }
        return $out;
    }

    /** @return array<string,bool> */
    public function mineForPost(int $postId, int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }
        $rows = $this->findMany(
            'SELECT type FROM reactions WHERE post_id = ? AND user_id = ?',
            [$postId, $userId]
        );
        $out = [];
        foreach ($rows as $r) {
            $out[(string)$r['type']] = true;
        }
        return $out;
    }

    /**
     * Пакетно для списка постов.
     * @param int[] $postIds
     * @return array{counts: array<int,array<string,int>>, mine: array<int,array<string,bool>>}
     */
    public function forPosts(array $postIds, int $userId = 0): array
    {
        $postIds = array_values(array_filter(array_map('intval', $postIds)));
        if ($postIds === []) {
            return ['counts' => [], 'mine' => []];
        }

        $ph = implode(',', array_fill(0, count($postIds), '?'));
        $rows = $this->findMany(
            "SELECT post_id, type, COUNT(*) AS c FROM reactions WHERE post_id IN ($ph) GROUP BY post_id, type",
            $postIds
        );
        $counts = [];
        foreach ($rows as $r) {
            $pid = (int)$r['post_id'];
            $counts[$pid][(string)$r['type']] = (int)$r['c'];
        }

        $mine = [];
        if ($userId > 0) {
            $params = $postIds;
            $params[] = $userId;
            $mrows = $this->findMany(
                "SELECT post_id, type FROM reactions WHERE post_id IN ($ph) AND user_id = ?",
                $params
            );
            foreach ($mrows as $r) {
                $mine[(int)$r['post_id']][(string)$r['type']] = true;
            }
        }

        return ['counts' => $counts, 'mine' => $mine];
    }

    /** Сколько реакций получили посты пользователя */
    public function countReceivedByUser(int $userId): int
    {
        $row = $this->findOne(
            "SELECT COUNT(*) AS c
             FROM reactions r
             JOIN posts p ON p.id = r.post_id
             WHERE p.user_id = ?",
            [$userId]
        );
        return (int)($row['c'] ?? 0);
    }

    /** Сколько реакций поставил сам пользователь */
    public function countGivenByUser(int $userId): int
    {
        $row = $this->findOne(
            "SELECT COUNT(*) AS c FROM reactions WHERE user_id = ?",
            [$userId]
        );
        return (int)($row['c'] ?? 0);
    }
}
