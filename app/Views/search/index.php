<?php
$q = $q ?? '';
$type = $type ?? 'all';
$result = $result ?? ['threads' => ['items'=>[],'total'=>0], 'posts'=>['items'=>[],'total'=>0], 'users'=>['items'=>[],'total'=>0], 'total'=>0];
$page = max(1, (int)($page ?? 1));
$categoryId = $categoryId ?? null;
$sections = $sections ?? [];
$perPage = (int)($perPage ?? 12);
$history = $history ?? [];
$popular = $popular ?? [];

$h = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$fmt = static function (?string $dt): string {
    if (!$dt) return '';
    $t = strtotime($dt);
    return $t ? date('d.m.Y, H:i', $t) : '';
};
$avatar = static fn(?string $av, string $nick): string => avatar_url($av, $nick ?: 'player');

$threadsTotal = (int)($result['threads']['total'] ?? 0);
$postsTotal   = (int)($result['posts']['total'] ?? 0);
$usersTotal   = (int)($result['users']['total'] ?? 0);
$grandTotal   = (int)($result['total'] ?? 0);

$baseQs = array_filter([
    'q' => $q !== '' ? $q : null,
    'section' => $categoryId ?: null,
], static fn($v) => $v !== null && $v !== '');

$tabUrl = static function (string $t) use ($baseQs): string {
    $qs = $baseQs;
    if ($t !== 'all') $qs['type'] = $t;
    return url('/search') . ($qs ? ('?' . http_build_query($qs)) : '');
};

$pageUrl = static function (int $p) use ($baseQs, $type): string {
    $qs = $baseQs;
    if ($type !== 'all') $qs['type'] = $type;
    if ($p > 1) $qs['page'] = $p;
    return url('/search') . ($qs ? ('?' . http_build_query($qs)) : '');
};

$pagesFor = static function (int $total) use ($perPage): int {
    return max(1, (int)ceil($total / max(1, $perPage)));
};
?>
<link rel="stylesheet" href="<?= asset('styles/search.css') ?>">

<main class="search-page">
    <div class="container">
        <header class="search-hero">
            <div>
                <h1>Поиск по форуму</h1>
                <p class="search-hero__sub">Темы, сообщения и игроки — всё в одном месте</p>
            </div>
            <form class="search-form" action="<?= url('/search') ?>" method="get" role="search">
                <div class="search-form__field">
                    <svg class="search-form__icon" width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M15.5 14h-.79l-.28-.27A6.47 6.47 0 0 0 16 9.5 6.5 6.5 0 1 0 9.5 16c1.61 0 3.09-.59 4.23-1.57l.27.28v.79l5 4.99L20.49 19zm-6 0C7.01 14 5 11.99 5 9.5S7.01 5 9.5 5 14 7.01 14 9.5 11.99 14 9.5 14"/>
                    </svg>
                    <input
                        type="search"
                        name="q"
                        value="<?= $h($q) ?>"
                        placeholder="Ник, заголовок темы или текст сообщения…"
                        autocomplete="off"
                        autofocus
                        minlength="2"
                        maxlength="120"
                    >
                    <?php if ($type !== 'all'): ?>
                        <input type="hidden" name="type" value="<?= $h($type) ?>">
                    <?php endif; ?>
                    <button type="submit" class="btn btn-primary">Найти</button>
                </div>
                <?php if ($sections): ?>
                    <div class="search-form__filters">
                        <label>
                            <span>Раздел</span>
                            <select name="section">
                                <option value="">Все разделы</option>
                                <?php foreach ($sections as $id => $title): ?>
                                    <option value="<?= (int)$id ?>" <?= (int)$categoryId === (int)$id ? 'selected' : '' ?>>
                                        <?= $h($title) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </div>
                <?php endif; ?>
            </form>
        </header>

        <?php if ($q !== '' && mb_strlen($q) < 2): ?>
            <div class="search-hint social-card">Введите минимум 2 символа</div>
        <?php elseif ($q === ''): ?>
            <div class="search-empty-state">
                <div class="search-empty-state__art">⌕</div>
                <h2>Что ищем?</h2>
                <p>Начните вводить запрос или нажмите <kbd>Ctrl</kbd> + <kbd>K</kbd> из любой страницы</p>
            </div>
            <?php if ($history || $popular): ?>
                <div class="search-suggest-panels">
                    <?php if ($history): ?>
                        <section class="search-section">
                            <div class="search-section__head"><h2>Недавние</h2></div>
                            <div class="search-chips">
                                <?php foreach ($history as $hq): ?>
                                    <a class="search-chip" href="<?= url('/search') . '?q=' . rawurlencode((string)$hq) ?>"><?= $h($hq) ?></a>
                                <?php endforeach; ?>
                            </div>
                        </section>
                    <?php endif; ?>
                    <?php if ($popular): ?>
                        <section class="search-section">
                            <div class="search-section__head"><h2>Популярное</h2></div>
                            <div class="search-chips">
                                <?php foreach ($popular as $pq):
                                    $qq = is_array($pq) ? ($pq['query'] ?? '') : (string)$pq;
                                    if ($qq === '') continue;
                                ?>
                                    <a class="search-chip" href="<?= url('/search') . '?q=' . rawurlencode($qq) ?>"><?= $h($qq) ?></a>
                                <?php endforeach; ?>
                            </div>
                        </section>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="search-meta">
                <span>По запросу <strong>«<?= $h($q) ?>»</strong></span>
                <span class="search-meta__count"><?= $grandTotal ?> <?= $grandTotal === 1 ? 'результат' : 'результатов' ?></span>
            </div>

            <nav class="search-tabs" aria-label="Тип результатов">
                <a class="search-tabs__item <?= $type === 'all' ? 'is-active' : '' ?>" href="<?= $h($tabUrl('all')) ?>">
                    Всё <span><?= $grandTotal ?></span>
                </a>
                <a class="search-tabs__item <?= $type === 'threads' ? 'is-active' : '' ?>" href="<?= $h($tabUrl('threads')) ?>">
                    Темы <span><?= $threadsTotal ?></span>
                </a>
                <a class="search-tabs__item <?= $type === 'posts' ? 'is-active' : '' ?>" href="<?= $h($tabUrl('posts')) ?>">
                    Сообщения <span><?= $postsTotal ?></span>
                </a>
                <a class="search-tabs__item <?= $type === 'users' ? 'is-active' : '' ?>" href="<?= $h($tabUrl('users')) ?>">
                    Игроки <span><?= $usersTotal ?></span>
                </a>
            </nav>

            <?php if ($grandTotal === 0): ?>
                <div class="search-empty-state">
                    <h2>Ничего не нашлось</h2>
                    <p>Попробуйте другой запрос или уберите фильтр по разделу</p>
                </div>
            <?php else: ?>

                <?php if (($type === 'all' || $type === 'threads') && ($result['threads']['items'] ?? [])): ?>
                    <section class="search-section">
                        <div class="search-section__head">
                            <h2>Темы</h2>
                            <?php if ($type === 'all' && $threadsTotal > count($result['threads']['items'])): ?>
                                <a href="<?= $h($tabUrl('threads')) ?>">Все <?= $threadsTotal ?> →</a>
                            <?php endif; ?>
                        </div>
                        <ul class="search-results">
                            <?php foreach ($result['threads']['items'] as $t): ?>
                                <li class="search-card search-card--thread">
                                    <div class="search-card__kind">Тема</div>
                                    <a class="search-card__title" href="<?= $h(url($t['url'] ?? ('/forums/' . $t['slug']))) ?>">
                                        <?= $t['title_html'] ?? $h($t['title'] ?? '') ?>
                                    </a>
                                    <div class="search-card__meta">
                                        <?php if (!empty($t['category_title'])): ?>
                                            <span><?= $h($t['category_title']) ?></span>
                                        <?php endif; ?>
                                        <span><?= $h($t['author_name'] ?? '') ?></span>
                                        <span><?= (int)($t['posts_count'] ?? 0) ?> сообщ.</span>
                                        <span><?= $h($fmt($t['last_post_at'] ?? $t['created_at'] ?? null)) ?></span>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </section>
                <?php endif; ?>

                <?php if (($type === 'all' || $type === 'posts') && ($result['posts']['items'] ?? [])): ?>
                    <section class="search-section">
                        <div class="search-section__head">
                            <h2>Сообщения</h2>
                            <?php if ($type === 'all' && $postsTotal > count($result['posts']['items'])): ?>
                                <a href="<?= $h($tabUrl('posts')) ?>">Все <?= $postsTotal ?> →</a>
                            <?php endif; ?>
                        </div>
                        <ul class="search-results">
                            <?php foreach ($result['posts']['items'] as $p): ?>
                                <li class="search-card search-card--post">
                                    <div class="search-card__kind">Сообщение</div>
                                    <a class="search-card__title" href="<?= $h(url($p['url'] ?? '#')) ?>">
                                        <?= $p['thread_title_html'] ?? $h($p['thread_title'] ?? '') ?>
                                    </a>
                                    <p class="search-card__snippet"><?= $p['snippet_html'] ?? $h($p['snippet'] ?? '') ?></p>
                                    <div class="search-card__meta">
                                        <span><?= $h($p['author_name'] ?? '') ?></span>
                                        <?php if (!empty($p['category_title'])): ?>
                                            <span><?= $h($p['category_title']) ?></span>
                                        <?php endif; ?>
                                        <span><?= $h($fmt($p['created_at'] ?? null)) ?></span>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </section>
                <?php endif; ?>

                <?php if (($type === 'all' || $type === 'users') && ($result['users']['items'] ?? [])): ?>
                    <section class="search-section">
                        <div class="search-section__head">
                            <h2>Игроки</h2>
                            <?php if ($type === 'all' && $usersTotal > count($result['users']['items'])): ?>
                                <a href="<?= $h($tabUrl('users')) ?>">Все <?= $usersTotal ?> →</a>
                            <?php endif; ?>
                        </div>
                        <ul class="search-results search-results--users">
                            <?php foreach ($result['users']['items'] as $u):
                                $nick = (string)($u['username'] ?? '');
                            ?>
                                <li class="search-card search-card--user">
                                    <a class="search-user" href="<?= $h(url($u['url'] ?? ('/profile/' . $nick))) ?>">
                                        <img src="<?= $h($avatar($u['avatar'] ?? null, $nick)) ?>" alt="" width="48" height="48">
                                        <span>
                                            <strong><?= $u['username_html'] ?? $h($nick) ?></strong>
                                            <small><?= $h($u['role_label'] ?? 'Игрок') ?> · <?= (int)($u['posts_count'] ?? 0) ?> сообщ.</small>
                                        </span>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </section>
                <?php endif; ?>

                <?php
                $activeTotal = match ($type) {
                    'threads' => $threadsTotal,
                    'posts'   => $postsTotal,
                    'users'   => $usersTotal,
                    default   => 0,
                };
                $pages = $type === 'all' ? 1 : $pagesFor($activeTotal);
                if ($pages > 1):
                ?>
                    <nav class="profile-pager search-pager" aria-label="Страницы">
                        <?php for ($i = 1; $i <= min($pages, 20); $i++): ?>
                            <a class="profile-pager__link <?= $i === $page ? 'is-active' : '' ?>" href="<?= $h($pageUrl($i)) ?>"><?= $i ?></a>
                        <?php endfor; ?>
                    </nav>
                <?php endif; ?>

            <?php endif; ?>
        <?php endif; ?>
    </div>
</main>
