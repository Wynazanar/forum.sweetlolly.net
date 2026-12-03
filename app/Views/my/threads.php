<?php
$items  = $items ?? [];
$status = $status ?? 'all';
$counts = $counts ?? [];
$page   = max(1, (int)($page ?? 1));
$pages  = max(1, (int)($pages ?? 1));
$total  = (int)($total ?? 0);
$csrf   = htmlspecialchars($csrf ?? ($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8');
$flash  = $flash ?? null;
$flashOk = !empty($flashOk);

$h = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$fmt = static function (?string $dt): string {
    if (!$dt) return '—';
    $t = strtotime($dt);
    return $t ? date('d.m.Y, H:i', $t) : $dt;
};
$statusLabel = static function (string $s): string {
    return match ($s) {
        'published' => 'Опубликована',
        'draft'     => 'Черновик',
        'pending'   => 'На проверке',
        'rejected'  => 'Отклонена',
        default     => $s,
    };
};
$tabs = [
    'all'       => 'Все',
    'published' => 'Опубликованные',
    'draft'     => 'Черновики',
    'pending'   => 'На проверке',
    'rejected'  => 'Отклонённые',
];
?>
<link rel="stylesheet" href="<?= asset('styles/social.css') ?>">
<link rel="stylesheet" href="<?= asset('styles/profile.css') ?>">

<main class="social-page">
    <div class="container">
        <header class="social-head">
            <div>
                <h1>Мои темы</h1>
                <p class="social-head__sub">Черновики, опубликованные и темы на модерации</p>
            </div>
            <a class="btn btn-primary btn-sm" href="<?= url('/forums/new') ?>">Новая тема</a>
        </header>

        <?php if ($flash !== null): ?>
            <div class="social-card" style="padding:12px 16px;<?= $flashOk ? 'border-color:rgba(54,201,120,.35);' : 'border-color:rgba(216,68,97,.35);' ?>">
                <?php if ($flashOk): ?>
                    <?php if ($flash === 'saved'): ?>Черновик сохранён.<?php else: ?>Готово.<?php endif; ?>
                <?php else: ?>
                    Не удалось выполнить действие.
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <nav class="profile-tabs" style="margin-bottom:14px;">
            <?php foreach ($tabs as $key => $label):
                $href = url('/my/threads') . ($key === 'all' ? '' : ('?status=' . $key));
                $cnt = (int)($counts[$key] ?? 0);
            ?>
                <a class="profile-tabs__item <?= $status === $key ? 'is-active' : '' ?>" href="<?= $h($href) ?>">
                    <?= $h($label) ?>
                    <span class="profile-tabs__count"><?= $cnt ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <section class="social-card">
            <?php if (!$items): ?>
                <p class="social-empty">
                    <?php if ($status === 'draft'): ?>
                        Черновиков нет. При создании темы можно сохранить её как черновик.
                    <?php else: ?>
                        Тем в этом разделе пока нет.
                    <?php endif; ?>
                </p>
            <?php else: ?>
                <ul class="profile-list">
                    <?php foreach ($items as $t):
                        $st = (string)($t['status'] ?? 'published');
                        $slug = (string)($t['slug'] ?? '');
                        $openUrl = url('/forums/' . rawurlencode($slug));
                        $canDelete = in_array($st, ['draft', 'rejected'], true);
                        $canPublish = $st === 'draft';
                    ?>
                        <li class="profile-list__item">
                            <div style="min-width:0;flex:1;">
                                <a class="profile-list__title" href="<?= $h($openUrl) ?>"><?= $h($t['title'] ?? '') ?></a>
                                <div class="profile-list__meta">
                                    <span class="pill <?= $st === 'published' ? '' : 'pill--muted' ?>"><?= $h($statusLabel($st)) ?></span>
                                    <?php if (!empty($t['category_title'])): ?>
                                        <span><?= $h($t['category_title']) ?></span>
                                    <?php endif; ?>
                                    <span><?= (int)($t['posts_count'] ?? 0) ?> сообщ.</span>
                                    <span><?= $h($fmt($t['updated_at'] ?? $t['created_at'] ?? null)) ?></span>
                                </div>
                            </div>
                            <div class="social-list__actions">
                                <a class="btn btn-outline btn-sm" href="<?= $h($openUrl) ?>">Открыть</a>
                                <a class="btn btn-outline btn-sm" href="<?= url('/forums/' . rawurlencode($slug) . '/edit-thread') ?>">Изменить</a>
                                <?php if ($canPublish): ?>
                                    <form method="post" action="<?= url('/my/threads/publish') ?>">
                                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                        <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                                        <button type="submit" class="btn btn-primary btn-sm">Опубликовать</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($canDelete): ?>
                                    <form method="post" action="<?= url('/my/threads/delete') ?>" onsubmit="return confirm('Удалить тему безвозвратно?');">
                                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                        <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                                        <button type="submit" class="btn btn-outline btn-sm">Удалить</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php if ($pages > 1): ?>
                <nav class="profile-pager" aria-label="Страницы">
                    <?php for ($i = 1; $i <= $pages; $i++):
                        $q = ['page' => $i];
                        if ($status !== 'all') $q['status'] = $status;
                        $href = url('/my/threads') . '?' . http_build_query($q);
                    ?>
                        <a class="profile-pager__link <?= $i === $page ? 'is-active' : '' ?>" href="<?= $h($href) ?>"><?= $i ?></a>
                    <?php endfor; ?>
                </nav>
            <?php endif; ?>
        </section>
    </div>
</main>
