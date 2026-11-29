<?php
namespace App\Components;

use App\Services\AuthService;
use App\Services\NotificationService;

class Notify
{
    public function render(): string
    {
        if (!AuthService::check()) {
            return '';
        }

        $csrf = htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8');
        $unread = 0;
        try {
            $unread = (new NotificationService())->unreadCount();
        } catch (\Throwable $e) {
            $unread = 0;
        }

        ob_start();
        ?>
        <div class="notify" id="notify-root" data-csrf="<?= $csrf ?>">
            <button type="button" class="theme-toggle notify-bell" id="notify-bell" aria-label="Уведомления">
                <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="currentColor" viewBox="0 0 24 24">
                    <path d="M19 12.59V10c0-3.22-2.18-5.93-5.14-6.74C13.57 2.52 12.85 2 12 2s-1.56.52-1.86 1.26C7.18 4.08 5 6.79 5 10v2.59L3.29 14.3a1 1 0 0 0-.29.71v2c0 .55.45 1 1 1h16c.55 0 1-.45 1-1v-2c0-.27-.11-.52-.29-.71zM14.82 20H9.18c.41 1.17 1.51 2 2.82 2s2.41-.83 2.82-2"></path>
                </svg>
                <span class="notify-badge" id="notify-badge" <?= $unread ? '' : 'hidden' ?>>
                    <?= $unread > 99 ? '99+' : (int)$unread ?>
                </span>
            </button>

            <div class="notify-dropdown" id="notify-dropdown" hidden>
                <div class="notify-dropdown-head">
                    <div class="notify-dropdown-title">Уведомления</div>
                    <button type="button" class="notify-mark-all" id="notify-mark-all" title="Прочитать все">Прочитать все</button>
                </div>
                <div class="notify-list" id="notify-list">
                    <div class="notify-empty">Загрузка…</div>
                </div>
            </div>
        </div>
        <script defer>
        (function () {
            const root = document.getElementById('notify-root');
            if (!root) return;

            const bell = document.getElementById('notify-bell');
            const dropdown = document.getElementById('notify-dropdown');
            const badge = document.getElementById('notify-badge');
            const list = document.getElementById('notify-list');
            const markAllBtn = document.getElementById('notify-mark-all');
            const csrf = root.dataset.csrf || '';
            let loaded = false;

            function setBadge(n) {
                n = n || 0;
                if (n > 0) {
                    badge.hidden = false;
                    badge.textContent = n > 99 ? '99+' : String(n);
                } else {
                    badge.hidden = true;
                }
            }

            function esc(s) {
                const d = document.createElement('div');
                d.textContent = s == null ? '' : String(s);
                return d.innerHTML;
            }

            function timeAgo(iso) {
                if (!iso) return '';
                const t = new Date(iso.replace(' ', 'T') + 'Z');
                if (isNaN(t.getTime())) return '';
                const sec = Math.floor((Date.now() - t.getTime()) / 1000);
                if (sec < 60) return 'только что';
                if (sec < 3600) return Math.floor(sec / 60) + ' мин';
                if (sec < 86400) return Math.floor(sec / 3600) + ' ч';
                return Math.floor(sec / 86400) + ' д';
            }

            function renderItems(items) {
                if (!items || !items.length) {
                    list.innerHTML = '<div class="notify-empty">Нет уведомлений</div>';
                    return;
                }
                list.innerHTML = items.map(function (it) {
                    const data = it.payload || it.data || {};
                    const msg = data.message || it.event_type || it.type || '';
                    const from = data.from || '';
                    const url = data.url || '';
                    const unreadCls = it.is_read ? '' : ' unread';
                    const fromUserId = data.from_user_id || '';

                    let actions = '';
                    if (it.can_act && (from || fromUserId)) {
                        actions =
                            '<div class="notify-item-actions">' +
                                '<form method="post" action="<?= url('/friends/accept') ?>" class="notify-friend-form" style="display:inline">' +
                                    '<input type="hidden" name="csrf_token" value="' + esc(csrf) + '">' +
                                    (fromUserId ? '<input type="hidden" name="from_user_id" value="' + esc(fromUserId) + '">' : '') +
                                    (from ? '<input type="hidden" name="from" value="' + esc(from) + '">' : '') +
                                    '<button type="submit" class="notify-accept">Принять</button></form>' +
                                '<form method="post" action="<?= url('/friends/reject') ?>" class="notify-friend-form" style="display:inline">' +
                                    '<input type="hidden" name="csrf_token" value="' + esc(csrf) + '">' +
                                    (fromUserId ? '<input type="hidden" name="from_user_id" value="' + esc(fromUserId) + '">' : '') +
                                    (from ? '<input type="hidden" name="from" value="' + esc(from) + '">' : '') +
                                    '<button type="submit" class="notify-reject">Отклонить</button></form>' +
                            '</div>';
                    } else if (it.can_claim && url) {
                        actions =
                            '<div class="notify-item-actions">' +
                                '<button type="button" class="notify-claim" data-id="' + it.id + '" data-url="' + esc(url) + '">Работать</button>' +
                            '</div>';
                    }

                    const body = url && !it.can_claim
                        ? '<a class="notify-item-link" href="' + esc(url) + '" data-id="' + it.id + '">' + esc(msg) + '</a>'
                        : '<div class="notify-item-msg">' + esc(msg) + '</div>';

                    return '<div class="notify-item' + unreadCls + '" data-id="' + it.id + '">' +
                        body +
                        '<div class="notify-item-meta">' + esc(timeAgo(it.created_at)) + '</div>' +
                        actions +
                        '</div>';
                }).join('');

                // Personal: клик по ссылке — пометить прочитанным
                list.querySelectorAll('.notify-item-link').forEach(function (a) {
                    a.addEventListener('click', function () {
                        const id = a.getAttribute('data-id');
                        if (!id) return;
                        const fd = new FormData();
                        fd.append('id', id);
                        fd.append('csrf_token', csrf);
                        fetch('<?= url('/api/notifications/read') ?>', {
                            method: 'POST',
                            body: fd,
                            credentials: 'same-origin'
                        }).catch(function () {});
                    });
                });

                // Group: «Работать» — claim + переход
                list.querySelectorAll('.notify-claim').forEach(function (btn) {
                    btn.addEventListener('click', function (e) {
                        e.preventDefault();
                        e.stopPropagation();
                        const id = btn.getAttribute('data-id');
                        const go = btn.getAttribute('data-url') || '';
                        btn.disabled = true;
                        btn.textContent = '…';
                        const fd = new FormData();
                        fd.append('id', id);
                        fd.append('csrf_token', csrf);
                        fetch('<?= url('/api/notifications/claim') ?>', {
                            method: 'POST',
                            body: fd,
                            credentials: 'same-origin',
                            headers: { 'Accept': 'application/json' }
                        })
                            .then(function (r) {
                                return r.text().then(function (text) {
                                    try { return JSON.parse(text); }
                                    catch (err) { console.error('claim non-JSON', text.slice(0, 200)); throw err; }
                                });
                            })
                            .then(function (d) {
                                if (!d || !d.ok) {
                                    console.error('claim failed', d);
                                    btn.disabled = false;
                                    btn.textContent = 'Работать';
                                    alert((d && d.message) ? d.message : 'Не удалось взять в работу');
                                    return;
                                }
                                const target = d.url || go;
                                if (target) {
                                    window.location.href = target;
                                } else {
                                    loadList();
                                    pollBadge();
                                }
                            })
                            .catch(function (err) {
                                console.error(err);
                                btn.disabled = false;
                                btn.textContent = 'Работать';
                            });
                    });
                });

                // Accept/Reject через fetch
                list.querySelectorAll('.notify-friend-form').forEach(function (form) {
                    form.addEventListener('submit', function (e) {
                        e.preventDefault();
                        const fd = new FormData(form);
                        fetch(form.action + '?ajax=1', {
                            method: 'POST',
                            body: fd,
                            credentials: 'same-origin',
                            headers: { 'Accept': 'application/json' }
                        })
                            .then(function (r) { return r.json(); })
                            .then(function () { loadList(); pollBadge(); })
                            .catch(function () { form.submit(); });
                    });
                });
            }

            function loadList() {
                list.innerHTML = '<div class="notify-empty">Загрузка…</div>';
                fetch('<?= url('/api/notifications') ?>?full=1', { credentials: 'same-origin' })
                    .then(function (r) {
                        return r.text().then(function (text) {
                            try {
                                return JSON.parse(text);
                            } catch (e) {
                                console.error('notifications API non-JSON', r.status, text.slice(0, 300));
                                throw e;
                            }
                        });
                    })
                    .then(function (d) {
                        if (d && d.error) {
                            console.error('notifications API error', d.error);
                        }
                        setBadge(d.unread || 0);
                        renderItems(d.items || []);
                        loaded = true;
                    })
                    .catch(function () {
                        list.innerHTML = '<div class="notify-empty">Не удалось загрузить</div>';
                    });
            }

            function pollBadge() {
                if (document.visibilityState !== 'visible') return;
                fetch('<?= url('/api/notifications') ?>', { credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (d) { setBadge(d.unread || 0); })
                    .catch(function () {});
            }

            bell.addEventListener('click', function (e) {
                e.stopPropagation();
                const open = dropdown.hidden;
                dropdown.hidden = !open;
                if (open) {
                    loadList();
                }
            });

            if (markAllBtn) {
                markAllBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    fetch('<?= url('/api/notifications/opened') ?>', {
                        method: 'POST',
                        credentials: 'same-origin'
                    })
                        .then(function (r) { return r.json(); })
                        .then(function (d) {
                            setBadge(d.unread || 0);
                            loadList();
                        })
                        .catch(function () {});
                });
            }

            document.addEventListener('click', function (e) {
                if (!root.contains(e.target)) dropdown.hidden = true;
            });

            setInterval(pollBadge, 30000);
            document.addEventListener('visibilitychange', function () {
                if (document.visibilityState === 'visible') pollBadge();
            });
        })();
        </script>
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
