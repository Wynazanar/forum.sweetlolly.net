<?php
namespace App\Models;

use Core\Model;

class Post extends Model
{
    /**
     * Все посты темы по slug (+ информация о цитируемом посте)
     */
    public function findByThread(string $slug): array
    {
        return $this->findMany(
            "SELECT 
                p.*,
                u.username,
                u.avatar,
                u.role_id,
                u.posts_count AS user_posts_count,
                r.name AS role_name,
                rp.content AS reply_to_content,
                ru.username AS reply_to_username
             FROM posts p
             JOIN users u ON u.id = p.user_id
             JOIN threads t ON t.id = p.thread_id
             LEFT JOIN roles r ON r.id = u.role_id
             LEFT JOIN posts rp ON rp.id = p.reply_to_post_id
             LEFT JOIN users ru ON ru.id = rp.user_id
             WHERE t.slug = ?
               AND COALESCE(p.status, 'published') NOT IN ('hidden', 'rejected', 'draft')
             ORDER BY p.created_at ASC",
            [$slug]
        );
    }

    public function findById(int $id): ?array
    {
        return $this->findOne(
            'SELECT p.*, u.username FROM posts p JOIN users u ON u.id = p.user_id WHERE p.id = ? LIMIT 1',
            [$id]
        );
    }

    public function bumpViews(int $threadId): void
    {
        $this->execute('UPDATE threads SET views = views + 1 WHERE id = ?', [$threadId]);
    }

    /**
     * Дерево постов с вложенностью максимум 2 уровня.
     *
     * depth 0 — корень
     * depth 1 — ответ на корень
     * depth 2 — ответ на ответ
     * глубже → вешаем на ближайшего предка depth 1 (плоско на 2-м уровне),
     * reply_to_* сохраняем для подписи «→ Nick».
     */
    public function buildTree(array $posts): array
    {
        $indexed = [];
        foreach ($posts as $post) {
            $post['children'] = [];
            $indexed[(int)$post['id']] = $post;
        }

        $tree = [];
        $nodeRefs = [];   // id => &post in tree structure
        $depthMap = [];   // id => depth
        $parentMap = [];  // id => parent id in tree (after clamp)

        foreach ($indexed as $id => &$post) {
            $rawParent = !empty($post['reply_to_post_id']) ? (int)$post['reply_to_post_id'] : 0;

            if ($rawParent <= 0 || !isset($indexed[$rawParent])) {
                $post['children'] = [];
                $tree[] = &$post;
                $nodeRefs[$id] = &$post;
                $depthMap[$id] = 0;
                $parentMap[$id] = 0;
                continue;
            }

            // Родитель ещё может не быть в nodeRefs — отложим
            $post['_raw_parent'] = $rawParent;
        }
        unset($post);

        // Несколько проходов, пока не разложим всех (порядок в теме = created_at ASC обычно)
        $pending = true;
        $guard = 0;
        while ($pending && $guard++ < 100) {
            $pending = false;
            foreach ($indexed as $id => &$post) {
                if (!isset($post['_raw_parent'])) {
                    continue;
                }
                $rawParent = (int)$post['_raw_parent'];
                if (!isset($nodeRefs[$rawParent])) {
                    $pending = true;
                    continue;
                }

                $attachId = $rawParent;
                $parentDepth = (int)$depthMap[$rawParent];

                // Уже depth 2 у родителя → не углубляем, ищем предка с depth 1
                if ($parentDepth >= 2) {
                    $climb = $rawParent;
                    $climbGuard = 0;
                    while ($climbGuard++ < 50) {
                        $pId = (int)($parentMap[$climb] ?? 0);
                        if ($pId <= 0 || !isset($depthMap[$pId])) {
                            break;
                        }
                        if ($depthMap[$pId] === 1) {
                            $attachId = $pId;
                            break;
                        }
                        if ($depthMap[$pId] === 0) {
                            $attachId = $climb; // sibling under root's child path
                            break;
                        }
                        $climb = $pId;
                    }
                }

                $newDepth = (int)$depthMap[$attachId] + 1;
                if ($newDepth > 2) {
                    // safety clamp
                    $newDepth = 2;
                    // attach under depth-1 ancestor of attachId
                    $climb = $attachId;
                    while (isset($depthMap[$climb]) && $depthMap[$climb] > 1) {
                        $climb = (int)($parentMap[$climb] ?? 0);
                        if ($climb <= 0) break;
                    }
                    if ($climb > 0 && isset($nodeRefs[$climb])) {
                        $attachId = $climb;
                        $newDepth = (int)$depthMap[$attachId] + 1;
                    }
                }

                $post['children'] = [];
                $nodeRefs[$attachId]['children'][] = &$post;
                $nodeRefs[$id] = &$post;
                $depthMap[$id] = $newDepth;
                $parentMap[$id] = $attachId;
                unset($post['_raw_parent']);
            }
            unset($post);
        }

        // Хвосты без родителя (битые reply_to) — в корень
        foreach ($indexed as $id => &$post) {
            if (isset($post['_raw_parent'])) {
                unset($post['_raw_parent']);
                $post['children'] = [];
                $tree[] = &$post;
            }
        }
        unset($post);

        $sortChildren = static function (&$nodes) use (&$sortChildren) {
            if (!$nodes) return;
            usort($nodes, static function ($a, $b) {
                return strcmp((string)($a['created_at'] ?? ''), (string)($b['created_at'] ?? ''));
            });
            foreach ($nodes as &$n) {
                if (!empty($n['children'])) {
                    $sortChildren($n['children']);
                }
            }
            unset($n);
        };
        $sortChildren($tree);

        return $tree;
    }

    /**
     * Информация о теме по slug
     */
    public function getThreadBySlug(string $slug): ?array
    {
        return $this->findOne(
            "SELECT t.*, 
                    u.username AS author_name,
                    c.title AS category_title
             FROM threads t
             JOIN users u ON u.id = t.user_id
             JOIN categories c ON c.id = t.category_id
             WHERE t.slug = ?
             LIMIT 1",
            [$slug]
        );
    }

    /**
     * Создание нового поста (обычного или ответа на другой пост)
     */
    public function createPost(
        int $threadId,
        int $userId,
        string $content,
        ?int $replyToPostId = null,
        ?array $contentBlocks = null,
        ?string $contentHtml = null,
        string $status = 'published',
        bool $isFirst = false
    ): int {
        $this->execute(
            "INSERT INTO posts (thread_id, user_id, reply_to_post_id, content, content_html, content_blocks, is_first, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            [
                $threadId,
                $userId,
                $replyToPostId,
                $content,
                $contentHtml,
                $contentBlocks !== null ? json_encode($contentBlocks, JSON_UNESCAPED_UNICODE) : null,
                $isFirst ? 1 : 0,
                $status,
            ]
        );

        $postId = (int) $this->lastInsertId();

        // Обновляем счётчики темы
        $this->execute(
            "UPDATE threads 
             SET posts_count = posts_count + 1,
                 last_post_id = ?,
                 last_post_at = NOW(),
                 updated_at = NOW()
             WHERE id = ?",
            [$postId, $threadId]
        );

        // Увеличиваем счётчик постов пользователя
        $this->execute(
            "UPDATE users SET posts_count = posts_count + 1 WHERE id = ?",
            [$userId]
        );

        return $postId;
    }

    public function findFirstByThreadId(int $threadId): ?array
    {
        return $this->findOne(
            "SELECT * FROM posts
             WHERE thread_id = ? AND is_first = 1
             ORDER BY id ASC
             LIMIT 1",
            [$threadId]
        ) ?: $this->findOne(
            "SELECT * FROM posts WHERE thread_id = ? ORDER BY id ASC LIMIT 1",
            [$threadId]
        );
    }

    public function updateContent(
        int $postId,
        string $content,
        array $blocks,
        string $html,
        string $status = 'published',
        ?int $editedBy = null
    ): bool {
        $this->execute(
            "UPDATE posts SET
                content = ?,
                content_html = ?,
                content_blocks = ?,
                status = ?,
                edited_by = ?,
                updated_at = NOW()
             WHERE id = ?",
            [
                $content,
                $html,
                json_encode($blocks, JSON_UNESCAPED_UNICODE),
                $status,
                $editedBy,
                $postId,
            ]
        );
        return true;
    }

    public function countByUser(int $userId): int
    {
        $row = $this->findOne(
            "SELECT COUNT(*) AS c FROM posts
             WHERE user_id = ?
               AND COALESCE(status, 'published') = 'published'",
            [$userId]
        );
        return (int)($row['c'] ?? 0);
    }

    /**
     * Сообщения пользователя (не черновики).
     * @return array{items: array, total: int, page: int, pages: int}
     */
    public function findByUser(int $userId, int $page = 1, int $perPage = 12): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(50, $perPage));
        $offset = ($page - 1) * $perPage;

        $totalRow = $this->findOne(
            "SELECT COUNT(*) AS c FROM posts p
             JOIN threads t ON t.id = p.thread_id
             WHERE p.user_id = ?
               AND COALESCE(p.status, 'published') = 'published'
               AND COALESCE(t.status, 'published') = 'published'
               AND COALESCE(t.is_hidden, 0) = 0",
            [$userId]
        );
        $total = (int)($totalRow['c'] ?? 0);
        $pages = max(1, (int)ceil($total / $perPage));

        $items = $this->findMany(
            "SELECT p.id, p.content, p.created_at, p.thread_id,
                    t.title AS thread_title, t.slug AS thread_slug,
                    c.title AS category_title, c.slug AS category_slug
             FROM posts p
             JOIN threads t ON t.id = p.thread_id
             JOIN categories c ON c.id = t.category_id
             WHERE p.user_id = ?
               AND COALESCE(p.status, 'published') = 'published'
               AND COALESCE(t.status, 'published') = 'published'
               AND COALESCE(t.is_hidden, 0) = 0
             ORDER BY p.created_at DESC
             LIMIT ? OFFSET ?",
            [$userId, $perPage, $offset]
        );

        foreach ($items as &$it) {
            $plain = trim(strip_tags((string)($it['content'] ?? '')));
            $it['excerpt'] = mb_strlen($plain) > 160 ? mb_substr($plain, 0, 157) . '…' : $plain;
        }
        unset($it);

        return [
            'items' => $items,
            'total' => $total,
            'page'  => $page,
            'pages' => $pages,
        ];
    }

    /**
     * Лента активности: создание тем + ответы.
     * Первый пост темы помечается как type=thread.
     * @return array{items: array, total: int}
     */
    public function findActivityByUser(int $userId, int $page = 1, int $limit = 40): array
    {
        $limit = max(1, min(100, $limit));

        $rows = $this->findMany(
            "SELECT p.id, p.content, p.created_at, p.thread_id, p.reply_to_post_id,
                    t.title AS thread_title, t.slug AS thread_slug, t.user_id AS thread_author_id,
                    c.title AS category_title, c.slug AS category_slug,
                    (
                        SELECT MIN(p2.id) FROM posts p2
                        WHERE p2.thread_id = p.thread_id
                          AND COALESCE(p2.status, 'published') = 'published'
                    ) AS first_post_id
             FROM posts p
             JOIN threads t ON t.id = p.thread_id
             JOIN categories c ON c.id = t.category_id
             WHERE p.user_id = ?
               AND COALESCE(p.status, 'published') = 'published'
               AND COALESCE(t.status, 'published') = 'published'
               AND COALESCE(t.is_hidden, 0) = 0
             ORDER BY p.created_at DESC
             LIMIT ?",
            [$userId, $limit]
        );

        $items = [];
        foreach ($rows as $r) {
            $isFirst = (int)($r['first_post_id'] ?? 0) === (int)$r['id']
                && (int)($r['thread_author_id'] ?? 0) === $userId;

            $plain = trim(strip_tags((string)($r['content'] ?? '')));
            $excerpt = mb_strlen($plain) > 180 ? mb_substr($plain, 0, 177) . '…' : $plain;

            $items[] = [
                'type'           => $isFirst ? 'thread' : 'post',
                'post_id'        => (int)$r['id'],
                'thread_id'      => (int)$r['thread_id'],
                'thread_title'   => $r['thread_title'] ?? '',
                'thread_slug'    => $r['thread_slug'] ?? '',
                'category_title' => $r['category_title'] ?? '',
                'category_slug'  => $r['category_slug'] ?? '',
                'excerpt'        => $excerpt,
                'created_at'     => $r['created_at'] ?? null,
                'is_reply'       => !empty($r['reply_to_post_id']),
            ];
        }

        return [
            'items' => $items,
            'total' => count($items),
        ];
    }
}
