<?php
use App\Services\AuthService;

$profile   = $profile ?? [];
$roleLabel = $roleLabel ?? 'Игрок';
$stats     = $stats ?? ['topics' => 0, 'posts' => 0, 'reactions_received' => 0, 'reactions_given' => 0];
$friends   = $friends ?? [];
$friendsCount = (int)($friendsCount ?? 0);
$friendshipStatus = $friendshipStatus ?? null;
$isOwn     = !empty($isOwn);
$tab       = $tab ?? 'activity';
$activity  = $activity ?? [];
$topics    = $topics ?? [];
$posts     = $posts ?? [];
$page      = max(1, (int)($page ?? 1));
$pages     = max(1, (int)($pages ?? 1));
$total     = (int)($total ?? 0);
$csrf      = htmlspecialchars($csrf ?? ($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8');

$username  = (string)($profile['username'] ?? '');
$avatar    = (string)($profile['avatar'] ?? '');
$bio       = trim((string)($profile['bio'] ?? ''));
$createdAt = $profile['created_at'] ?? null;
$lastSeen  = $profile['last_seen'] ?? null;
$isBanned  = !empty($profile['is_banned']);
$uid       = (int)($profile['id'] ?? 0);

$h = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

$fmtDate = static function (?string $dt, bool $withTime = false): string {
    if (!$dt) return '—';
    $t = strtotime($dt);
    if (!$t) return $dt;
    return $withTime ? date('d.m.Y, H:i', $t) : date('d.m.Y', $t);
};

$isOnline = false;
if ($lastSeen) {
    $isOnline = (time() - strtotime($lastSeen)) < 15 * 60;
}

$avatarSrc = avatar_url($profile['avatar'] ?? null, (string)($profile['username'] ?? $username ?? 'player'));

$baseProfile = url('/profile/' . rawurlencode($username));
$tabUrl = static function (string $t) use ($baseProfile): string {
    return $baseProfile . ($t === 'activity' ? '' : '?tab=' . $t);
};

$actionLabel = static function (array $item): string {
    if (($item['type'] ?? '') === 'thread') {
        return 'Создал тему';
    }
    return !empty($item['is_reply']) ? 'Ответил в теме' : 'Написал в теме';
};
?>
<link rel="stylesheet" href="<?= asset('styles/profile.css') ?>">

<main class="profile-page">
    <div class="container">

        <!-- Hero -->
        <section class="profile-hero">
            <div class="profile-hero__main">
                <div class="profile-hero__avatar-wrap">
                    <img class="profile-hero__avatar" src="<?= $h($avatarSrc) ?>" alt="<?= $h($username) ?>" width="96" height="96" loading="lazy">
                    <?php if ($isOnline): ?>
                        <span class="profile-hero__online" title="Онлайн"></span>
                    <?php endif; ?>
                </div>
                <div class="profile-hero__info">
                    <div class="profile-hero__name-row">
                        <h1 class="profile-hero__name"><?= $h($username) ?></h1>
                        <span class="profile-hero__role"><?= $h($roleLabel) ?></span>
                        <?php if ($isBanned): ?>
                            <span class="profile-hero__banned">Заблокирован</span>
                        <?php endif; ?>
                    </div>
                    <?php if ($bio !== ''): ?>
                        <p class="profile-hero__bio"><?= $h($bio) ?></p>
                    <?php elseif ($isOwn): ?>
                        <p class="profile-hero__bio profile-hero__bio--empty">Расскажите о себе — это увидят другие игроки</p>
                    <?php endif; ?>
                    <p class="profile-hero__meta">
                        Регистрация <?= $h($fmtDate($createdAt)) ?>
                        <?php if ($lastSeen): ?>
                            · <?= $isOnline ? 'онлайн' : 'был(а) ' . $h($fmtDate($lastSeen, true)) ?>
                        <?php endif; ?>
                    </p>
                </div>
            </div>

            <div class="profile-hero__actions">
                <?php if ($isOwn): ?>
                    <a class="btn btn-outline btn-sm" href="<?= url('/my/threads') ?>">Мои темы</a>
                    <a class="btn btn-outline btn-sm" href="<?= url('/friends') ?>">Друзья</a>
                    <a class="btn btn-outline btn-sm" href="<?= url('/messages') ?>">Сообщения</a>
                    <a class="btn btn-outline btn-sm" href="<?= url('/my/applications') ?>">Мои заявки</a>
                    <a class="btn btn-primary btn-sm" href="<?= url('/my/settings') ?>">Настройки профиля</a>
                <?php elseif (AuthService::check()): ?>
                    <a class="btn btn-primary btn-sm" href="<?= url('/messages/' . rawurlencode($username)) ?>">Написать</a>
                    <?php if ($friendshipStatus === 'accepted'): ?>
                        <span class="btn btn-outline btn-sm">✓ Друзья</span>
                    <?php elseif ($friendshipStatus === 'pending_out'): ?>
                        <span class="btn btn-outline btn-sm">Заявка отправлена</span>
                    <?php elseif ($friendshipStatus === 'pending_in'): ?>
                        <form method="post" action="<?= url('/friends/accept') ?>" class="profile-inline-form">
                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                            <input type="hidden" name="from_user_id" value="<?= $uid ?>">
                            <button type="submit" class="btn btn-primary btn-sm">Принять заявку</button>
                        </form>
                    <?php elseif ($friendshipStatus !== 'blocked'): ?>
                        <form method="post" action="<?= url('/friends/add') ?>" class="profile-inline-form">
                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                            <input type="hidden" name="to_user_id" value="<?= $uid ?>">
                            <button type="submit" class="btn btn-outline btn-sm">В друзья</button>
                        </form>
                    <?php endif; ?>
                <?php else: ?>
                    <a class="btn btn-outline btn-sm" href="<?= url('/login') ?>?redirect=<?= rawurlencode('/profile/' . $username) ?>">Войти</a>
                <?php endif; ?>
            </div>
        </section>

        <div class="profile-grid">
            <!-- Sidebar -->
            <aside class="profile-aside">
                <div class="profile-card">
                    <h3 class="profile-card__title">На форуме</h3>
                    <ul class="profile-stats">
                        <li>
                            <span class="profile-stats__label">Темы</span>
                            <strong class="profile-stats__value"><?= (int)$stats['topics'] ?></strong>
                        </li>
                        <li>
                            <span class="profile-stats__label">Сообщения</span>
                            <strong class="profile-stats__value"><?= (int)$stats['posts'] ?></strong>
                        </li>
                        <li>
                            <span class="profile-stats__label">Реакции</span>
                            <strong class="profile-stats__value"><?= (int)$stats['reactions_received'] ?></strong>
                        </li>
                    </ul>
                    <?php if ($lastSeen): ?>
                        <p class="profile-card__hint">Последняя активность: <?= $h($fmtDate($lastSeen, true)) ?></p>
                    <?php endif; ?>
                </div>

                <div class="profile-card">
                    <div class="profile-card__head">
                        <h3 class="profile-card__title">Друзья<?= $friendsCount ? ' · ' . $friendsCount : '' ?></h3>
                    </div>
                    <?php if ($friends): ?>
                        <div class="profile-friends">
                            <?php foreach ($friends as $f):
                                $fn = (string)($f['username'] ?? '');
                                $fSrc = avatar_url($f['avatar'] ?? null, $fn);
                            ?>
                                <a class="profile-friends__item" href="<?= url('/profile/' . rawurlencode($fn)) ?>" title="<?= $h($fn) ?>">
                                    <img src="<?= $h($fSrc) ?>" alt="<?= $h($fn) ?>" width="40" height="40" loading="lazy">
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="profile-card__empty">Пока нет друзей</p>
                    <?php endif; ?>
                </div>
            </aside>

            <!-- Main content -->
            <section class="profile-main">
                <nav class="profile-tabs" aria-label="Разделы профиля">
                    <a class="profile-tabs__item <?= $tab === 'activity' ? 'is-active' : '' ?>" href="<?= $h($tabUrl('activity')) ?>">Активность</a>
                    <a class="profile-tabs__item <?= $tab === 'topics' ? 'is-active' : '' ?>" href="<?= $h($tabUrl('topics')) ?>">
                        Темы <span class="profile-tabs__count"><?= (int)$stats['topics'] ?></span>
                    </a>
                    <a class="profile-tabs__item <?= $tab === 'posts' ? 'is-active' : '' ?>" href="<?= $h($tabUrl('posts')) ?>">
                        Сообщения <span class="profile-tabs__count"><?= (int)$stats['posts'] ?></span>
                    </a>
                    <a class="profile-tabs__item <?= $tab === 'about' ? 'is-active' : '' ?>" href="<?= $h($tabUrl('about')) ?>">О себе</a>
                </nav>

                <div class="profile-panel">
                    <?php if ($tab === 'activity'): ?>
                        <div class="profile-panel__head">
                            <h2>Последняя активность</h2>
                        </div>
                        <?php if (!$activity): ?>
                            <p class="profile-empty">Пока нет активности на форуме</p>
                        <?php else: ?>
                            <ul class="profile-feed">
                                <?php foreach ($activity as $item):
                                    $threadUrl = url('/forums/' . rawurlencode($item['thread_slug'] ?? ''));
                                ?>
                                    <li class="profile-feed__item">
                                        <div class="profile-feed__icon profile-feed__icon--<?= $h($item['type'] ?? 'post') ?>">
                                            <?php if (($item['type'] ?? '') === 'thread'): ?>
                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2m-5 14H7v-2h7zm3-4H7v-2h10zm0-4H7V7h10z"/></svg>
                                            <?php else: ?>
                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2"/></svg>
                                            <?php endif; ?>
                                        </div>
                                        <div class="profile-feed__body">
                                            <div class="profile-feed__meta">
                                                <span><?= $h($actionLabel($item)) ?></span>
                                                <time><?= $h($fmtDate($item['created_at'] ?? null, true)) ?></time>
                                            </div>
                                            <a class="profile-feed__title" href="<?= $h($threadUrl) ?>"><?= $h($item['thread_title'] ?? '') ?></a>
                                            <?php if (!empty($item['excerpt'])): ?>
                                                <p class="profile-feed__excerpt"><?= $h($item['excerpt']) ?></p>
                                            <?php endif; ?>
                                            <div class="profile-feed__foot">
                                                <?php if (!empty($item['category_title'])): ?>
                                                    <span class="profile-feed__cat"><?= $h($item['category_title']) ?></span>
                                                <?php endif; ?>
                                                <a href="<?= $h($threadUrl) ?>">К теме →</a>
                                            </div>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>

                    <?php elseif ($tab === 'topics'): ?>
                        <div class="profile-panel__head">
                            <h2>Темы</h2>
                        </div>
                        <?php if (!$topics): ?>
                            <p class="profile-empty">Тем пока нет</p>
                        <?php else: ?>
                            <ul class="profile-list">
                                <?php foreach ($topics as $t):
                                    $tUrl = url('/forums/' . rawurlencode($t['slug'] ?? ''));
                                ?>
                                    <li class="profile-list__item">
                                        <div>
                                            <a class="profile-list__title" href="<?= $h($tUrl) ?>"><?= $h($t['title'] ?? '') ?></a>
                                            <div class="profile-list__meta">
                                                <?php if (!empty($t['category_title'])): ?>
                                                    <span><?= $h($t['category_title']) ?></span>
                                                <?php endif; ?>
                                                <span><?= (int)($t['posts_count'] ?? 0) ?> сообщ.</span>
                                                <span><?= $h($fmtDate($t['created_at'] ?? null, true)) ?></span>
                                            </div>
                                        </div>
                                        <div class="profile-list__flags">
                                            <?php if (!empty($t['is_sticky'])): ?><span class="pill">Закреп</span><?php endif; ?>
                                            <?php if (!empty($t['is_locked'])): ?><span class="pill pill--muted">Закрыта</span><?php endif; ?>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>

                    <?php elseif ($tab === 'posts'): ?>
                        <div class="profile-panel__head">
                            <h2>Сообщения</h2>
                        </div>
                        <?php if (!$posts): ?>
                            <p class="profile-empty">Сообщений пока нет</p>
                        <?php else: ?>
                            <ul class="profile-feed">
                                <?php foreach ($posts as $p):
                                    $pUrl = url('/forums/' . rawurlencode($p['thread_slug'] ?? ''));
                                ?>
                                    <li class="profile-feed__item">
                                        <div class="profile-feed__body">
                                            <div class="profile-feed__meta">
                                                <span>В теме</span>
                                                <time><?= $h($fmtDate($p['created_at'] ?? null, true)) ?></time>
                                            </div>
                                            <a class="profile-feed__title" href="<?= $h($pUrl) ?>"><?= $h($p['thread_title'] ?? '') ?></a>
                                            <?php if (!empty($p['excerpt'])): ?>
                                                <p class="profile-feed__excerpt"><?= $h($p['excerpt']) ?></p>
                                            <?php endif; ?>
                                            <div class="profile-feed__foot">
                                                <?php if (!empty($p['category_title'])): ?>
                                                    <span class="profile-feed__cat"><?= $h($p['category_title']) ?></span>
                                                <?php endif; ?>
                                                <a href="<?= $h($pUrl) ?>">Открыть →</a>
                                            </div>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>

                    <?php else: /* about */ ?>
                        <div class="profile-panel__head">
                            <h2>О себе</h2>
                        </div>
                        <?php if ($bio !== ''): ?>
                            <div class="profile-about">
                                <p><?= nl2br($h($bio)) ?></p>
                            </div>
                        <?php else: ?>
                            <p class="profile-empty">
                                <?= $isOwn ? 'Вы ещё не заполнили раздел «О себе». Скоро это можно будет сделать в настройках.' : 'Пользователь пока ничего не рассказал о себе.' ?>
                            </p>
                        <?php endif; ?>

                        <div class="profile-about-meta">
                            <div>
                                <span class="profile-about-meta__label">На форуме с</span>
                                <strong><?= $h($fmtDate($createdAt)) ?></strong>
                            </div>
                            <div>
                                <span class="profile-about-meta__label">Роль</span>
                                <strong><?= $h($roleLabel) ?></strong>
                            </div>
                            <div>
                                <span class="profile-about-meta__label">Сообщений</span>
                                <strong><?= (int)$stats['posts'] ?></strong>
                            </div>
                            <div>
                                <span class="profile-about-meta__label">Тем</span>
                                <strong><?= (int)$stats['topics'] ?></strong>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($pages > 1 && in_array($tab, ['activity', 'topics', 'posts'], true)): ?>
                        <nav class="profile-pager" aria-label="Страницы">
                            <?php
                            $q = $tab === 'activity' ? [] : ['tab' => $tab];
                            for ($i = 1; $i <= $pages; $i++):
                                $q['page'] = $i;
                                $href = $baseProfile . '?' . http_build_query(array_filter($q, fn($v) => $v !== null && $v !== ''));
                                if ($tab === 'activity' && $i === 1) {
                                    $href = $baseProfile;
                                }
                            ?>
                                <a class="profile-pager__link <?= $i === $page ? 'is-active' : '' ?>" href="<?= $h($href) ?>"><?= $i ?></a>
                            <?php endfor; ?>
                        </nav>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>
</main>
