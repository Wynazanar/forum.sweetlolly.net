<?php
$items = $items ?? [];
$page = (int)($page ?? 1);
$pages = (int)($pages ?? 1);
$total = (int)($total ?? 0);
$h = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$fmt = static function (?string $dt): string {
    if (!$dt) return '—';
    $t = strtotime($dt);
    return $t ? date('d.m.Y, H:i', $t) : $dt;
};
?>
<link rel="stylesheet" href="<?= asset('styles/social.css') ?>">
<link rel="stylesheet" href="<?= asset('styles/profile.css') ?>">
<main class="social-page">
<div class="container">
    <header class="social-head">
        <div>
            <h1>Мои подписки</h1>
            <p class="social-head__sub">Темы, которые вы отслеживаете · <?= (int)$total ?></p>
        </div>
        <a class="btn btn-outline btn-sm" href="<?= url('/my/threads') ?>">Мои темы</a>
    </header>
    <section class="social-card">
        <?php if (!$items): ?>
            <p class="social-empty">Пока нет подписок. Нажмите «Отслеживать» в теме.</p>
        <?php else: ?>
            <ul class="profile-list">
                <?php foreach ($items as $t): ?>
                    <li class="profile-list__item">
                        <div style="min-width:0;flex:1;">
                            <a class="profile-list__title" href="<?= url('/forums/' . rawurlencode((string)$t['slug'])) ?>">
                                <?= $h($t['title'] ?? '') ?>
                            </a>
                            <div class="profile-list__meta">
                                <span><?= $h($t['category_title'] ?? '') ?></span>
                                <span><?= (int)($t['posts_count'] ?? 0) ?> сообщ.</span>
                                <span><?= $h($fmt($t['last_post_at'] ?? null)) ?></span>
                            </div>
                        </div>
                        <div class="social-list__actions">
                            <a class="btn btn-outline btn-sm" href="<?= url('/forums/' . rawurlencode((string)$t['slug'])) ?>">Открыть</a>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if ($pages > 1): ?>
            <nav class="profile-pager">
                <?php for ($i = 1; $i <= $pages; $i++): ?>
                    <a class="profile-pager__link <?= $i === $page ? 'is-active' : '' ?>"
                       href="<?= url('/my/subscriptions') . '?page=' . $i ?>"><?= $i ?></a>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    </section>
</div>
</main>
