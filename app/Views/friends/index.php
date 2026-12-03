<?php
$friends  = $friends ?? [];
$incoming = $incoming ?? [];
$outgoing = $outgoing ?? [];
$csrf     = htmlspecialchars($csrf ?? ($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8');
$h = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

$avatarUrl = static fn(array $u): string => avatar_url($u['avatar'] ?? null, (string)($u['username'] ?? 'player'));
?>
<link rel="stylesheet" href="<?= asset('styles/social.css') ?>">

<main class="social-page">
    <div class="container">
        <header class="social-head">
            <div>
                <h1>Друзья</h1>
                <p class="social-head__sub">Заявки, список друзей и быстрый переход в профиль</p>
            </div>
            <a class="btn btn-outline btn-sm" href="<?= url('/messages') ?>">Сообщения</a>
        </header>

        <?php if ($incoming): ?>
            <section class="social-card">
                <h2 class="social-card__title">Входящие заявки <span class="social-badge"><?= count($incoming) ?></span></h2>
                <ul class="social-list">
                    <?php foreach ($incoming as $u):
                        $name = (string)($u['username'] ?? '');
                    ?>
                        <li class="social-list__item">
                            <a class="social-user" href="<?= url('/profile/' . rawurlencode($name)) ?>">
                                <img src="<?= $h($avatarUrl($u)) ?>" alt="" width="44" height="44">
                                <span>
                                    <strong><?= $h($name) ?></strong>
                                    <small>Хочет добавить вас в друзья</small>
                                </span>
                            </a>
                            <div class="social-list__actions">
                                <form method="post" action="<?= url('/friends/accept') ?>">
                                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                    <input type="hidden" name="from_user_id" value="<?= (int)$u['id'] ?>">
                                    <button type="submit" class="btn btn-primary btn-sm">Принять</button>
                                </form>
                                <form method="post" action="<?= url('/friends/reject') ?>">
                                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                    <input type="hidden" name="from_user_id" value="<?= (int)$u['id'] ?>">
                                    <button type="submit" class="btn btn-outline btn-sm">Отклонить</button>
                                </form>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

        <?php if ($outgoing): ?>
            <section class="social-card">
                <h2 class="social-card__title">Исходящие заявки</h2>
                <ul class="social-list">
                    <?php foreach ($outgoing as $u):
                        $name = (string)($u['username'] ?? '');
                    ?>
                        <li class="social-list__item">
                            <a class="social-user" href="<?= url('/profile/' . rawurlencode($name)) ?>">
                                <img src="<?= $h($avatarUrl($u)) ?>" alt="" width="44" height="44">
                                <span>
                                    <strong><?= $h($name) ?></strong>
                                    <small>Ожидает ответа</small>
                                </span>
                            </a>
                            <div class="social-list__actions">
                                <form method="post" action="<?= url('/friends/remove') ?>">
                                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                    <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                    <button type="submit" class="btn btn-outline btn-sm">Отменить</button>
                                </form>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

        <section class="social-card">
            <h2 class="social-card__title">Мои друзья <?= $friends ? '· ' . count($friends) : '' ?></h2>
            <?php if (!$friends): ?>
                <p class="social-empty">Пока нет друзей. Найдите игрока на форуме и отправьте заявку с его профиля.</p>
            <?php else: ?>
                <ul class="social-list">
                    <?php foreach ($friends as $u):
                        $name = (string)($u['username'] ?? '');
                    ?>
                        <li class="social-list__item">
                            <a class="social-user" href="<?= url('/profile/' . rawurlencode($name)) ?>">
                                <img src="<?= $h($avatarUrl($u)) ?>" alt="" width="44" height="44">
                                <span>
                                    <strong><?= $h($name) ?></strong>
                                    <?php if (!empty($u['role_name'])): ?>
                                        <small><?= $h($u['role_name']) ?></small>
                                    <?php endif; ?>
                                </span>
                            </a>
                            <div class="social-list__actions">
                                <a class="btn btn-primary btn-sm" href="<?= url('/messages/' . rawurlencode($name)) ?>">Написать</a>
                                <form method="post" action="<?= url('/friends/remove') ?>" onsubmit="return confirm('Удалить из друзей?');">
                                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                    <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                    <button type="submit" class="btn btn-outline btn-sm">Удалить</button>
                                </form>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>
</main>
