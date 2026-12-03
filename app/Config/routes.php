<?php
use Core\Route;

return [
    new Route('/', 'main', 'index'),
    new Route('/search', 'search', 'index'),
    new Route('/api/search', 'search', 'api'),
    new Route('/section/:slug', 'section', 'show'),

    new Route('/login',        'auth', 'loginForm'),
    new Route('/login/submit', 'auth', 'login'),
    new Route('/logout',       'auth', 'logout'),

    // Уведомления API
    new Route('/api/notifications',          'notification', 'index'),
    new Route('/api/notifications/opened',   'notification', 'opened'),
    new Route('/api/notifications/read',     'notification', 'readOne'),
    new Route('/api/notifications/claim',    'notification', 'claim'),

    // Друзья
    new Route('/friends',        'friend', 'index'),
    new Route('/friends/accept', 'friend', 'accept'),
    new Route('/friends/reject', 'friend', 'reject'),
    new Route('/friends/add',    'friend', 'add'),
    new Route('/friends/remove', 'friend', 'remove'),

    // Личные сообщения (без E2E-шифрования; доступ только у участников)
    new Route('/messages',           'message', 'index'),
    new Route('/messages/:username', 'message', 'show'),

    // Публичный профиль игрока
    new Route('/profile/:username', 'profile', 'show'),

    new Route('/attachments/upload', 'attachment', 'upload'),
    new Route('/attachments/:id/download', 'attachment', 'download'),

    new Route('/forums/new', 'thread', 'createForm'),
    new Route('/forums/create', 'thread', 'store'),
    new Route('/forums/:thread', 'thread', 'show'),
    new Route('/forums/:thread/reply', 'thread', 'reply'),
    new Route('/forums/:thread/react', 'thread', 'react'),
    new Route('/forums/:thread/report', 'thread', 'report'),
    new Route('/forums/:thread/edit', 'thread', 'edit'),
    new Route('/forums/:thread/subscribe', 'thread', 'subscribe'),
    new Route('/forums/:thread/edit-thread', 'thread', 'editForm'),
    new Route('/forums/:thread/update-thread', 'thread', 'updateThread'),

    // ===== Публичные заявки (для игроков) =====
    new Route('/applications',              'application', 'publicList'),
    new Route('/application/:id',           'application', 'publicShow'),
    new Route('/application/:id/submit',    'application', 'publicSubmit'),

    // Кабинет игрока — заявки
    new Route('/my/applications',                    'application', 'myList'),
    new Route('/my/applications/:id',                'application', 'myShow'),
    new Route('/my/applications/:id/reply',          'application', 'myReply'),
    new Route('/my/applications/:id/withdraw',       'application', 'myWithdraw'),

    // Мои темы / черновики
    new Route('/my/settings',          'my', 'settings'),
    new Route('/my/settings/profile',  'my', 'settingsProfile'),
    new Route('/my/settings/password', 'my', 'settingsPassword'),
    new Route('/my/settings/avatar',   'my', 'settingsAvatar'),
    new Route('/my/settings/notifications', 'my', 'settingsNotifications'),
    new Route('/my/subscriptions',   'my', 'subscriptions'),
    new Route('/my/threads',         'my', 'threads'),
    new Route('/my/threads/delete',  'my', 'deleteThread'),
    new Route('/my/threads/publish', 'my', 'publishThread'),

    // Мои репорты (личный кабинет)
    new Route('/my/reports',              'report', 'myList'),
    new Route('/my/reports/:id',          'report', 'myShow'),
    new Route('/my/reports/:id/reply',    'report', 'myReply'),






    // ===== Applications (конкретные роуты ДО общего /moderation/:tab) =====
    // список заявок → /moderation/:tab (ModerationController), чтобы была навигация
    new Route('/moderation/applications/create',             'application', 'create'),
    new Route('/moderation/applications/store',              'application', 'store'),
    new Route('/moderation/applications/edit/:id',           'application', 'edit'),
    new Route('/moderation/applications/update/:id',         'application', 'update'),
    new Route('/moderation/applications/delete/:id',         'application', 'delete'),
    new Route('/moderation/applications/show/:id',           'application', 'show'),
    new Route('/moderation/applications/review/:id',         'application', 'review'),
    new Route('/moderation/applications/layouts',            'application', 'layouts'),
    new Route('/moderation/applications/layouts/create',     'application', 'layoutCreate'),
    new Route('/moderation/applications/layouts/store',      'application', 'layoutStore'),
    new Route('/moderation/applications/layouts/edit/:id',   'application', 'layoutEdit'),
    new Route('/moderation/applications/layouts/update/:id', 'application', 'layoutUpdate'),
    new Route('/moderation/applications/layouts/delete/:id', 'application', 'layoutDelete'),

    // Players
    new Route('/moderation/players/create',          'player', 'create'),
    new Route('/moderation/players/store',           'player', 'store'),
    new Route('/moderation/players/edit/:id',        'player', 'edit'),
    new Route('/moderation/players/update/:id',      'player', 'update'),
    new Route('/moderation/players/punish/:id',      'player', 'punish'),
    new Route('/moderation/players/revoke/:id',      'player', 'revoke'),
    new Route('/moderation/players/deactivate/:id',  'player', 'deactivate'),


    // Roles
    new Route('/moderation/roles/create',     'role', 'create'),
    new Route('/moderation/roles/store',      'role', 'store'),
    new Route('/moderation/roles/edit/:id',   'role', 'edit'),
    new Route('/moderation/roles/update/:id', 'role', 'update'),
    new Route('/moderation/roles/delete/:id', 'role', 'delete'),

    // Topics
    new Route('/moderation/topics/create',       'topic', 'create'),
    new Route('/moderation/topics/store',        'topic', 'store'),
    new Route('/moderation/topics/edit/:id',     'topic', 'edit'),
    new Route('/moderation/topics/update/:id',   'topic', 'update'),
    new Route('/moderation/topics/lock/:id',     'topic', 'lock'),
    new Route('/moderation/topics/sticky/:id',   'topic', 'sticky'),
    new Route('/moderation/topics/move/:id',     'topic', 'move'),
    new Route('/moderation/topics/hide/:id',     'topic', 'hide'),
    new Route('/moderation/topics/moderate/:id', 'topic', 'moderate'),

    // Discussions — POST-действия. GET-страница использует общий ModerationController
    new Route('/moderation/discussions/reply', 'discussion', 'reply'),
    new Route('/moderation/discussions/post-status/:id', 'discussion', 'postStatus'),
    new Route('/moderation/discussions/post-edit/:id', 'discussion', 'editPost'),
    new Route('/moderation/discussions/post-delete/:id', 'discussion', 'deletePost'),
    new Route('/moderation/discussions/punish-post/:id', 'discussion', 'punishPostAuthor'),
    new Route('/moderation/discussions/thread/:action/:id', 'discussion', 'threadAction'),
    new Route('/moderation/discussions/report/:id', 'discussion', 'resolveReport'),

    // Репорты — действия из панели модерации
    new Route('/moderation/reports/resolve/:id',      'report', 'resolve'),
    new Route('/moderation/reports/reject/:id',       'report', 'reject'),
    new Route('/moderation/reports/request-info/:id', 'report', 'requestInfo'),
    new Route('/moderation/reports/reply/:id',        'report', 'reply'),
    new Route('/moderation/reports/reopen/:id',       'report', 'reopen'),


    // Sections
    new Route('/moderation/sections/create',     'section', 'create'),
    new Route('/moderation/sections/store',      'section', 'store'),
    new Route('/moderation/sections/edit/:id',   'section', 'edit'),
    new Route('/moderation/sections/update/:id', 'section', 'update'),
    new Route('/moderation/sections/delete/:id', 'section', 'delete'),

    // GET /moderation/discussions намеренно обрабатывается общим
    // ModerationController::index(), который выводит Tabs::make() и подключает discussions.php.

    // Общий moderation (должен быть после конкретных)
    new Route('/moderation', 'moderation', 'index'),
    new Route('/moderation/:tab', 'moderation', 'index'),
];
