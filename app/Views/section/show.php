<?php
$section  = $section ?? [];
$parent   = $parent ?? null;
$threads  = $threads ?? [];
$page     = (int)($page ?? 1);
$pages    = (int)($pages ?? 1);
$total    = (int)($total ?? 0);
$canCreate = !empty($canCreate);
$slug = $section['slug'] ?? '';

$fmtDate = static function (?string $dt): string {
    if (!$dt) return '';
    $t = strtotime($dt);
    return $t ? date('d.m.Y, H:i', $t) : '';
};
?>
<link rel="stylesheet" href="<?= asset('styles/home.css') ?>">

<main class="home-page">
<div class="container home-wrap">

    <nav class="thread-crumbs text-muted" style="margin-bottom:12px;font-size:13px;display:flex;gap:6px;flex-wrap:wrap;">
        <a href="<?= url('/') ?>">Главная</a>
        <?php if ($parent): ?>
            <span>/</span>
            <span><?= htmlspecialchars($parent['title'] ?? '') ?></span>
        <?php endif; ?>
        <span>/</span>
        <span><?= htmlspecialchars($section['title'] ?? '') ?></span>
    </nav>

    <div class="home-hero">
        <div>
            <h1 class="home-hero__title"><?= htmlspecialchars($section['title'] ?? '') ?></h1>
            <?php if (!empty($section['description'])): ?>
                <p class="home-hero__desc"><?= htmlspecialchars($section['description']) ?></p>
            <?php endif; ?>
            <p class="text-muted" style="margin:8px 0 0;font-size:13px;">
                <?= $total ?> <?= $total === 1 ? 'тема' : 'тем' ?>
            </p>
        </div>
        <?php if ($canCreate): ?>
            <a class="home-btn home-btn--primary" href="<?= url('/forums/new?section=' . rawurlencode($slug)) ?>">+ Создать тему</a>
        <?php endif; ?>
    </div>

    <section class="home-card">
        <?php if (!$threads): ?>
            <p class="text-muted">В этом разделе пока нет тем.</p>
        <?php else: ?>
            <ul class="home-threads">
                <?php foreach ($threads as $th): ?>
                    <li class="home-thread">
                        <div class="home-thread__body">
                            <?php if (!empty($th['is_sticky'])): ?>
                                <span class="thread-badge" style="background:#fff3cd;color:#856404;margin-right:6px;">Закреп</span>
                            <?php endif; ?>
                            <?php if (!empty($th['is_locked'])): ?>
                                <span class="thread-badge thread-badge--lock" style="margin-right:6px;">Закрыта</span>
                            <?php endif; ?>
                            <a class="home-thread__title" href="<?= url('/forums/' . rawurlencode($th['slug'] ?? '')) ?>">
                                <?= htmlspecialchars($th['title'] ?? '') ?>
                            </a>
                            <p class="home-thread__meta text-muted">
                                <?= htmlspecialchars($th['author_name'] ?? '') ?>
                                · <?= (int)($th['views'] ?? 0) ?> просм.
                            </p>
                        </div>
                        <div class="home-thread__stats">
                            <strong><?= (int)($th['posts_count'] ?? 0) ?></strong>
                            <span class="text-muted">
                                <?= htmlspecialchars($th['last_author'] ?? $th['author_name'] ?? '') ?>
                                · <?= $fmtDate($th['last_post_at'] ?? $th['created_at'] ?? null) ?>
                            </span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php if ($pages > 1): ?>
            <nav class="home-pager" style="display:flex;gap:8px;justify-content:center;margin-top:16px;flex-wrap:wrap;">
                <?php for ($i = 1; $i <= $pages; $i++): ?>
                    <?php if ($i === $page): ?>
                        <span class="home-btn home-btn--primary" style="padding:8px 12px;"><?= $i ?></span>
                    <?php else: ?>
                        <a class="home-btn home-btn--ghost" style="padding:8px 12px;"
                           href="<?= url('/section/' . rawurlencode($slug) . '?page=' . $i) ?>"><?= $i ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    </section>
</div>
</main>
