<?php
use App\Components\Editor;
use App\Services\AuthService;

$editMode = !empty($editMode);
$editSlug = $editSlug ?? '';

$categories  = $categories ?? [];
$sectionsMap = $sectionsMap ?? [];
$sectionsFlat = $sectionsFlat ?? [];
$preSection  = $preSection ?? '';
$errors      = $errors ?? [];
$old         = $old ?? ['title' => '', 'section_id' => 0, 'subscribe' => 1];
$user        = $user ?? AuthService::user();
$csrf        = htmlspecialchars($csrf ?? ($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8');

$nick = $user['username'] ?? 'Игрок';
$avatar = $user['avatar'] ?? '';
$avatarUrl = avatar_url($avatar ?: null, $nick ?: 'player');

// preselect section by slug
$selectedSectionId = (int)($old['section_id'] ?? 0);
if ($selectedSectionId <= 0 && $preSection !== '') {
    foreach ($sectionsFlat as $id => $label) {
        // flat may be id => "Cat / Section" — match via categories tree not available; skip
    }
}

// $categories: [id => title], $sectionsMap: [parentId => [sectionId => title]]
$optGroups = [];
foreach ($categories as $cid => $ctitle) {
    $cid = (int)$cid;
    $optGroups[$cid] = [
        'title' => is_array($ctitle) ? ($ctitle['title'] ?? '') : (string)$ctitle,
        'sections' => $sectionsMap[$cid] ?? [],
    ];
}
?>
<link rel="stylesheet" href="<?= asset('styles/thread-create.css') ?>">

<main class="tc-page">
<div class="container tc-wrap">

    <nav class="tc-crumbs text-muted">
        <a href="<?= url('/') ?>">Главная</a>
        <span>/</span>
        <a href="<?= url('/') ?>">Форум</a>
        <span>/</span>
        <span><?= !empty($editMode) ? 'Редактирование темы' : 'Новая тема' ?></span>
    </nav>

    <header class="tc-hero">
        <h1 data-edit="<?= $editMode ? '1' : '0' ?>" class="tc-hero__title">Начнём новый разговор</h1>
        <p class="tc-hero__desc">Задай вопрос, поделись идеей или расскажи о своём опыте. Хорошая тема начинается с понятного заголовка.</p>
    </header>

    <div class="tc-grid">
        <div class="tc-main">
            <?php if (!empty($_GET['saved']) && $_GET['saved'] === 'draft'): ?>
                <div class="tc-alert">Черновик сохранён. Продолжить можно позже из списка своих тем.</div>
            <?php endif; ?>

            <?php if ($errors): ?>
                <div class="tc-alert tc-alert--danger">
                    <?php foreach ($errors as $msg): ?>
                        <div><?= htmlspecialchars(is_string($msg) ? $msg : json_encode($msg, JSON_UNESCAPED_UNICODE)) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= $editMode ? url('/forums/' . rawurlencode($editSlug) . '/update-thread') : url('/forums/create') ?>" class="tc-card" id="thread-create-form">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">

                <div class="tc-author">
                    <img class="tc-author__avatar" src="<?= htmlspecialchars($avatarUrl) ?>" alt="" width="40" height="40">
                    <div>
                        <div class="tc-author__name"><?= htmlspecialchars($nick) ?></div>
                        <div class="tc-author__meta text-muted">Публикация от твоего имени</div>
                    </div>
                    <span class="tc-pill" id="tc-status-pill">Новая</span>
                </div>

                <div class="tc-row">
                    <label class="tc-field">
                        <span class="tc-label">Раздел <em>*</em></span>
                        <select name="section_id" id="section_id" required>
                            <option value="">Выберите раздел…</option>
                            <?php foreach ($optGroups as $cid => $group): ?>
                                <?php if (empty($group['sections'])) continue; ?>
                                <optgroup label="<?= htmlspecialchars($group['title']) ?>">
                                    <?php foreach ($group['sections'] as $sid => $stitle): ?>
                                        <option value="<?= (int)$sid ?>"
                                            <?= $selectedSectionId === (int)$sid ? 'selected' : '' ?>>
                                            <?= htmlspecialchars(is_array($stitle) ? ($stitle['title'] ?? '') : (string)$stitle) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label class="tc-field">
                        <span class="tc-label">Тип темы</span>
                        <select name="thread_type" id="thread_type">
                            <option value="discussion">Обсуждение</option>
                            <option value="question">Вопрос</option>
                            <option value="guide">Гайд</option>
                            <option value="news">Новость</option>
                        </select>
                    </label>
                </div>

                <label class="tc-field">
                    <span class="tc-label">Название темы <em>*</em></span>
                    <input type="text" name="title" id="thread_title" required maxlength="180"
                           value="<?= htmlspecialchars($old['title'] ?? '') ?>"
                           placeholder="Например: Давайте обсудим защиту базы в команде">
                    <span class="tc-hint text-muted">Выбери заголовок, по которому другие сразу поймут тему.</span>
                </label>

                <div class="tc-field">
                    <div class="tc-label-row">
                        <span class="tc-label">Сообщение <em>*</em></span>
                    </div>
                    <?= Editor::make([
                        'name'        => 'content_blocks',
                        'mode'        => 'full',
                        'placeholder' => 'Напиши текст темы… Можно добавить фото.',
                    ]) ?>
                    <span class="tc-hint text-muted">Поддерживается форматирование текста и изображения.</span>
                </div>

                <label class="tc-check">
                    <input type="checkbox" name="subscribe" value="1" <?= !empty($old['subscribe']) ? 'checked' : '' ?>>
                    <span>Следить за ответами в этой теме</span>
                </label>

                <div class="tc-actions">
                    <a href="<?= url('/') ?>" class="btn btn-secondary">Отмена</a>
                    <button type="submit" name="action" value="draft" class="btn btn-outline">Сохранить черновик</button>
                    <button type="submit" name="action" value="publish" class="btn btn-primary">Опубликовать тему</button>
                </div>
            </form>
        </div>

        <aside class="tc-side">
            <section class="tc-side-card tc-side-card--tips">
                <h3>Чтобы тебя поняли</h3>
                <ol>
                    <li>Проверь, нет ли похожей темы в поиске.</li>
                    <li>Опиши, что хочешь обсудить, и добавь контекст.</li>
                    <li>Для ошибки укажи режим, дату и шаги повторения.</li>
                    <li>Не публикуй пароли и личные данные.</li>
                </ol>
            </section>

            <section class="tc-side-card">
                <h3>Перед отправкой</h3>
                <p class="text-muted" id="tc-preview-section">Выбери раздел — тема появится там.</p>
                <p class="text-muted">Проверь текст и вложения в редакторе.</p>
            </section>
        </aside>
    </div>
</div>
</main>

<script>
(function () {
    const sel = document.getElementById('section_id');
    const pill = document.getElementById('tc-status-pill');
    const prev = document.getElementById('tc-preview-section');
    if (sel && prev) {
        const update = function () {
            const opt = sel.options[sel.selectedIndex];
            if (opt && opt.value) {
                prev.textContent = 'Тема появится в разделе «' + opt.text + '».';
            } else {
                prev.textContent = 'Выбери раздел — тема появится там.';
            }
        };
        sel.addEventListener('change', update);
        update();
    }
    document.querySelectorAll('button[name="action"]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!pill) return;
            pill.textContent = btn.value === 'draft' ? 'Черновик' : 'Публикация';
        });
    });
})();
</script>
