<?php
use App\Components\Editor;
use App\Services\AuthService;

$thread     = $thread ?? [];
$posts      = $posts ?? [];
$slug       = $thread['slug'] ?? '';
$error      = $_GET['error'] ?? '';
$modFlag    = $_GET['mod'] ?? '';
$viewerId   = (int)($viewerId ?? 0);
$canReply   = $canReply ?? (AuthService::check() && empty($thread['is_locked']));
$canReact   = $canReact ?? false;
$canReport  = $canReport ?? false;
$canEditOwn = $canEditOwn ?? false;
$canEditAny = $canEditAny ?? false;
$subscribed = !empty($subscribed);
$csrf       = htmlspecialchars($csrf ?? ($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8');
$user       = AuthService::user();
$avatar     = $user['avatar'] ?? null;
$letter     = mb_strtoupper(mb_substr($user['username'] ?? '?', 0, 1));
$previewChildren = 2;
$blocksJson = static function (array $post): string {
    $b = $post['content_blocks'] ?? null;
    if (is_string($b)) {
        $decoded = json_decode($b, true);
        $b = is_array($decoded) ? $decoded : [];
    }
    if (!is_array($b)) $b = [];
    return htmlspecialchars(json_encode($b, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
};
$loggedIn   = AuthService::check();

$fmtDate = static function (?string $dt): string {
    if (!$dt) return '';
    $t = strtotime($dt);
    return $t ? date('d.m.Y, H:i', $t) : $dt;
};

$roleLabel = static function (array $post): string {
    $n = $post['role_name'] ?? '';
    return $n !== '' ? $n : 'Игрок';
};

$avatarUrl = static function (array $post): string {
    return avatar_url($post['avatar'] ?? null, (string)($post['username'] ?? 'player'));
};
?>
<link rel="stylesheet" href="<?= asset('styles/thread.css') ?>">

<main class="thread-page">
<div class="container thread-wrap">

    <nav class="thread-crumbs text-muted">
        <a href="<?= url('/') ?>">Главная</a>
        <?php if (!empty($thread['category_title'])): ?>
            <span>/</span>
            <span><?= htmlspecialchars($thread['category_title']) ?></span>
        <?php endif; ?>
    </nav>

    <div class="thread-head">
        <div class="thread-head__text">
            <h1 class="thread-title"><?= htmlspecialchars($thread['title'] ?? '') ?></h1>
            <p class="thread-meta text-muted">
                <span><?= htmlspecialchars($thread['author_name'] ?? '') ?></span>
                <span class="thread-meta__dot">·</span>
                <span><?= $fmtDate($thread['created_at'] ?? null) ?></span>
                <span class="thread-meta__dot">·</span>
                <span><?= (int)($thread['posts_count'] ?? 0) ?> ответов</span>
                <span class="thread-meta__dot">·</span>
                <span><?= (int)($thread['views'] ?? 0) ?> просмотров</span>
                <?php if (!empty($thread['is_locked'])): ?>
                    <span class="thread-badge thread-badge--lock">Закрыта</span>
                <?php endif; ?>
            </p>
        </div>
        <div class="thread-head__actions">
            <?php if ($loggedIn): ?>
                <button type="button"
                        class="thread-btn thread-btn--ghost <?= $subscribed ? 'is-active' : '' ?>"
                        id="btn-subscribe"
                        aria-pressed="<?= $subscribed ? 'true' : 'false' ?>">
                    <span data-sub-label><?= $subscribed ? 'Отслеживается' : 'Отслеживать' ?></span>
                </button>
            <?php endif; ?>
            <?php if ($canReply): ?>
                <a class="thread-btn thread-btn--primary" href="#reply-box">Ответить</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($error === 'empty'): ?>
        <div class="thread-alert thread-alert--danger">Напишите текст или прикрепите фото.</div>
    <?php elseif ($error === 'locked'): ?>
        <div class="thread-alert thread-alert--danger">Тема закрыта.</div>
    <?php elseif ($modFlag === 'pending'): ?>
        <div class="thread-alert">Сообщение отправлено на проверку.</div>
    <?php endif; ?>

    <?php
    $renderPost = function (array $post, int $depth = 0) use (
        &$renderPost, $fmtDate, $roleLabel, $avatarUrl, $canReply, $canReact, $canReport,
        $canEditOwn, $canEditAny, $viewerId, $previewChildren, $blocksJson
    ) {
        $pid = (int)$post['id'];
        $children = $post['children'] ?? [];
        $childCount = count($children);
        $visible = array_slice($children, 0, $previewChildren);
        $hidden  = array_slice($children, $previewChildren);
        $likeCount = (int)($post['reaction_counts']['like'] ?? 0);
        $liked = !empty($post['my_reactions']['like']);
        $isReply = $depth > 0;
        $isOwner = $viewerId > 0 && $viewerId === (int)($post['user_id'] ?? 0);
        $canEdit = ($isOwner && $canEditOwn) || $canEditAny;
        $plainContent = (string)($post['content'] ?? '');
        $edited = !empty($post['updated_at']) && !empty($post['edited_by']);
        ?>
        <?php
            $roleName = strtolower((string)($post['role_name'] ?? 'user'));
            $roleClass = match (true) {
                str_contains($roleName, 'admin') => 'is-admin',
                str_contains($roleName, 'mod') || str_contains($roleName, 'helper') => 'is-mod',
                default => 'is-user',
            };
            $depthClass = $depth >= 2 ? 't-post--depth-2' : ($depth === 1 ? 't-post--depth-1' : 't-post--depth-0');
        ?>
        <article class="t-post <?= $isReply ? 't-post--reply' : 't-post--root' ?> <?= $depthClass ?>"
                 id="post-<?= $pid ?>" data-post-id="<?= $pid ?>"
                 data-plain="<?= htmlspecialchars($plainContent, ENT_QUOTES, 'UTF-8') ?>"
                 data-blocks="<?= $blocksJson($post) ?>">
            <aside class="t-post__side">
                <a class="t-post__avatar-link" href="<?= url('/profile/' . rawurlencode($post['username'] ?? '')) ?>">
                    <img class="t-post__avatar" src="<?= htmlspecialchars($avatarUrl($post)) ?>" alt="" width="48" height="48" loading="lazy">
                </a>
                <a class="t-post__name" href="<?= url('/profile/' . rawurlencode($post['username'] ?? '')) ?>">
                    <?= htmlspecialchars($post['username'] ?? '') ?>
                </a>
                <span class="t-post__role <?= $roleClass ?>"><?= htmlspecialchars($roleLabel($post)) ?></span>
                <?php if (!empty($post['user_posts_count'])): ?>
                    <span class="t-post__stat"><?= (int)$post['user_posts_count'] ?> сообщ.</span>
                <?php endif; ?>
            </aside>
            <div class="t-post__main">
                <div class="t-post__head">
                    <div class="t-post__head-left">
                        <a class="t-post__name t-post__name--mobile" href="<?= url('/profile/' . rawurlencode($post['username'] ?? '')) ?>">
                            <?= htmlspecialchars($post['username'] ?? '') ?>
                        </a>
                        <time class="t-post__time" datetime="<?= htmlspecialchars($post['created_at'] ?? '') ?>">
                            <?= $fmtDate($post['created_at'] ?? null) ?>
                            <?php if ($edited): ?>
                                <span class="t-post__edited" title="<?= htmlspecialchars($post['updated_at'] ?? '') ?>">· изменено</span>
                            <?php endif; ?>
                        </time>
                    </div>
                    <a class="t-post__anchor" href="#post-<?= $pid ?>" title="Ссылка на сообщение">#<?= $pid ?></a>
                </div>

                <?php if (!empty($post['reply_to_username'])): ?>
                    <a class="t-reply-ref" href="#post-<?= (int)($post['reply_to_post_id'] ?? 0) ?>">
                        <span class="t-reply-ref__icon">↩</span>
                        <span class="t-reply-ref__body">
                            <strong><?= htmlspecialchars($post['reply_to_username']) ?></strong>
                            <?php if (!empty($post['reply_to_content'])): ?>
                                <span><?= htmlspecialchars(mb_substr(strip_tags((string)$post['reply_to_content']), 0, 100)) ?></span>
                            <?php endif; ?>
                        </span>
                    </a>
                <?php endif; ?>

                <div class="t-post__body post-body" data-body>
                    <?php
                    $blocksSvc = new \App\Services\ContentBlocksService();
                    $blocks = $post['content_blocks'] ?? null;
                    if (is_string($blocks)) {
                        $blocks = json_decode($blocks, true) ?: [];
                    }
                    if (is_array($blocks) && $blocks !== []) {
                        echo $blocksSvc->toHtml($blocks);
                    } elseif (!empty($post['body_html']) && str_contains((string)$post['body_html'], 't-quote')) {
                        echo $post['body_html'];
                    } else {
                        echo $blocksSvc->formatTextHtml($plainContent);
                    }
                    ?>
                </div>

                <div class="t-post__edit" data-edit-box hidden>
                    <p class="t-edit-hint text-muted">Текст сообщения. Картинки и вложения сохранятся автоматически.</p>
                    <textarea class="t-edit-area" rows="5" data-edit-text><?= htmlspecialchars($plainContent) ?></textarea>
                    <div class="t-edit-actions">
                        <button type="button" class="thread-btn thread-btn--primary" data-edit-save data-post="<?= $pid ?>">Сохранить</button>
                        <button type="button" class="thread-btn" data-edit-cancel>Отмена</button>
                    </div>
                </div>

                <footer class="t-post__actions">
                    <?php if ($canReact): ?>
                        <button type="button"
                                class="t-act t-act--like <?= $liked ? 'is-active' : '' ?>"
                                data-react="like"
                                data-post="<?= $pid ?>"
                                aria-pressed="<?= $liked ? 'true' : 'false' ?>">
                            <span class="t-act__icon">♥</span>
                            <span class="t-act__count" data-like-count><?= $likeCount > 0 ? $likeCount : '' ?></span>
                            <span class="t-act__label">Нравится</span>
                        </button>
                    <?php elseif ($likeCount > 0): ?>
                        <span class="t-act t-act--muted">
                            <span class="t-act__icon">♥</span>
                            <span class="t-act__count"><?= $likeCount ?></span>
                        </span>
                    <?php endif; ?>

                    <?php if ($canReply): ?>
                        <button type="button" class="t-act" data-quote-to="<?= $pid ?>"
                                data-quote-name="<?= htmlspecialchars($post['username'] ?? '', ENT_QUOTES) ?>"
                                data-quote-text="<?= htmlspecialchars(mb_substr(strip_tags($plainContent), 0, 400), ENT_QUOTES) ?>">
                            <span class="t-act__label">Цитировать</span>
                        </button>
                        <button type="button" class="t-act" data-reply-to="<?= $pid ?>"
                                data-reply-name="<?= htmlspecialchars($post['username'] ?? '', ENT_QUOTES) ?>">
                            Ответить
                        </button>
                    <?php endif; ?>

                    <?php if ($canEdit): ?>
                        <button type="button" class="t-act" data-edit="<?= $pid ?>">Редактировать</button>
                    <?php endif; ?>

                    <?php if ($canReport && !$isOwner): ?>
                        <button type="button" class="t-act t-act--muted" data-report="<?= $pid ?>">
                            Пожаловаться
                        </button>
                    <?php endif; ?>
                </footer>

                <?php if ($childCount > 0): ?>
                    <div class="t-replies" data-replies-for="<?= $pid ?>">
                        <?php foreach ($visible as $child): ?>
                            <?php $renderPost($child, $depth + 1); ?>
                        <?php endforeach; ?>

                        <?php if ($hidden !== []): ?>
                            <div class="t-replies__more" hidden>
                                <?php foreach ($hidden as $child): ?>
                                    <?php $renderPost($child, $depth + 1); ?>
                                <?php endforeach; ?>
                            </div>
                            <button type="button" class="t-more-btn" data-expand-replies>
                                Ещё ответы (<?= count($hidden) ?>)
                            </button>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </article>
        <?php
    };

    foreach ($posts as $post) {
        $renderPost($post, 0);
    }
    ?>

    <?php if ($canReply): ?>
        <section class="reply-box" id="reply-box">
            <h3 class="reply-box__title">
                <?php if ($avatar): ?>
                    <img src="<?= htmlspecialchars(str_starts_with((string)$avatar, 'http') ? $avatar : url(ltrim((string)$avatar, '/'))) ?>" alt=""
                         class="reply-box__avatar">
                <?php else: ?>
                    <span class="reply-box__letter"><?= htmlspecialchars($letter) ?></span>
                <?php endif; ?>
                <span id="reply-box-label">Присоединиться к обсуждению</span>
            </h3>
            <form method="post" action="<?= url('/forums/' . rawurlencode($slug) . '/reply') ?>" id="reply-form">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <input type="hidden" name="reply_to_post_id" id="reply_to_post_id" value="">
                <div class="reply-target" id="reply-target" hidden>
                    Ответ для <strong id="reply-target-name"></strong>
                    <button type="button" class="reply-target__clear" id="reply-target-clear">×</button>
                </div>
                <?= Editor::make([
                    'name'        => 'content_blocks',
                    'mode'        => 'compact',
                    'placeholder' => 'Напиши ответ…',
                ]) ?>
                <div class="reply-box__actions">
                    <button type="submit" class="thread-btn thread-btn--primary">Отправить ответ</button>
                </div>
            </form>
        </section>
    <?php elseif (!$loggedIn): ?>
        <p class="text-muted thread-login-hint"><a href="<?= url('login') ?>">Войдите</a>, чтобы ответить.</p>
    <?php else: ?>
        <p class="text-muted thread-login-hint">Тема закрыта для ответов.</p>
    <?php endif; ?>
</div>
</main>

<dialog class="t-modal" id="report-modal">
    <form method="dialog" class="t-modal__card" id="report-form">
        <header class="t-modal__head">
            <h3>Пожаловаться на сообщение</h3>
            <button type="button" class="t-modal__close" data-close-report aria-label="Закрыть">×</button>
        </header>
        <input type="hidden" name="post_id" id="report-post-id" value="">
        <label class="t-field">
            <span>Причина</span>
            <select name="reason" id="report-reason" required>
                <option value="">Выберите…</option>
                <option value="spam">Спам</option>
                <option value="insult">Оскорбления</option>
                <option value="offtopic">Оффтоп</option>
                <option value="rules">Нарушение правил</option>
                <option value="other">Другое</option>
            </select>
        </label>
        <label class="t-field">
            <span>Комментарий (необязательно)</span>
            <textarea name="description" id="report-description" rows="3" placeholder="Кратко опишите проблему"></textarea>
        </label>
        <p class="t-modal__err" id="report-error" hidden></p>
        <footer class="t-modal__foot">
            <button type="button" class="thread-btn" data-close-report>Отмена</button>
            <button type="submit" class="thread-btn thread-btn--primary" id="report-submit">Отправить</button>
        </footer>
    </form>
</dialog>

<script>
(function () {
    const csrf = <?= json_encode($csrf, JSON_UNESCAPED_UNICODE) ?>;
    const reactUrl = <?= json_encode(url('/forums/' . rawurlencode($slug) . '/react'), JSON_UNESCAPED_UNICODE) ?>;
    const reportUrl = <?= json_encode(url('/forums/' . rawurlencode($slug) . '/report'), JSON_UNESCAPED_UNICODE) ?>;
    const editUrl = <?= json_encode(url('/forums/' . rawurlencode($slug) . '/edit'), JSON_UNESCAPED_UNICODE) ?>;
    const subUrl = <?= json_encode(url('/forums/' . rawurlencode($slug) . '/subscribe'), JSON_UNESCAPED_UNICODE) ?>;

    document.querySelectorAll('[data-expand-replies]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const box = btn.previousElementSibling;
            if (box) box.hidden = false;
            btn.remove();
        });
    });

    const replyToInput = document.getElementById('reply_to_post_id');
    const replyTarget = document.getElementById('reply-target');
    const replyTargetName = document.getElementById('reply-target-name');
    const replyLabel = document.getElementById('reply-box-label');
    const replyBox = document.getElementById('reply-box');

    
    document.querySelectorAll('[data-quote-to]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var name = btn.getAttribute('data-quote-name') || '';
            var text = btn.getAttribute('data-quote-text') || '';
            var pid = btn.getAttribute('data-quote-to');
            var box = document.getElementById('reply-box');
            var ta = box ? box.querySelector('textarea') : null;
            var replyTo = document.querySelector('[name="reply_to_post_id"]');
            if (replyTo) replyTo.value = pid || '';
            if (ta) {
                var block = '>' + name + ':\n> ' + text.replace(/\n/g, '\n> ') + '\n\n';
                ta.value = block + (ta.value || '');
                ta.focus();
            }
            if (box) box.scrollIntoView({ behavior: 'smooth', block: 'center' });
            var label = document.getElementById('reply-box-label');
            if (label) label.textContent = 'Цитата · ' + name;
        });
    });

    document.querySelectorAll('[data-reply-to]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const id = btn.getAttribute('data-reply-to');
            const name = btn.getAttribute('data-reply-name') || '';
            if (replyToInput) replyToInput.value = id;
            if (replyTarget) {
                replyTarget.hidden = false;
                if (replyTargetName) replyTargetName.textContent = name;
            }
            if (replyLabel) replyLabel.textContent = 'Ответ для ' + name;
            if (replyBox) replyBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
        });
    });
    const clearBtn = document.getElementById('reply-target-clear');
    if (clearBtn) {
        clearBtn.addEventListener('click', function () {
            if (replyToInput) replyToInput.value = '';
            if (replyTarget) replyTarget.hidden = true;
            if (replyLabel) replyLabel.textContent = 'Присоединиться к обсуждению';
        });
    }

    document.querySelectorAll('[data-react]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const postId = btn.getAttribute('data-post');
            const type = btn.getAttribute('data-react') || 'like';
            btn.disabled = true;
            const fd = new FormData();
            fd.append('post_id', postId);
            fd.append('type', type);
            fd.append('csrf_token', csrf);
            fetch(reactUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (!d || !d.ok) return;
                    const n = (d.counts && d.counts.like) ? d.counts.like : 0;
                    const countEl = btn.querySelector('[data-like-count]');
                    if (countEl) countEl.textContent = n > 0 ? String(n) : '';
                    btn.classList.toggle('is-active', !!d.active);
                    btn.setAttribute('aria-pressed', d.active ? 'true' : 'false');
                })
                .finally(function () { btn.disabled = false; });
        });
    });

    // Edit
    document.querySelectorAll('[data-edit]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const article = btn.closest('.t-post');
            if (!article) return;
            const body = article.querySelector('[data-body]');
            const box = article.querySelector('[data-edit-box]');
            const ta = article.querySelector('[data-edit-text]');
            if (ta) ta.value = article.getAttribute('data-plain') || ta.value;
            if (body) body.hidden = true;
            if (box) box.hidden = false;
        });
    });
    document.querySelectorAll('[data-edit-cancel]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const article = btn.closest('.t-post');
            if (!article) return;
            const body = article.querySelector('[data-body]');
            const box = article.querySelector('[data-edit-box]');
            if (body) body.hidden = false;
            if (box) box.hidden = true;
        });
    });
    document.querySelectorAll('[data-edit-save]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const article = btn.closest('.t-post');
            if (!article) return;
            const ta = article.querySelector('[data-edit-text]');
            const postId = btn.getAttribute('data-post');
            const text = ta ? ta.value.trim() : '';
            if (!text) {
                alert('Пустой текст');
                return;
            }
            btn.disabled = true;
            const fd = new FormData();
            fd.append('post_id', postId);
            fd.append('content', text);
            fd.append('csrf_token', csrf);
            fetch(editUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (!d || !d.ok) {
                        alert((d && d.error) ? d.error : 'Ошибка сохранения');
                        return;
                    }
                    const body = article.querySelector('[data-body]');
                    const box = article.querySelector('[data-edit-box]');
                    if (body && d.html) body.innerHTML = d.html;
                    if (body) body.hidden = false;
                    if (box) box.hidden = true;
                    if (d.plain != null) article.setAttribute('data-plain', d.plain);
                    if (d.blocks) article.setAttribute('data-blocks', JSON.stringify(d.blocks));
                    if (ta && d.plain != null) ta.value = d.plain;
                })
                .catch(function () { alert('Сеть / сервер'); })
                .finally(function () { btn.disabled = false; });
        });
    });

    // Subscribe
    const subBtn = document.getElementById('btn-subscribe');
    if (subBtn) {
        subBtn.addEventListener('click', function () {
            subBtn.disabled = true;
            const fd = new FormData();
            fd.append('csrf_token', csrf);
            fetch(subUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (!d || !d.ok) return;
                    const on = !!d.subscribed;
                    subBtn.classList.toggle('is-active', on);
                    subBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
                    const lab = subBtn.querySelector('[data-sub-label]');
                    if (lab) lab.textContent = on ? 'Отслеживается' : 'Отслеживать';
                })
                .finally(function () { subBtn.disabled = false; });
        });
    }

    // Report
    const modal = document.getElementById('report-modal');
    const reportPostId = document.getElementById('report-post-id');
    const reportErr = document.getElementById('report-error');
    const reportForm = document.getElementById('report-form');

    document.querySelectorAll('[data-report]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!modal) return;
            reportPostId.value = btn.getAttribute('data-report');
            if (reportErr) { reportErr.hidden = true; reportErr.textContent = ''; }
            if (typeof modal.showModal === 'function') modal.showModal();
            else modal.setAttribute('open', 'open');
        });
    });
    document.querySelectorAll('[data-close-report]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (modal && typeof modal.close === 'function') modal.close();
            else if (modal) modal.removeAttribute('open');
        });
    });
    if (reportForm) {
        reportForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const fd = new FormData();
            fd.append('post_id', reportPostId.value);
            fd.append('reason', document.getElementById('report-reason').value);
            fd.append('description', document.getElementById('report-description').value);
            fd.append('csrf_token', csrf);
            const submit = document.getElementById('report-submit');
            if (submit) submit.disabled = true;
            fetch(reportUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (!d || !d.ok) {
                        if (reportErr) {
                            reportErr.hidden = false;
                            reportErr.textContent = (d && d.error) ? d.error : 'Ошибка отправки';
                        }
                        return;
                    }
                    if (modal && typeof modal.close === 'function') modal.close();
                    alert('Жалоба отправлена. Спасибо!');
                })
                .catch(function () {
                    if (reportErr) {
                        reportErr.hidden = false;
                        reportErr.textContent = 'Сеть / сервер недоступны';
                    }
                })
                .finally(function () { if (submit) submit.disabled = false; });
        });
    }
})();
</script>
