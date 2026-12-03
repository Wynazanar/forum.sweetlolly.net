<?php
$conversations = $conversations ?? [];
$unreadTotal = (int)($unreadTotal ?? 0);
$csrf = htmlspecialchars($csrf ?? ($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8');
$me = $me ?? [];
$h = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

$avatarUrl = static function (array $u): string {
    $a = (string)($u['avatar'] ?? '');
    $n = (string)($u['username'] ?? 'player');
    if ($a !== '') {
        return str_starts_with($a, 'http') ? $a : url(ltrim($a, '/'));
    }
    return 'https://nmsr.nickac.dev/bust/' . rawurlencode($n);
};

$fmt = static function (?string $dt): string {
    if (!$dt) return '';
    $t = strtotime($dt);
    if (!$t) return '';
    if (date('Y-m-d') === date('Y-m-d', $t)) {
        return date('H:i', $t);
    }
    return date('d.m.Y', $t);
};
?>
<link rel="stylesheet" href="<?= asset('styles/social.css') ?>">

<main class="social-page">
    <div class="container">
        <header class="social-head">
            <div>
                <h1>Сообщения<?= $unreadTotal > 0 ? ' <span class="social-badge">' . $unreadTotal . '</span>' : '' ?></h1>
                <p class="social-head__sub">Личные переписки с игроками форума</p>
            </div>
            <a class="social-btn social-btn--ghost" href="<?= url('/friends') ?>">Друзья</a>
        </header>

        <section class="social-card">
            <?php if (!$conversations): ?>
                <p class="social-empty">
                    Диалогов пока нет.<br>
                    Откройте профиль игрока и нажмите «Написать сообщение» или напишите другу со страницы друзей.
                </p>
            <?php else: ?>
                <ul class="pm-conv-list">
                    <?php foreach ($conversations as $c):
                        $peer = $c['peer'] ?? [];
                        $name = (string)($peer['username'] ?? '');
                        $unread = (int)($c['unread'] ?? 0);
                        $mine = (int)($c['last_sender_id'] ?? 0) === (int)($me['id'] ?? 0);
                    ?>
                        <li>
                            <a class="pm-conv <?= $unread ? 'is-unread' : '' ?>" href="<?= url('/messages/' . rawurlencode($name)) ?>">
                                <img class="pm-conv__avatar" src="<?= $h($avatarUrl($peer)) ?>" alt="" width="48" height="48">
                                <div class="pm-conv__body">
                                    <div class="pm-conv__top">
                                        <strong><?= $h($name) ?></strong>
                                        <time><?= $h($fmt($c['last_at'] ?? null)) ?></time>
                                    </div>
                                    <div class="pm-conv__preview">
                                        <?php if ($mine): ?><span class="pm-conv__you">Вы:</span><?php endif; ?>
                                        <?= $h($c['preview'] ?? '') ?>
                                    </div>
                                </div>
                                <?php if ($unread > 0): ?>
                                    <span class="pm-conv__badge"><?= $unread > 99 ? '99+' : $unread ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>
</main>
