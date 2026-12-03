<?php
namespace App\Services;

use App\Models\Thread;
use App\Models\Post;
use App\Models\User;
use Core\Model;

/**
 * Поиск по темам, сообщениям и игрокам.
 * LIKE + сниппеты + подсветка (без зависимости от FULLTEXT).
 */
class SearchService
{
    private const MIN_LEN = 2;
    private const MAX_Q   = 120;

    /**
     * @return array{
     *   q: string,
     *   type: string,
     *   threads: array{items: array, total: int},
     *   posts: array{items: array, total: int},
     *   users: array{items: array, total: int},
     *   total: int
     * }
     */
    public function search(
        string $q,
        string $type = 'all',
        int $page = 1,
        int $perPage = 12,
        ?int $categoryId = null
    ): array {
        $q = $this->normalizeQuery($q);
        $type = in_array($type, ['all', 'threads', 'posts', 'users'], true) ? $type : 'all';
        $page = max(1, $page);
        $perPage = max(1, min(30, $perPage));

        $empty = [
            'q'       => $q,
            'type'    => $type,
            'threads' => ['items' => [], 'total' => 0],
            'posts'   => ['items' => [], 'total' => 0],
            'users'   => ['items' => [], 'total' => 0],
            'total'   => 0,
        ];

        if (mb_strlen($q) < self::MIN_LEN) {
            return $empty;
        }

        $threads = ['items' => [], 'total' => 0];
        $posts   = ['items' => [], 'total' => 0];
        $users   = ['items' => [], 'total' => 0];

        if ($type === 'all' || $type === 'threads') {
            $threads = $this->searchThreads($q, $page, $perPage, $categoryId);
        }
        if ($type === 'all' || $type === 'posts') {
            $posts = $this->searchPosts($q, $page, $perPage, $categoryId);
        }
        if (($type === 'all' || $type === 'users') && $categoryId === null) {
            $users = $this->searchUsers($q, $page, $perPage);
        }

        // На вкладке «всё» режем выдачу, чтобы карточка не раздувалась
        if ($type === 'all') {
            $threads['items'] = array_slice($threads['items'], 0, 5);
            $posts['items']   = array_slice($posts['items'], 0, 5);
            $users['items']   = array_slice($users['items'], 0, 5);
        }

        return [
            'q'       => $q,
            'type'    => $type,
            'threads' => $threads,
            'posts'   => $posts,
            'users'   => $users,
            'total'   => (int)$threads['total'] + (int)$posts['total'] + (int)$users['total'],
        ];
    }

    /**
     * Компактный ответ для live-поиска (палитра).
     * @return array{q:string, items: array<int, array>}
     */
    public function suggest(string $q, int $limit = 8): array
    {
        $q = $this->normalizeQuery($q);
        if (mb_strlen($q) < self::MIN_LEN) {
            return ['q' => $q, 'items' => []];
        }

        $limit = max(3, min(12, $limit));
        $per = max(2, (int)ceil($limit / 3));

        $threads = $this->searchThreads($q, 1, $per);
        $posts   = $this->searchPosts($q, 1, $per);
        $users   = $this->searchUsers($q, 1, $per);

        $items = [];
        foreach ($threads['items'] as $t) {
            $items[] = [
                'kind'    => 'thread',
                'title'   => $t['title'],
                'title_html' => $t['title_html'] ?? $this->escape($t['title']),
                'meta'    => ($t['category_title'] ?? '') . ' · ' . ($t['author_name'] ?? ''),
                'url'     => '/forums/' . rawurlencode((string)$t['slug']),
                'icon'    => 'thread',
            ];
        }
        foreach ($posts['items'] as $p) {
            $items[] = [
                'kind'    => 'post',
                'title'   => $p['thread_title'],
                'title_html' => $p['thread_title_html'] ?? $this->escape($p['thread_title']),
                'meta'    => $this->plainSnippet($p['snippet'] ?? '', 80),
                'url'     => '/forums/' . rawurlencode((string)$p['thread_slug']) . '#post-' . (int)$p['id'],
                'icon'    => 'post',
            ];
        }
        foreach ($users['items'] as $u) {
            $items[] = [
                'kind'    => 'user',
                'title'   => $u['username'],
                'title_html' => $u['username_html'] ?? $this->escape($u['username']),
                'meta'    => $u['role_label'] ?? 'Игрок',
                'url'     => '/profile/' . rawurlencode((string)$u['username']),
                'icon'    => 'user',
                'avatar'  => $u['avatar_url'] ?? null,
            ];
        }

        // Слегка перемешаем по релевантности: точное совпадение ника/заголовка выше
        usort($items, function ($a, $b) use ($q) {
            return $this->scoreItem($b, $q) <=> $this->scoreItem($a, $q);
        });

        return [
            'q'     => $q,
            'items' => array_slice($items, 0, $limit),
        ];
    }

    private function scoreItem(array $item, string $q): int
    {
        $title = mb_strtolower((string)($item['title'] ?? ''));
        $ql = mb_strtolower($q);
        $score = 0;
        if ($title === $ql) {
            $score += 100;
        } elseif (str_starts_with($title, $ql)) {
            $score += 50;
        } elseif (str_contains($title, $ql)) {
            $score += 20;
        }
        $score += match ($item['kind'] ?? '') {
            'user'   => 5,
            'thread' => 3,
            default  => 1,
        };
        return $score;
    }

    /** @return array{items: array, total: int} */
    private function searchThreads(string $q, int $page, int $perPage, ?int $categoryId = null): array
    {
        $model = new class extends Model {
            public function many(string $sql, array $p = []): array { return $this->findMany($sql, $p); }
            public function one(string $sql, array $p = []): ?array { return $this->findOne($sql, $p); }
        };

        $like = '%' . $this->likeEscape($q) . '%';
        $where = [
            "COALESCE(t.status, 'published') = 'published'",
            'COALESCE(t.is_hidden, 0) = 0',
            '(t.title LIKE ? OR t.slug LIKE ?)',
        ];
        $params = [$like, $like];

        if ($categoryId && $categoryId > 0) {
            $where[] = 't.category_id = ?';
            $params[] = $categoryId;
        }

        $whereSql = implode(' AND ', $where);
        $totalRow = $model->one("SELECT COUNT(*) AS c FROM threads t WHERE $whereSql", $params);
        $total = (int)($totalRow['c'] ?? 0);

        $offset = ($page - 1) * $perPage;
        $items = $model->many(
            "SELECT t.id, t.title, t.slug, t.posts_count, t.views, t.created_at, t.last_post_at,
                    t.is_sticky, t.is_locked,
                    c.title AS category_title, c.slug AS category_slug,
                    u.username AS author_name, u.avatar AS author_avatar
             FROM threads t
             JOIN categories c ON c.id = t.category_id
             JOIN users u ON u.id = t.user_id
             WHERE $whereSql
             ORDER BY
                CASE WHEN t.title LIKE ? THEN 0 ELSE 1 END,
                COALESCE(t.last_post_at, t.created_at) DESC
             LIMIT ? OFFSET ?",
            array_merge($params, [$this->likeEscape($q) . '%', $perPage, $offset])
        );

        foreach ($items as &$it) {
            $it['title_html'] = $this->highlight((string)$it['title'], $q);
            $it['url'] = '/forums/' . rawurlencode((string)$it['slug']);
        }
        unset($it);

        return ['items' => $items, 'total' => $total];
    }

    /** @return array{items: array, total: int} */
    private function searchPosts(string $q, int $page, int $perPage, ?int $categoryId = null): array
    {
        $model = new class extends Model {
            public function many(string $sql, array $p = []): array { return $this->findMany($sql, $p); }
            public function one(string $sql, array $p = []): ?array { return $this->findOne($sql, $p); }
        };

        $like = '%' . $this->likeEscape($q) . '%';
        $where = [
            "COALESCE(p.status, 'published') = 'published'",
            "COALESCE(t.status, 'published') = 'published'",
            'COALESCE(t.is_hidden, 0) = 0',
            'p.content LIKE ?',
        ];
        $params = [$like];

        if ($categoryId && $categoryId > 0) {
            $where[] = 't.category_id = ?';
            $params[] = $categoryId;
        }

        $whereSql = implode(' AND ', $where);
        $totalRow = $model->one(
            "SELECT COUNT(*) AS c
             FROM posts p
             JOIN threads t ON t.id = p.thread_id
             WHERE $whereSql",
            $params
        );
        $total = (int)($totalRow['c'] ?? 0);

        $offset = ($page - 1) * $perPage;
        $items = $model->many(
            "SELECT p.id, p.content, p.created_at, p.thread_id,
                    t.title AS thread_title, t.slug AS thread_slug,
                    c.title AS category_title,
                    u.username AS author_name, u.avatar AS author_avatar
             FROM posts p
             JOIN threads t ON t.id = p.thread_id
             JOIN categories c ON c.id = t.category_id
             JOIN users u ON u.id = p.user_id
             WHERE $whereSql
             ORDER BY p.created_at DESC
             LIMIT ? OFFSET ?",
            array_merge($params, [$perPage, $offset])
        );

        foreach ($items as &$it) {
            $plain = $this->plainFromContent((string)($it['content'] ?? ''));
            $snippet = $this->snippetAround($plain, $q, 160);
            $it['snippet'] = $snippet;
            $it['snippet_html'] = $this->highlight($snippet, $q);
            $it['thread_title_html'] = $this->highlight((string)$it['thread_title'], $q);
            $it['url'] = '/forums/' . rawurlencode((string)$it['thread_slug']) . '#post-' . (int)$it['id'];
            unset($it['content']);
        }
        unset($it);

        return ['items' => $items, 'total' => $total];
    }

    /** @return array{items: array, total: int} */
    private function searchUsers(string $q, int $page, int $perPage): array
    {
        $model = new class extends Model {
            public function many(string $sql, array $p = []): array { return $this->findMany($sql, $p); }
            public function one(string $sql, array $p = []): ?array { return $this->findOne($sql, $p); }
        };

        $like = '%' . $this->likeEscape($q) . '%';
        $where = "u.username LIKE ? AND COALESCE(u.is_active, 1) = 1 AND COALESCE(u.is_banned, 0) = 0";
        $params = [$like];

        $totalRow = $model->one("SELECT COUNT(*) AS c FROM users u WHERE $where", $params);
        $total = (int)($totalRow['c'] ?? 0);

        $offset = ($page - 1) * $perPage;
        $items = $model->many(
            "SELECT u.id, u.username, u.avatar, u.posts_count, u.created_at, u.last_seen,
                    r.name AS role_name
             FROM users u
             LEFT JOIN roles r ON r.id = u.role_id
             WHERE $where
             ORDER BY
                CASE WHEN u.username LIKE ? THEN 0 ELSE 1 END,
                u.posts_count DESC
             LIMIT ? OFFSET ?",
            array_merge($params, [$this->likeEscape($q) . '%', $perPage, $offset])
        );

        $role = new \App\Models\Role();
        foreach ($items as &$it) {
            $nick = (string)$it['username'];
            $it['username_html'] = $this->highlight($nick, $q);
            $it['role_label'] = $role->label((string)($it['role_name'] ?? 'user'));
            $av = (string)($it['avatar'] ?? '');
            $it['avatar_url'] = function_exists('avatar_url')
                ? avatar_url($av !== '' ? $av : null, $nick)
                : ('https://nmsr.nickac.dev/bust/' . rawurlencode($nick));
            $it['url'] = '/profile/' . rawurlencode($nick);
        }
        unset($it);

        return ['items' => $items, 'total' => $total];
    }

    private function normalizeQuery(string $q): string
    {
        $q = trim(preg_replace('/\s+/u', ' ', $q) ?? '');
        if (mb_strlen($q) > self::MAX_Q) {
            $q = mb_substr($q, 0, self::MAX_Q);
        }
        return $q;
    }

    private function likeEscape(string $s): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $s);
    }

    private function escape(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }

    private function plainFromContent(string $content): string
    {
        $plain = strip_tags($content);
        $plain = html_entity_decode($plain, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plain = preg_replace('/\s+/u', ' ', $plain) ?? $plain;
        return trim($plain);
    }

    private function plainSnippet(string $s, int $max): string
    {
        $s = trim(preg_replace('/\s+/u', ' ', strip_tags($s)) ?? '');
        return mb_strlen($s) > $max ? mb_substr($s, 0, $max - 1) . '…' : $s;
    }

    private function snippetAround(string $text, string $q, int $radius = 160): string
    {
        if ($text === '') {
            return '';
        }
        $pos = mb_stripos($text, $q);
        if ($pos === false) {
            return mb_strlen($text) > $radius
                ? mb_substr($text, 0, $radius - 1) . '…'
                : $text;
        }
        $start = max(0, $pos - (int)($radius / 3));
        $snippet = mb_substr($text, $start, $radius);
        if ($start > 0) {
            $snippet = '…' . $snippet;
        }
        if ($start + $radius < mb_strlen($text)) {
            $snippet .= '…';
        }
        return $snippet;
    }

    /** Подсветка вхождений (регистронезависимо), безопасный HTML */
    public function highlight(string $text, string $q): string
    {
        $escaped = $this->escape($text);
        if ($q === '' || mb_strlen($q) < self::MIN_LEN) {
            return $escaped;
        }
        $qEsc = preg_quote($q, '/');
        return preg_replace(
            '/(' . $qEsc . ')/iu',
            '<mark class="search-hl">$1</mark>',
            $escaped
        ) ?? $escaped;
    }

    public function logQuery(string $q, int $hits = 0): void
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return;
        }
        $model = new class extends \Core\Model {
            public function run(string $sql, array $p = []): void { $this->execute($sql, $p); }
            public function one(string $sql, array $p = []): ?array { return $this->findOne($sql, $p); }
            public function many(string $sql, array $p = []): array { return $this->findMany($sql, $p); }
        };
        try {
            $model->run(
                "CREATE TABLE IF NOT EXISTS search_queries (
                    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    query VARCHAR(120) NOT NULL,
                    hits INT NOT NULL DEFAULT 0,
                    times INT UNSIGNED NOT NULL DEFAULT 1,
                    last_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY uq_query (query)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
            $model->run(
                "INSERT INTO search_queries (query, hits, times) VALUES (?, ?, 1)
                 ON DUPLICATE KEY UPDATE times = times + 1, hits = VALUES(hits), last_at = CURRENT_TIMESTAMP",
                [mb_substr($q, 0, 120), $hits]
            );
        } catch (\Throwable $e) {
        }
    }

    /** @return array<int, array{query:string, times:int}> */
    public function popularQueries(int $limit = 8): array
    {
        $model = new class extends \Core\Model {
            public function many(string $sql, array $p = []): array { return $this->findMany($sql, $p); }
        };
        try {
            return $model->many(
                "SELECT query, times FROM search_queries
                 WHERE times > 1
                 ORDER BY times DESC, last_at DESC
                 LIMIT ?",
                [max(1, min(20, $limit))]
            );
        } catch (\Throwable $e) {
            return [];
        }
    }
}
