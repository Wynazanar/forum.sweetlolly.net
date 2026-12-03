<?php
$user = $user ?? [];
$roleLabel = $roleLabel ?? 'Игрок';
$tab = $tab ?? 'profile';
$csrf = htmlspecialchars($csrf ?? ($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8');
$errors = $errors ?? [];
$success = $success ?? null;
$notifyPrefs = $notifyPrefs ?? \App\Models\User::defaultNotificationPrefs();

$h = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$username = (string)($user['username'] ?? '');
$email = (string)($user['email'] ?? '');
$bio = (string)($user['bio'] ?? '');
$avatar = (string)($user['avatar'] ?? '');
$avatarSrc = avatar_url($avatar !== '' ? $avatar : null, $username);

$successMsg = match ($success) {
    'profile'        => 'Профиль сохранён',
    'password'       => 'Пароль обновлён',
    'avatar'         => 'Аватар обновлён',
    'notifications'  => 'Настройки уведомлений сохранены',
    default          => null,
};

$tabs = [
    'profile'       => 'Профиль',
    'avatar'        => 'Аватар',
    'security'      => 'Безопасность',
    'notifications' => 'Уведомления',
];

$prefLabels = [
    'friend_request'     => ['Заявки в друзья', 'Когда кто-то хочет добавить вас'],
    'private_message'    => ['Личные сообщения', 'Новые сообщения в ЛС'],
    'thread_reply'       => ['Ответы в темах', 'Новые сообщения в отслеживаемых темах'],
    'post_reply'         => ['Ответ на ваш пост', 'Когда отвечают именно вам'],
    'application_status' => ['Статус заявки', 'Принята, отклонена или нужны уточнения'],
    'application_reply'  => ['Ответы по заявке', 'Сообщения модераторов по заявкам'],
    'report_status'      => ['Статус жалобы', 'Жалоба рассмотрена'],
    'report_reply'       => ['Ответы по жалобе', 'Комментарии модерации'],
    'mention'            => ['Упоминания', 'Когда вас тегают через @ник'],
];
?>
<link rel="stylesheet" href="<?= asset('styles/social.css') ?>">
<link rel="stylesheet" href="<?= asset('styles/settings.css') ?>">

<main class="social-page settings-page">
    <div class="container settings-wrap">
        <header class="social-head">
            <div>
                <h1>Настройки аккаунта</h1>
                <p class="social-head__sub">Профиль, аватар, пароль и уведомления</p>
            </div>
            <a class="btn btn-outline btn-sm" href="<?= url('/profile/' . rawurlencode($username)) ?>">Мой профиль</a>
        </header>

        <?php if ($successMsg): ?>
            <div class="settings-alert settings-alert--ok"><?= $h($successMsg) ?></div>
        <?php endif; ?>

        <div class="settings-layout">
            <aside class="settings-aside social-card">
                <div class="settings-aside__user">
                    <img src="<?= $h($avatarSrc) ?>" alt="" width="64" height="64">
                    <div>
                        <strong><?= $h($username) ?></strong>
                        <small><?= $h($roleLabel) ?></small>
                    </div>
                </div>
                <nav class="settings-nav">
                    <?php foreach ($tabs as $key => $label): ?>
                        <a class="settings-nav__item <?= $tab === $key ? 'is-active' : '' ?>"
                           href="<?= url('/my/settings') . '?tab=' . $key ?>"><?= $h($label) ?></a>
                    <?php endforeach; ?>
                </nav>
                <div class="settings-aside__links">
                    <a href="<?= url('/my/threads') ?>">Мои темы</a>
                    <a href="<?= url('/my/subscriptions') ?>">Подписки</a>
                    <a href="<?= url('/friends') ?>">Друзья</a>
                    <a href="<?= url('/messages') ?>">Сообщения</a>
                </div>
            </aside>

            <section class="settings-main social-card">
                <?php if ($tab === 'profile'): ?>
                    <h2 class="settings-main__title">Профиль</h2>
                    <p class="settings-main__hint">Ник нельзя сменить здесь. Bio видно на странице профиля.</p>

                    <form method="post" action="<?= url('/my/settings/profile') ?>" class="settings-form">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                        <label class="settings-field">
                            <span>Никнейм</span>
                            <input type="text" value="<?= $h($username) ?>" disabled>
                        </label>
                        <label class="settings-field">
                            <span>Email</span>
                            <input type="email" name="email" value="<?= $h($email) ?>" required maxlength="255" autocomplete="email">
                            <?php if (!empty($errors['email'])): ?><em class="settings-error"><?= $h($errors['email']) ?></em><?php endif; ?>
                        </label>
                        <label class="settings-field">
                            <span>О себе <small>до 500 символов</small></span>
                            <textarea name="bio" rows="4" maxlength="500" placeholder="Коротко расскажите о себе…"><?= $h($bio) ?></textarea>
                            <?php if (!empty($errors['bio'])): ?><em class="settings-error"><?= $h($errors['bio']) ?></em><?php endif; ?>
                        </label>
                        <label class="settings-field">
                            <span>Текущий пароль <small>только если меняете email</small></span>
                            <input type="password" name="current_password" autocomplete="current-password" placeholder="••••••••">
                            <?php if (!empty($errors['current_password'])): ?><em class="settings-error"><?= $h($errors['current_password']) ?></em><?php endif; ?>
                        </label>
                        <div class="settings-actions">
                            <button type="submit" class="btn btn-primary">Сохранить</button>
                        </div>
                    </form>

                <?php elseif ($tab === 'avatar'): ?>
                    <h2 class="settings-main__title">Аватар</h2>
                    <p class="settings-main__hint">
                        Загруженный файл хранится как <code>uploads/avatars/<?= $h(avatar_safe_name($username)) ?>.*</code> —
                        при каждой новой загрузке старый файл заменяется. Без аватара показывается Minecraft-скин по нику.
                        Максимум <strong>2 МБ</strong>, форматы JPG / PNG / WEBP / GIF.
                    </p>

                    <div class="settings-avatar-preview">
                        <img src="<?= $h($avatarSrc) ?>" alt="" width="96" height="96" id="avatar-preview">
                        <div>
                            <strong>Сейчас</strong>
                            <small><?= $avatar !== '' ? $h(mb_strlen($avatar) > 60 ? mb_substr($avatar, 0, 57) . '…' : $avatar) : 'Скин по нику (nmsr)' ?></small>
                        </div>
                    </div>

                    <?php if (!empty($errors['avatar'])): ?>
                        <div class="settings-alert settings-alert--err"><?= $h($errors['avatar']) ?></div>
                    <?php endif; ?>

                    <form method="post" action="<?= url('/my/settings/avatar') ?>" class="settings-form" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                        <input type="hidden" name="avatar_action" value="upload">
                        <label class="settings-field">
                            <span>Загрузить файл</span>
                            <input type="file" name="avatar_file" accept="image/jpeg,image/png,image/webp,image/gif" required>
                        </label>
                        <div class="settings-actions">
                            <button type="submit" class="btn btn-primary">Загрузить и заменить</button>
                        </div>
                    </form>

                    <form method="post" action="<?= url('/my/settings/avatar') ?>" class="settings-form">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                        <input type="hidden" name="avatar_action" value="url">
                        <label class="settings-field">
                            <span>Или ссылка на изображение</span>
                            <input type="url" name="avatar_url" value="<?= $h(str_starts_with($avatar, 'http') ? $avatar : '') ?>" placeholder="https://…">
                        </label>
                        <div class="settings-actions">
                            <button type="submit" class="btn btn-outline">Сохранить URL</button>
                        </div>
                    </form>

                    <form method="post" action="<?= url('/my/settings/avatar') ?>" class="settings-form" onsubmit="return confirm('Сбросить аватар к скину по нику?');">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                        <input type="hidden" name="avatar_action" value="remove">
                        <button type="submit" class="btn btn-outline btn-sm">Сбросить аватар</button>
                    </form>

                <?php elseif ($tab === 'notifications'): ?>
                    <h2 class="settings-main__title">Уведомления</h2>
                    <p class="settings-main__hint">Выберите, о чём вам писать в колокольчик. Групповые уведомления модерации отключить нельзя.</p>

                    <form method="post" action="<?= url('/my/settings/notifications') ?>" class="settings-form">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                        <ul class="settings-prefs">
                            <?php foreach ($prefLabels as $key => $meta): ?>
                                <li class="settings-prefs__item">
                                    <label>
                                        <input type="checkbox" name="pref[<?= $h($key) ?>]" value="1" <?= !empty($notifyPrefs[$key]) ? 'checked' : '' ?>>
                                        <span>
                                            <strong><?= $h($meta[0]) ?></strong>
                                            <small><?= $h($meta[1]) ?></small>
                                        </span>
                                    </label>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <div class="settings-actions">
                            <button type="submit" class="btn btn-primary">Сохранить</button>
                        </div>
                    </form>

                <?php else: /* security */ ?>
                    <h2 class="settings-main__title">Безопасность</h2>
                    <p class="settings-main__hint">Смена пароля. Текущая сессия останется активной.</p>
                    <form method="post" action="<?= url('/my/settings/password') ?>" class="settings-form" autocomplete="off">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                        <label class="settings-field">
                            <span>Текущий пароль</span>
                            <input type="password" name="current_password" required autocomplete="current-password">
                            <?php if (!empty($errors['current_password'])): ?><em class="settings-error"><?= $h($errors['current_password']) ?></em><?php endif; ?>
                        </label>
                        <label class="settings-field">
                            <span>Новый пароль <small>минимум 8 символов</small></span>
                            <input type="password" name="new_password" required minlength="8" maxlength="128" autocomplete="new-password">
                            <?php if (!empty($errors['new_password'])): ?><em class="settings-error"><?= $h($errors['new_password']) ?></em><?php endif; ?>
                        </label>
                        <label class="settings-field">
                            <span>Повторите новый пароль</span>
                            <input type="password" name="new_password_confirm" required minlength="8" maxlength="128" autocomplete="new-password">
                            <?php if (!empty($errors['new_password_confirm'])): ?><em class="settings-error"><?= $h($errors['new_password_confirm']) ?></em><?php endif; ?>
                        </label>
                        <div class="settings-actions">
                            <button type="submit" class="btn btn-primary">Сменить пароль</button>
                        </div>
                    </form>
                <?php endif; ?>
            </section>
        </div>
    </div>
</main>
