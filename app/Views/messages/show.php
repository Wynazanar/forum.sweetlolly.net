<?php
$peer = $peer ?? null;
$messages = $messages ?? [];
$conversations = $conversations ?? [];
$me = $me ?? [];
$error = $error ?? null;
$csrf = htmlspecialchars($csrf ?? ($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8');
$friendStatus = $friendStatus ?? 'none';
$unreadTotal = (int)($unreadTotal ?? 0);

$peerName = $peer ? (string)($peer['username'] ?? '') : '';
$meId = (int)($me['id'] ?? 0);

$h = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

$avatarUrl = static fn(array $u): string => avatar_url($u['avatar'] ?? null, (string)($u['username'] ?? 'player'));

$fmt = static function (?string $dt): string {
    if (!$dt) return '';
    $t = strtotime($dt);
    return $t ? date('d.m.Y, H:i', $t) : '';
};

$fmtShort = static function (?string $dt): string {
    if (!$dt) return '';
    $t = strtotime($dt);
    if (!$t) return '';
    return date('Y-m-d') === date('Y-m-d', $t) ? date('H:i', $t) : date('d.m', $t);
};
?>
<link rel="stylesheet" href="<?= asset('styles/social.css') ?>">

<main class="social-page pm-page">
    <div class="container pm-layout">
        <aside class="pm-sidebar social-card">
            <div class="pm-sidebar__head">
                <strong>Диалоги<?= $unreadTotal > 0 ? ' · ' . $unreadTotal : '' ?></strong>
                <a href="<?= url('/friends') ?>">Друзья</a>
            </div>
            <?php if ($conversations): ?>
                <ul class="pm-conv-list pm-conv-list--compact">
                    <?php foreach ($conversations as $c):
                        $p = $c['peer'] ?? [];
                        $n = (string)($p['username'] ?? '');
                        $active = $peerName !== '' && strcasecmp($n, $peerName) === 0;
                    ?>
                        <li>
                            <a class="pm-conv <?= $active ? 'is-active' : '' ?> <?= !empty($c['unread']) ? 'is-unread' : '' ?>"
                               href="<?= url('/messages/' . rawurlencode($n)) ?>">
                                <img class="pm-conv__avatar" src="<?= $h($avatarUrl($p)) ?>" alt="" width="40" height="40">
                                <div class="pm-conv__body">
                                    <div class="pm-conv__top">
                                        <strong><?= $h($n) ?></strong>
                                        <time><?= $h($fmtShort($c['last_at'] ?? null)) ?></time>
                                    </div>
                                    <div class="pm-conv__preview"><?= $h($c['preview'] ?? '') ?></div>
                                </div>
                                <?php if (!empty($c['unread'])): ?>
                                    <span class="pm-conv__badge"><?= (int)$c['unread'] > 99 ? '99+' : (int)$c['unread'] ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="social-empty" style="padding:12px">Пока нет диалогов</p>
            <?php endif; ?>
        </aside>

        <section class="pm-thread social-card">
            <?php if (!$peer): ?>
                <div class="pm-empty-state">
                    <div class="pm-empty-state__icon">💬</div>
                    <h2>Личные сообщения</h2>
                    <p>Выберите диалог слева или напишите игроку со страницы его профиля.</p>
                    <a class="btn btn-outline btn-sm" href="<?= url('/friends') ?>">Открыть друзей</a>
                </div>
            <?php else: ?>
                <header class="pm-thread__head">
                    <a class="pm-thread__user" href="<?= url('/profile/' . rawurlencode($peerName)) ?>">
                        <img src="<?= $h($avatarUrl($peer)) ?>" alt="" width="42" height="42">
                        <div>
                            <strong><?= $h($peerName) ?></strong>
                            <small><?= $friendStatus === 'accepted' ? 'В друзьях' : 'Профиль' ?></small>
                        </div>
                    </a>
                </header>

                <div class="pm-thread__messages" id="pm-scroll">
                    <?php if (!$messages): ?>
                        <p class="social-empty">Начните переписку — напишите первое сообщение ниже.</p>
                    <?php else: ?>
                        <?php foreach ($messages as $m):
                            $mine = (int)($m['sender_id'] ?? 0) === $meId;
                        ?>
                            <div class="pm-bubble <?= $mine ? 'is-mine' : 'is-theirs' ?>">
                                <div class="pm-bubble__text"><?= nl2br($h($m['content'] ?? '')) ?></div>
                                <time class="pm-bubble__time"><?= $h($fmt($m['created_at'] ?? null)) ?></time>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <?php if ($error): ?>
                    <div class="pm-error"><?= $h($error) ?></div>
                <?php endif; ?>

                <form class="pm-compose" method="post" action="<?= url('/messages/' . rawurlencode($peerName)) ?>">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                    <textarea name="content" rows="2" maxlength="5000" required placeholder="Напишите сообщение…"></textarea>
                    <button type="submit" class="btn btn-primary">Отправить</button>
                </form>
            <?php endif; ?>
        </section>
    </div>
</main>
<script>
(function () {
    var box = document.getElementById('pm-scroll');
    if (box) box.scrollTop = box.scrollHeight;
})();
</script>
