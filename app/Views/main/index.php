<?php
use App\Services\AuthService;

$categories = $categories ?? [];
$recent     = $recent ?? [];
$online     = $online ?? [];
$stats      = $stats ?? ['members' => 0, 'topics' => 0, 'online' => 0];
$canCreate  = $canCreate ?? AuthService::check();

$fmtDate = static function (?string $dt): string {
    if (!$dt) return '';
    $t = strtotime($dt);
    return $t ? date('d.m, H:i', $t) : '';
};

$avatarUrl = static function (?string $avatar, string $nick): string {
    if ($avatar) {
        return str_starts_with($avatar, 'http') ? $avatar : url(ltrim($avatar, '/'));
    }
    return 'https://nmsr.nickac.dev/bust/' . rawurlencode($nick ?: 'player');
};
?>
<link rel="stylesheet" href="<?= asset('styles/home.css') ?>">

<main class="home-page">
<div class="container home-wrap">

    <div class="home-grid">
        <div class="home-main">

            <!-- Категории → разделы (без списка всех тем) -->
            <?php if (!$categories): ?>
                <section class="home-card">
                    <p class="text-muted">Разделы пока не настроены.</p>
                </section>
            <?php endif; ?>

            <?php foreach ($categories as $cat):
                $secs = $cat['sections'] ?? [];
            ?>
            <section class="home-cat">
                <div class="home-cat__head">
                    <?= htmlspecialchars($cat['title'] ?? 'Категория') ?>
                </div>
                <ul class="home-cat__list">
                    <?php if (!$secs): ?>
                        <?php /* категория без дочерних — сама как раздел */ ?>
                        <li class="home-sec-row">
                            <div class="home-sec-row__icon" aria-hidden="true">☰</div>
                            <div class="home-sec-row__info">
                                <a class="home-sec-row__name" href="<?= url('/section/' . rawurlencode($cat['slug'] ?? '')) ?>">
                                    <?= htmlspecialchars($cat['title'] ?? '') ?>
                                </a>
                                <?php if (!empty($cat['description'])): ?>
                                    <p class="home-sec-row__desc"><?= htmlspecialchars($cat['description']) ?></p>
                                <?php endif; ?>
                                <span class="home-sec-row__meta">
                                    Тем: <?= (int)($cat['topics_count'] ?? 0) ?>
                                    · Сообщений: <?= (int)($cat['posts_count'] ?? 0) ?>
                                </span>
                            </div>
                        </li>
                    <?php endif; ?>

                    <?php foreach ($secs as $sec): ?>
                        <li class="home-sec-row">
                            <div class="home-sec-row__icon" aria-hidden="true">☰</div>
                            <div class="home-sec-row__info">
                                <a class="home-sec-row__name" href="<?= url('/section/' . rawurlencode($sec['slug'] ?? '')) ?>">
                                    <?= htmlspecialchars($sec['title'] ?? '') ?>
                                </a>
                                <?php if (!empty($sec['description'])): ?>
                                    <p class="home-sec-row__desc"><?= htmlspecialchars($sec['description']) ?></p>
                                <?php endif; ?>
                                <span class="home-sec-row__meta">
                                    Тем: <?= (int)($sec['topics_count'] ?? 0) ?>
                                    · Сообщений: <?= (int)($sec['posts_count'] ?? 0) ?>
                                </span>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
            <?php endforeach; ?>

            <!-- Свежие темы (один запрос, лимит) -->
            <section class="home-card">
                <div class="home-card__head">
                    <h2 class="home-card__title">Недавно обновлённые темы</h2>
                </div>
                <ul class="home-threads">
                    <?php if (!$recent): ?>
                        <li class="text-muted" style="padding:12px 0;">Пока нет активности.</li>
                    <?php endif; ?>
                    <?php foreach ($recent as $th): ?>
                        <li class="home-thread">
                            <div class="home-thread__body">
                                <a class="home-thread__title" href="<?= url('/forums/' . rawurlencode($th['slug'] ?? '')) ?>">
                                    <?= htmlspecialchars($th['title'] ?? '') ?>
                                </a>
                                <p class="home-thread__meta text-muted">
                                    <?= htmlspecialchars($th['category_title'] ?? '') ?>
                                    · <?= htmlspecialchars($th['author_name'] ?? '') ?>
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
            </section>
        </div>

        <!-- <aside class="home-side">
            <section class="home-card home-card--side">
                <h3 class="home-card__title">Сейчас на форуме</h3>
                <ul class="home-online">
                    <?php if (!$online): ?>
                        <li class="text-muted">Никого онлайн</li>
                    <?php endif; ?>
                    <?php foreach ($online as $u): ?>
                        <li class="home-online__item">
                            <img src="<?= htmlspecialchars($avatarUrl($u['avatar'] ?? null, $u['username'] ?? '')) ?>" alt="">
                            <span><?= htmlspecialchars($u['username'] ?? '') ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <p class="text-muted home-online__count"><?= (int)$stats['online'] ?> сейчас онлайн</p>
            </section>

            <section class="home-card home-card--side home-card--accent">
                <h3 class="home-card__title">Перед первым постом</h3>
                <p class="text-muted home-side__text">Выбери нужный раздел — так проще найти ответ и не плодить дубли.</p>
            </section>
        </aside> -->
    </div>
</div>
</main>
