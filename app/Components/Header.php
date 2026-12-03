<?php
namespace App\Components;

use App\Services\AuthService;
use App\Models\Role;
use App\Components\Notify;

class Header
{
    public function render(): string
    {
        $user = AuthService::user();
        $loggedIn = $user !== null;

        $nickname = '';
        $role = 'Игрок';
        $isAdminBtnVisible = false;

        if ($loggedIn) {
            $nickname = (string)($user['username'] ?? '');
            try {
                $role = (new Role())->label($user['role_name'] ?? '') ?: 'Игрок';
            } catch (\Throwable $e) {
                $role = (string)($user['role_name'] ?? 'Игрок');
            }
            // Любое право, открывающее модерацию (в т.ч. только просмотр игроков/тем)
            $isAdminBtnVisible = AuthService::canAccessModeration();
        }

        ob_start();
        ?>
        <link rel="stylesheet" href="<?= asset('styles/header.css'); ?>">
        <header>
            <div class="container">
                <div class="header">
                    <a href="<?= url('/') ?>" class="logo">
                        <svg width="30" height="30" viewBox="0 0 26 26" fill="currentColor"
                             xmlns="http://www.w3.org/2000/svg">
                            <path d="M25.0956 8.23612C26.6282 12.138 26.2493 16.708 23.68 20.4108C21.1107 24.1137 16.9622 26.0683 12.7707 25.9982L25.0956 8.23612Z"/>
                            <path d="M15.8284 0.309587C17.426 0.665061 18.983 1.32942 20.4108 2.32014C21.8384 3.31078 23.0054 4.5367 23.8975 5.90877L10.1714 25.6904C8.57391 25.3349 7.01698 24.6708 5.58931 23.6801C4.16151 22.6894 2.99446 21.4632 2.10229 20.0909L15.8284 0.309587Z"/>
                            <path d="M2.32007 5.58943C4.88929 1.88673 9.03749 -0.0681167 13.2288 0.00181279L0.904213 17.7639C-0.628283 13.8621 -0.249101 9.29214 2.32007 5.58943Z"/>
                        </svg>
                        <div class="header-title">
                            <h2>SWEETLOLLY</h2>
                            <h3 id="textBlock">Форум</h3>
                        </div>
                    </a>

                    <div class="user-theme">
                        <button type="button" class="header-icon-btn header-search-btn" id="search-open" title="Поиск (Ctrl+K)" aria-label="Поиск">
                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 24 24">
                                <path d="M15.5 14h-.79l-.28-.27A6.47 6.47 0 0 0 16 9.5 6.5 6.5 0 1 0 9.5 16c1.61 0 3.09-.59 4.23-1.57l.27.28v.79l5 4.99L20.49 19zm-6 0C7.01 14 5 11.99 5 9.5S7.01 5 9.5 5 14 7.01 14 9.5 11.99 14 9.5 14"/>
                            </svg>
                        </button>
                        <div class="theme-toggle" data-theme-toggle></div>

                        <?php if ($isAdminBtnVisible): ?>
                            <a href="<?= url('/moderation/') ?>" title="Панель модерации" aria-label="Панель модерации">
                                <svg  xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 24 24" >
                                    <rect width="8" height="8" x="13" y="3" rx="1.5" ry="1.5"></rect><rect width="8" height="18" x="3" y="3" rx="1.5" ry="1.5"></rect><rect width="8" height="8" x="13" y="13" rx="1.5" ry="1.5"></rect>
                                </svg>
                            </a>
                        <?php endif; ?>

                        <div class="header-separator"></div>
                        
                        <?php if ($loggedIn): ?>
                            <a href="<?= url('/friends') ?>" class="header-icon-btn" title="Друзья" aria-label="Друзья">
                                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 24 24">
                                    <path d="M16 11c1.66 0 2.99-1.34 2.99-3S17.66 5 16 5s-3 1.34-3 3 1.34 3 3 3m-8 0c1.66 0 2.99-1.34 2.99-3S9.66 5 8 5 5 6.34 5 8s1.34 3 3 3m0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5C15 14.17 10.33 13 8 13m8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5"/>
                                </svg>
                            </a>
                            <a href="<?= url('/messages') ?>" class="header-icon-btn" title="Сообщения" aria-label="Сообщения">
                                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 24 24">
                                    <path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2"/>
                                </svg>
                            </a>
                            <?= Notify::make() ?>

                            <div class="user user-logged">
                                <a class="user-logg-a"
                                   href="<?= url('/profile/'.rawurlencode($nickname)) ?>">
                                    <img src="<?= htmlspecialchars(avatar_url($user['avatar'] ?? null, $nickname), ENT_QUOTES, 'UTF-8') ?>"
                                         alt="avatar">
                                    <div>
                                        <h6><?= htmlspecialchars($nickname !== '' ? $nickname : 'Игрок') ?></h6>
                                        <p><?= htmlspecialchars($role !== '' ? $role : 'Игрок') ?></p>
                                    </div>
                                </a>
                                <a href="<?= url('logout/') ?>" class="logout" title="Выйти">
                                    <svg width="20" height="20" fill="currentColor" viewBox="0 0 24 24"
                                         transform="scale(-1,1)">
                                        <path d="M15 11H8v2h7v4l6-5-6-5z"/>
                                        <path d="M5 21h7v-2H5V5h7V3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2"/>
                                    </svg>
                                </a>
                            </div>
                        <?php else: ?>
                            <a class="user" href="<?= url('login') ?>">
                                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor"
                                     viewBox="0 0 24 24">
                                    <path d="M12 2a5 5 0 1 0 0 10 5 5 0 1 0 0-10M4 22h16c.55 0 1-.45 1-1v-1c0-3.86-3.14-7-7-7h-4c-3.86 0-7 3.14-7 7v1c0 .55.45 1 1 1"/>
                                </svg>
                                <p>Войти</p>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </header>

        <link rel="stylesheet" href="<?= asset('styles/search.css') ?>">
        <div class="search-palette-backdrop" id="search-palette" hidden>
            <div class="search-palette" role="dialog" aria-modal="true" aria-label="Поиск">
                <div class="search-palette__input-wrap">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M15.5 14h-.79l-.28-.27A6.47 6.47 0 0 0 16 9.5 6.5 6.5 0 1 0 9.5 16c1.61 0 3.09-.59 4.23-1.57l.27.28v.79l5 4.99L20.49 19zm-6 0C7.01 14 5 11.99 5 9.5S7.01 5 9.5 5 14 7.01 14 9.5 11.99 14 9.5 14"/>
                    </svg>
                    <input type="search" id="search-palette-input" placeholder="Поиск тем, сообщений, игроков…" autocomplete="off" enterkeyhint="search">
                    <span class="search-palette__kbd">Esc</span>
                </div>
                <ul class="search-palette__list" id="search-palette-list"></ul>
                <div class="search-palette__foot">
                    <span>↑↓ выбрать · Enter открыть</span>
                    <a href="<?= url('/search') ?>" id="search-palette-all">Расширенный поиск</a>
                </div>
            </div>
        </div>
        <script>
        (function () {
            const backdrop = document.getElementById('search-palette');
            const input = document.getElementById('search-palette-input');
            const list = document.getElementById('search-palette-list');
            const openBtn = document.getElementById('search-open');
            const allLink = document.getElementById('search-palette-all');
            if (!backdrop || !input || !list) return;

            const apiUrl = <?= json_encode(url('/api/search')) ?>;
            const searchPage = <?= json_encode(url('/search')) ?>;
            let timer = null;
            let active = -1;
            let items = [];
            let lastQ = '';

            function open() {
                backdrop.hidden = false;
                backdrop.classList.add('is-open');
                input.value = '';
                list.innerHTML = '<div class="search-palette__hint">Начните вводить запрос…</div>';
                items = [];
                active = -1;
                setTimeout(function () { input.focus(); }, 10);
            }
            function close() {
                backdrop.classList.remove('is-open');
                backdrop.hidden = true;
                input.blur();
            }
            function isOpen() {
                return backdrop.classList.contains('is-open');
            }

            function esc(s) {
                const d = document.createElement('div');
                d.textContent = s == null ? '' : String(s);
                return d.innerHTML;
            }

            function iconSvg(kind) {
                if (kind === 'user') return '<div class="search-palette__icon search-palette__icon--user">👤</div>';
                if (kind === 'post') return '<div class="search-palette__icon search-palette__icon--post">💬</div>';
                return '<div class="search-palette__icon">📄</div>';
            }

            function render() {
                if (!items.length) {
                    list.innerHTML = '<div class="search-palette__empty">Ничего не найдено</div>';
                    return;
                }
                list.innerHTML = items.map(function (it, i) {
                    const av = it.avatar
                        ? '<img src="' + esc(it.avatar) + '" alt="">'
                        : iconSvg(it.icon || it.kind);
                    const href = it.href || it.url || '#';
                    return '<a class="search-palette__item' + (i === active ? ' is-active' : '') + '" href="' + esc(href) + '" data-idx="' + i + '">' +
                        av +
                        '<div class="search-palette__body"><strong>' + (it.title_html || esc(it.title)) + '</strong><span>' + esc(it.meta || '') + '</span></div>' +
                        '</a>';
                }).join('');
            }

            function setActive(i) {
                active = i;
                const nodes = list.querySelectorAll('.search-palette__item');
                nodes.forEach(function (n, idx) {
                    n.classList.toggle('is-active', idx === active);
                });
                if (nodes[active]) nodes[active].scrollIntoView({ block: 'nearest' });
            }

            function fetchSuggest(q) {
                lastQ = q;
                if (allLink) allLink.href = searchPage + (q ? ('?q=' + encodeURIComponent(q)) : '');
                if (q.length < 2) {
                    list.innerHTML = '<div class="search-palette__hint">Минимум 2 символа</div>';
                    items = [];
                    return;
                }
                list.innerHTML = '<div class="search-palette__hint">Ищем…</div>';
                fetch(apiUrl + '?q=' + encodeURIComponent(q) + '&limit=8', {
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin'
                })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        if (input.value.trim() !== q) return;
                        items = (d && d.items) ? d.items : [];
                        active = items.length ? 0 : -1;
                        render();
                    })
                    .catch(function () {
                        list.innerHTML = '<div class="search-palette__empty">Ошибка поиска</div>';
                    });
            }

            if (openBtn) openBtn.addEventListener('click', open);
            backdrop.addEventListener('click', function (e) {
                if (e.target === backdrop) close();
            });

            input.addEventListener('input', function () {
                const q = input.value.trim();
                clearTimeout(timer);
                timer = setTimeout(function () { fetchSuggest(q); }, 180);
            });

            input.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') {
                    e.preventDefault();
                    close();
                    return;
                }
                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    if (!items.length) return;
                    setActive(Math.min(items.length - 1, active + 1));
                    return;
                }
                if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    if (!items.length) return;
                    setActive(Math.max(0, active - 1));
                    return;
                }
                if (e.key === 'Enter') {
                    e.preventDefault();
                    const q = input.value.trim();
                    if (active >= 0 && items[active]) {
                        const href = items[active].href || items[active].url;
                        if (href) { window.location.href = href; return; }
                    }
                    window.location.href = searchPage + (q ? ('?q=' + encodeURIComponent(q)) : '');
                }
            });

            document.addEventListener('keydown', function (e) {
                const isK = e.key === 'k' || e.key === 'K' || e.key === 'л' || e.key === 'Л';
                if ((e.ctrlKey || e.metaKey) && isK) {
                    e.preventDefault();
                    if (isOpen()) close(); else open();
                }
            });
        })();
        </script>

        <script src="<?= asset('scripts/theme.js') ?>"></script>
        <?php
        return ob_get_clean();
    }

    public function __toString(): string
    {
        return $this->render();
    }

    public static function make(...$args): self
    {
        return new self(...$args);
    }
}
