<?php
namespace App\Controllers;

use Core\Controller;
use App\Models\Post;
use App\Models\Reaction;
use App\Models\Report;
use App\Models\ThreadRead;
use App\Models\ThreadSubscription;
use App\Services\ContentBlocksService;
use App\Services\ContentModerationService;
use App\Services\AuthService;
use App\Services\ActivityLogService;
use App\Services\NotificationService;
use App\Services\ThreadService;

class ThreadController extends Controller
{
    public function show($params)
    {
        $postModel = new Post();

        $slug = trim(urldecode($params['thread'] ?? ''));

        if ($slug === '') {
            return $this->error(404);
        }

        $thread = $postModel->getThreadBySlug($slug);

        if (!$thread) {
            return $this->error(404);
        }

        $viewerId = AuthService::check() ? (int)(AuthService::user()['id'] ?? 0) : 0;
        $isMod = AuthService::check() && (
            AuthService::can('lock_thread') || AuthService::can('threads.moderate') || AuthService::hasRole('admin')
        );

        $canViewDrafts = AuthService::can('threads.view_drafts') || AuthService::can('discussions.view_drafts') || AuthService::hasRole('admin');
        $tStatus = $thread['status'] ?? 'published';
        if ($tStatus === 'draft' && $viewerId !== (int)$thread['user_id'] && !$canViewDrafts) {
            return $this->error(404);
        }
        if ($tStatus === 'pending' && $viewerId !== (int)$thread['user_id'] && !$isMod) {
            return $this->error(404);
        }
        if ($tStatus === 'rejected' && $viewerId !== (int)$thread['user_id'] && !$isMod) {
            return $this->error(404);
        }

        $posts = $postModel->findByThread($slug);
        $blocksSvc = new ContentBlocksService();

        $posts = array_values(array_filter($posts, function ($p) use ($viewerId, $isMod, $canViewDrafts) {
            $st = $p['status'] ?? 'published';
            if ($st === 'published') return true;
            if ($isMod && $st === 'pending') return true;
            if ($st === 'draft' && $canViewDrafts) return true;
            if ($viewerId > 0 && (int)($p['user_id'] ?? 0) === $viewerId) return true;
            return false;
        }));

        foreach ($posts as &$post) {
            $html = $post['content_html'] ?? '';
            if ($html === null || $html === '') {
                $blocks = $post['content_blocks'] ?? null;
                if (is_string($blocks)) {
                    $blocks = json_decode($blocks, true) ?: [];
                }
                if (is_array($blocks) && $blocks !== []) {
                    $html = $blocksSvc->toHtml($blocks);
                } else {
                    $html = $blocksSvc->toHtml($blocksSvc->fromPlainText((string)($post['content'] ?? '')));
                }
            }
            $post['body_html'] = $html;
        }
        unset($post);

        // Реакции пакетом
        $ids = array_map(static fn($p) => (int)$p['id'], $posts);
        $reactData = (new Reaction())->forPosts($ids, $viewerId);
        foreach ($posts as &$post) {
            $pid = (int)$post['id'];
            $post['reaction_counts'] = $reactData['counts'][$pid] ?? [];
            $post['my_reactions'] = $reactData['mine'][$pid] ?? [];
        }
        unset($post);

        $tree = $postModel->buildTree($posts);

        // Просмотры: раз в сессию на тему
        $threadId = (int)$thread['id'];
        $viewKey = 'viewed_thread_' . $threadId;
        if (empty($_SESSION[$viewKey])) {
            $postModel->bumpViews($threadId);
            $_SESSION[$viewKey] = 1;
            $thread['views'] = (int)($thread['views'] ?? 0) + 1;
        }

        // thread_reads: одна строка user×thread
        if ($viewerId > 0 && $ids !== []) {
            $maxPostId = max($ids);
            try {
                (new ThreadRead())->mark($viewerId, $threadId, $maxPostId);
            } catch (\Throwable $e) {
                // таблица может отсутствовать на старых инсталлах
            }
        }

        $this->title = $thread['title'] . ' | SweetLolly Форум';

        $subscribed = false;
        if ($viewerId > 0) {
            try {
                $subscribed = (new ThreadSubscription())->isSubscribed($viewerId, $threadId);
            } catch (\Throwable $e) {
            }
        }

        $canEditOwn = AuthService::check() && (
            AuthService::can('edit_own_post') || AuthService::can('edit_any_post') || AuthService::isAdmin()
        );

        return $this->render('post/index', [
            'thread'       => $thread,
            'posts'        => $tree,
            'viewerId'     => $viewerId,
            'canReply'     => AuthService::check() && empty($thread['is_locked']),
            'canReact'     => AuthService::check() && (AuthService::can('react') || AuthService::isAdmin()),
            'canReport'    => AuthService::check() && (AuthService::can('report') || AuthService::isAdmin()),
            'canEditOwn'   => $canEditOwn,
            'canEditAny'   => AuthService::check() && (AuthService::can('edit_any_post') || AuthService::isAdmin()),
            'subscribed'   => $subscribed,
            'csrf'         => $_SESSION['csrf_token'] ?? '',
        ]);
    }

    public function reply(array $params = [])
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . url('/'));
            exit;
        }

        if (!AuthService::check()) {
            header('Location: ' . url('/login'));
            exit;
        }

        $slug = trim(urldecode($params['thread'] ?? ''));
        $postModel = new Post();
        $thread = $postModel->getThreadBySlug($slug);

        if (!$thread) {
            return $this->error(404);
        }

        if (!empty($thread['is_locked'])) {
            header('Location: ' . url('/forums/' . rawurlencode($slug)) . '?error=locked');
            exit;
        }

        $status = $thread['status'] ?? 'published';
        $uid = (int)(AuthService::user()['id'] ?? 0);
        if ($status === 'draft' && (int)$thread['user_id'] !== $uid) {
            return $this->error(404);
        }
        if ($status === 'pending' && (int)$thread['user_id'] !== $uid && !AuthService::can('lock_thread')) {
            return $this->error(404);
        }

        $blocksSvc = new ContentBlocksService();
        $blocks = $blocksSvc->normalize($_POST['content_blocks'] ?? null);
        if ($blocks === []) {
            $plain = trim((string)($_POST['content'] ?? ''));
            if ($plain !== '') {
                $blocks = $blocksSvc->fromPlainText($plain);
            }
        }

        if ($blocks === []) {
            header('Location: ' . url('/forums/' . rawurlencode($slug)) . '?error=empty');
            exit;
        }

        $plain = '';
        foreach ($blocks as $b) {
            if (($b['type'] ?? '') === 'text') {
                $plain .= ($b['md'] ?? '') . "\n\n";
            }
        }
        $plain = trim($plain) ?: '(вложение)';
        $html = $blocksSvc->toHtml($blocks);

        $replyTo = !empty($_POST['reply_to_post_id']) ? (int)$_POST['reply_to_post_id'] : null;
        if ($replyTo) {
            $parent = $postModel->findById($replyTo);
            if (!$parent || (int)$parent['thread_id'] !== (int)$thread['id']) {
                $replyTo = null;
            }
        }

        $canBypass = AuthService::can('threads.publish')
            || AuthService::can('lock_thread')
            || AuthService::hasRole('admin');
        $mod = new ContentModerationService();
        $check = $mod->checkBlocks($blocks);
        $postStatus = ($canBypass || $check['ok']) ? 'published' : 'pending';

        $newId = $postModel->createPost(
            (int)$thread['id'],
            $uid,
            $plain,
            $replyTo,
            $blocks,
            $html,
            $postStatus,
            false
        );

        if ($postStatus === 'published') {
            try {
                $fromName = (string)(AuthService::user()['username'] ?? 'Игрок');
                $title = (string)($thread['title'] ?? '');
                try {
                    $plainForMention = $plain ?? '';
                    if ($plainForMention === '' && !empty($blocks)) {
                        foreach ($blocks as $b) {
                            if (($b['type'] ?? '') === 'text') {
                                $plainForMention .= ($b['md'] ?? '') . "\n";
                            }
                        }
                    }
                    (new \App\Services\MentionService())->notifyFromPlain(
                        trim($plainForMention),
                        $uid,
                        (string)(AuthService::user()['username'] ?? ''),
                        '/forums/' . rawurlencode((string)($thread['slug'] ?? '')),
                        (string)($thread['title'] ?? '')
                    );
                } catch (\Throwable $e) {
                }

                $subs = (new ThreadSubscription())->subscriberIds((int)$thread['id'], $uid);
                if ($subs) {
                    (new NotificationService())->threadNewPost(
                        $subs,
                        (int)$thread['id'],
                        $slug,
                        $title,
                        $fromName,
                        $newId
                    );
                }
                if ($replyTo) {
                    $parent = $postModel->findById($replyTo);
                    if ($parent && (int)$parent['user_id'] !== $uid) {
                        (new NotificationService())->postReply(
                            (int)$thread['id'],
                            (int)$parent['user_id'],
                            $fromName,
                            $title,
                            $slug
                        );
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        $redir = url('/forums/' . rawurlencode($slug));
        if ($postStatus === 'pending') {
            $redir .= '?mod=pending';
        } else {
            $redir .= '#post-' . $newId;
        }
        header('Location: ' . $redir);
        exit;
    }

    /**
     * POST /forums/:thread/react  body: post_id, type, csrf_token
     */
    public function react(array $params = []): void
    {
        header('Content-Type: application/json; charset=utf-8');

        try {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !AuthService::check()) {
                echo json_encode(['ok' => false, 'error' => 'auth']);
                exit;
            }
            if (!AuthService::can('react') && !AuthService::isAdmin()) {
                echo json_encode(['ok' => false, 'error' => 'forbidden']);
                exit;
            }

            $postId = (int)($_POST['post_id'] ?? 0);
            $type = (string)($_POST['type'] ?? 'like');
            if ($postId <= 0) {
                echo json_encode(['ok' => false, 'error' => 'bad_post']);
                exit;
            }

            $slug = trim(urldecode($params['thread'] ?? ''));
            $postModel = new Post();
            $thread = $postModel->getThreadBySlug($slug);
            $post = $postModel->findById($postId);
            if (!$thread || !$post || (int)$post['thread_id'] !== (int)$thread['id']) {
                echo json_encode(['ok' => false, 'error' => 'not_found']);
                exit;
            }

            $uid = (int)AuthService::user()['id'];
            $result = (new Reaction())->toggle($postId, $uid, $type);
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * POST /forums/:thread/report  body: post_id, reason, description
     */
    public function report(array $params = []): void
    {
        header('Content-Type: application/json; charset=utf-8');

        try {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !AuthService::check()) {
                echo json_encode(['ok' => false, 'error' => 'auth']);
                exit;
            }
            if (!AuthService::can('report') && !AuthService::isAdmin()) {
                echo json_encode(['ok' => false, 'error' => 'forbidden']);
                exit;
            }

            $postId = (int)($_POST['post_id'] ?? 0);
            $reason = trim((string)($_POST['reason'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));

            if ($postId <= 0 || $reason === '') {
                echo json_encode(['ok' => false, 'error' => 'Заполните причину']);
                exit;
            }

            $slug = trim(urldecode($params['thread'] ?? ''));
            $postModel = new Post();
            $thread = $postModel->getThreadBySlug($slug);
            $post = $postModel->findById($postId);
            if (!$thread || !$post || (int)$post['thread_id'] !== (int)$thread['id']) {
                echo json_encode(['ok' => false, 'error' => 'not_found']);
                exit;
            }

            $uid = (int)AuthService::user()['id'];
            if ($uid === (int)$post['user_id']) {
                echo json_encode(['ok' => false, 'error' => 'Нельзя пожаловаться на свой пост']);
                exit;
            }

            $reportModel = new Report();
            $reportModel->ensureSchema();
            $id = $reportModel->createReport($uid, 'post', $postId, $reason, $description !== '' ? $description : null);

            try {
                ActivityLogService::log(
                    $uid,
                    'reported_post',
                    'success',
                    'post',
                    $postId,
                    'Пост #' . $postId,
                    ['reason' => $reason, 'report_id' => $id, 'thread_id' => (int)$thread['id']],
                    $description !== '' ? $description : null
                );
            } catch (\Throwable $e) {
            }

            try {
                $name = (string)(AuthService::user()['username'] ?? '');
                (new NotificationService())->reportCreated($id, $uid, $name, 'пост #' . $postId);
            } catch (\Throwable $e) {
            }

            echo json_encode(['ok' => true, 'id' => $id], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * POST /forums/:thread/edit  body: post_id, content | content_blocks
     */
    public function edit(array $params = []): void
    {
        header('Content-Type: application/json; charset=utf-8');

        try {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !AuthService::check()) {
                echo json_encode(['ok' => false, 'error' => 'auth']);
                exit;
            }

            $postId = (int)($_POST['post_id'] ?? 0);
            $slug = trim(urldecode($params['thread'] ?? ''));
            $postModel = new Post();
            $thread = $postModel->getThreadBySlug($slug);
            $post = $postModel->findById($postId);

            if (!$thread || !$post || (int)$post['thread_id'] !== (int)$thread['id']) {
                echo json_encode(['ok' => false, 'error' => 'not_found']);
                exit;
            }

            if (!empty($thread['is_locked']) && !AuthService::can('edit_any_post') && !AuthService::isAdmin()) {
                echo json_encode(['ok' => false, 'error' => 'Тема закрыта']);
                exit;
            }

            $uid = (int)AuthService::user()['id'];
            $isOwner = $uid === (int)$post['user_id'];
            $canAny = AuthService::can('edit_any_post') || AuthService::isAdmin();
            $canOwn = AuthService::can('edit_own_post') || $canAny;

            if ($isOwner && !$canOwn) {
                echo json_encode(['ok' => false, 'error' => 'Нет права редактировать']);
                exit;
            }
            if (!$isOwner && !$canAny) {
                echo json_encode(['ok' => false, 'error' => 'Нет права редактировать чужие']);
                exit;
            }

            $blocksSvc = new ContentBlocksService();
            $blocks = $blocksSvc->normalize($_POST['content_blocks'] ?? null);

            // Старые блоки (чтобы не потерять картинки при plain-text edit)
            $oldBlocks = $post['content_blocks'] ?? null;
            if (is_string($oldBlocks)) {
                $oldBlocks = json_decode($oldBlocks, true) ?: [];
            }
            if (!is_array($oldBlocks)) {
                $oldBlocks = [];
            }

            if ($blocks === []) {
                $plainIn = trim((string)($_POST['content'] ?? ''));
                if ($plainIn !== '') {
                    $textBlocks = $blocksSvc->fromPlainText($plainIn);
                    $kept = [];
                    foreach ($oldBlocks as $b) {
                        if (($b['type'] ?? '') !== 'text') {
                            $kept[] = $b;
                        }
                    }
                    $blocks = array_merge($textBlocks, $kept);
                } else {
                    // Только media без текста — оставить non-text
                    foreach ($oldBlocks as $b) {
                        if (($b['type'] ?? '') !== 'text') {
                            $blocks[] = $b;
                        }
                    }
                }
            }
            if ($blocks === []) {
                echo json_encode(['ok' => false, 'error' => 'Пустой текст']);
                exit;
            }

            $plain = '';
            foreach ($blocks as $b) {
                if (($b['type'] ?? '') === 'text') {
                    $plain .= ($b['md'] ?? '') . "\n\n";
                }
            }
            $plain = trim($plain) ?: '(вложение)';
            $html = $blocksSvc->toHtml($blocks);

            $status = (string)($post['status'] ?? 'published');
            $postModel->updateContent($postId, $plain, $blocks, $html, $status, $uid);

            try {
                ActivityLogService::log(
                    $uid,
                    'edited_post',
                    'success',
                    'post',
                    $postId,
                    mb_substr($plain, 0, 80),
                    [
                        'thread_id' => (int)$thread['id'],
                        'slug' => $slug,
                        'before' => mb_substr((string)($post['content'] ?? ''), 0, 200),
                    ]
                );
            } catch (\Throwable $e) {
            }

            echo json_encode([
                'ok'     => true,
                'html'   => $html,
                'id'     => $postId,
                'blocks' => $blocks,
                'plain'  => $plain,
            ], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * POST /forums/:thread/subscribe — toggle подписки
     */
    public function subscribe(array $params = []): void
    {
        header('Content-Type: application/json; charset=utf-8');

        try {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !AuthService::check()) {
                echo json_encode(['ok' => false, 'error' => 'auth']);
                exit;
            }

            $slug = trim(urldecode($params['thread'] ?? ''));
            $postModel = new Post();
            $thread = $postModel->getThreadBySlug($slug);
            if (!$thread) {
                echo json_encode(['ok' => false, 'error' => 'not_found']);
                exit;
            }

            $uid = (int)AuthService::user()['id'];
            $on = (new ThreadSubscription())->toggle($uid, (int)$thread['id']);

            echo json_encode(['ok' => true, 'subscribed' => $on], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * GET /forums/new — форма создания темы (игроки)
     */

    /**
     * GET /forums/:thread/edit-thread — редактирование своей темы / черновика
     */
    public function editForm(array $params = [])
    {
        if (!AuthService::check()) {
            header('Location: ' . url('/login'));
            exit;
        }
        $slug = urldecode($params['thread'] ?? '');
        $threadModel = new Thread();
        $thread = $threadModel->findBySlug($slug);
        if (!$thread) {
            return $this->error(404);
        }
        $uid = (int)AuthService::user()['id'];
        $isOwner = $uid === (int)$thread['user_id'];
        $canMod = AuthService::can('lock_thread') || AuthService::hasRole('admin');
        if (!$isOwner && !$canMod) {
            return $this->error(403);
        }

        $first = (new Post())->findFirstByThreadId((int)$thread['id']);
        $content = '';
        if ($first) {
            $blocks = $first['content_blocks'] ?? null;
            if (is_string($blocks)) {
                $blocks = json_decode($blocks, true) ?: [];
            }
            if (is_array($blocks)) {
                foreach ($blocks as $b) {
                    if (($b['type'] ?? '') === 'text') {
                        $content .= ($b['md'] ?? '') . "\n\n";
                    }
                }
            }
            if (trim($content) === '') {
                $content = (string)($first['content'] ?? '');
            }
        }

        $svc = new ThreadService();
        $this->title = 'Редактирование темы | SweetLolly';
        return $this->render('thread/create', [
            'categories'   => $svc->categoryOptions(),
            'sectionsMap'  => $svc->sectionOptionsByCategory(),
            'sectionsFlat' => $svc->sectionOptionsFlat(),
            'preSection'   => '',
            'errors'       => [],
            'old'          => [
                'title' => (string)($thread['title'] ?? ''),
                'section_id' => (int)($thread['category_id'] ?? 0),
                'content' => trim($content),
                'subscribe' => 0,
            ],
            'user'         => AuthService::user(),
            'csrf'         => $_SESSION['csrf_token'] ?? '',
            'editMode'     => true,
            'editThread'   => $thread,
            'editSlug'     => $slug,
        ]);
    }

    /**
     * POST /forums/:thread/edit-thread
     */
    public function updateThread(array $params = [])
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !AuthService::check()) {
            header('Location: ' . url('/'));
            exit;
        }
        $slug = urldecode($params['thread'] ?? '');
        $threadModel = new Thread();
        $thread = $threadModel->findBySlug($slug);
        if (!$thread) {
            return $this->error(404);
        }
        $uid = (int)AuthService::user()['id'];
        $isOwner = $uid === (int)$thread['user_id'];
        $canMod = AuthService::can('lock_thread') || AuthService::hasRole('admin');
        if (!$isOwner && !$canMod) {
            return $this->error(403);
        }

        $svc = new ThreadService();
        $input = [
            'title'          => $_POST['title'] ?? '',
            'section_id'     => (int)($_POST['section_id'] ?? 0),
            'content_blocks' => $_POST['content_blocks'] ?? null,
            'content'        => $_POST['content'] ?? '',
            'action'         => $_POST['action'] ?? 'publish',
        ];
        $result = $svc->update((int)$thread['id'], $input);
        if (empty($result['ok'])) {
            $firstContent = (string)($input['content'] ?? '');
            $this->title = 'Редактирование темы | SweetLolly';
            return $this->render('thread/create', [
                'categories'   => $svc->categoryOptions(),
                'sectionsMap'  => $svc->sectionOptionsByCategory(),
                'sectionsFlat' => $svc->sectionOptionsFlat(),
                'preSection'   => '',
                'errors'       => $result['errors'] ?? ['form' => 'Ошибка'],
                'old'          => [
                    'title' => (string)$input['title'],
                    'section_id' => (int)$input['section_id'],
                    'content' => $firstContent,
                    'subscribe' => 0,
                ],
                'user'         => AuthService::user(),
                'csrf'         => $_SESSION['csrf_token'] ?? '',
                'editMode'     => true,
                'editThread'   => $thread,
                'editSlug'     => $slug,
            ]);
        }

        $fresh = $threadModel->findById((int)$thread['id']);
        $newSlug = (string)($fresh['slug'] ?? $slug);
        $status = (string)($fresh['status'] ?? 'published');
        if ($status === 'draft') {
            header('Location: ' . url('/my/threads') . '?status=draft&ok=saved');
            exit;
        }
        header('Location: ' . url('/forums/' . rawurlencode($newSlug)));
        exit;
    }

    public function createForm(array $params = [])
    {
        if (!AuthService::check()) {
            header('Location: ' . url('/login'));
            exit;
        }

        $svc = new ThreadService();
        $preSection = trim((string)($_GET['section'] ?? ''));
        $preSectionId = 0;
        if ($preSection !== '') {
            try {
                $sec = (new \App\Models\Section())->findBySlug($preSection);
                if ($sec) {
                    $preSectionId = (int)$sec['id'];
                }
            } catch (\Throwable $e) {
            }
        }

        $this->title = 'Новая тема | SweetLolly Форум';

        return $this->render('thread/create', [
            'categories'   => $svc->categoryOptions(),
            'sectionsMap'  => $svc->sectionOptionsByCategory(),
            'sectionsFlat' => $svc->sectionOptionsFlat(),
            'preSection'   => $preSection,
            'errors'       => [],
            'old'          => [
                'title' => '',
                'section_id' => $preSectionId,
                'content' => '',
                'subscribe' => 1,
            ],
            'user'         => AuthService::user(),
            'csrf'         => $_SESSION['csrf_token'] ?? '',
        ]);
    }

    /**
     * POST /forums/create
     */
    public function store(array $params = [])
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . url('/forums/new'));
            exit;
        }
        if (!AuthService::check()) {
            header('Location: ' . url('/login'));
            exit;
        }

        $svc = new ThreadService();
        $input = [
            'title'          => $_POST['title'] ?? '',
            'section_id'     => (int)($_POST['section_id'] ?? 0),
            'content_blocks' => $_POST['content_blocks'] ?? null,
            'content'        => $_POST['content'] ?? '',
            'action'         => $_POST['action'] ?? 'publish', // publish | draft
        ];

        $result = $svc->create($input);

        if (empty($result['ok'])) {
            $this->title = 'Новая тема | SweetLolly Форум';
            return $this->render('thread/create', [
                'categories'   => $svc->categoryOptions(),
                'sectionsMap'  => $svc->sectionOptionsByCategory(),
                'sectionsFlat' => $svc->sectionOptionsFlat(),
                'preSection'   => '',
                'errors'       => $result['errors'] ?? ['form' => 'Не удалось создать тему'],
                'old'          => [
                    'title' => (string)($input['title'] ?? ''),
                    'section_id' => (int)$input['section_id'],
                    'content' => (string)($input['content'] ?? ''),
                    'subscribe' => !empty($_POST['subscribe']) ? 1 : 0,
                ],
                'user'         => AuthService::user(),
                'csrf'         => $_SESSION['csrf_token'] ?? '',
            ]);
        }

        $threadId = (int)$result['id'];
        $slug = (string)($result['slug'] ?? '');

        // Подписка на тему
        if (!empty($_POST['subscribe'])) {
            try {
                $uid = (int)AuthService::user()['id'];
                (new ThreadSubscription())->subscribe($uid, $threadId);
            } catch (\Throwable $e) {
            }
        }

        try {
            $plainM = (string)($input['content'] ?? '');
            (new \App\Services\MentionService())->notifyFromPlain(
                $plainM,
                (int)AuthService::user()['id'],
                (string)(AuthService::user()['username'] ?? ''),
                '/forums/' . rawurlencode((string)$slug),
                (string)($input['title'] ?? '')
            );
        } catch (\Throwable $e) {
        }

        $status = $result['status'] ?? 'published';
        if ($status === 'draft') {
            header('Location: ' . url('/my/threads') . '?status=draft&ok=saved');
            exit;
        }
        if ($status === 'pending') {
            header('Location: ' . url('/forums/' . rawurlencode($slug)) . '?mod=pending');
            exit;
        }
        header('Location: ' . url('/forums/' . rawurlencode($slug)));
        exit;
    }
}
