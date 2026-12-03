<?php
namespace App\Controllers;

use Core\Controller;
use App\Models\Thread;
use App\Models\Post;
use App\Models\User;
use App\Models\Role;
use App\Services\AuthService;
use App\Services\ThreadService;
use App\Services\ActivityLogService;

class MyController extends Controller
{
    /** GET /my/threads — мои темы и черновики */
    public function threads(array $params = [])
    {
        $this->requireAuth('/my/threads');

        $me = AuthService::user();
        $meId = (int)$me['id'];
        $status = strtolower(trim((string)($_GET['status'] ?? 'all')));
        if (!in_array($status, ['all', 'published', 'draft', 'pending', 'rejected'], true)) {
            $status = 'all';
        }
        $page = max(1, (int)($_GET['page'] ?? 1));

        $model = new Thread();
        $list = $model->findOwnedByUser($meId, $status, $page, 15);

        $counts = [
            'all'       => $model->countOwnedByUser($meId),
            'published' => $model->countOwnedByUser($meId, 'published'),
            'draft'     => $model->countOwnedByUser($meId, 'draft'),
            'pending'   => $model->countOwnedByUser($meId, 'pending'),
            'rejected'  => $model->countOwnedByUser($meId, 'rejected'),
        ];

        $this->title = 'Мои темы | SweetLolly';
        return $this->render('my/threads', [
            'items'   => $list['items'],
            'page'    => $list['page'],
            'pages'   => $list['pages'],
            'total'   => $list['total'],
            'status'  => $status,
            'counts'  => $counts,
            'csrf'    => $_SESSION['csrf_token'] ?? '',
            'flash'   => $_GET['ok'] ?? $_GET['error'] ?? null,
            'flashOk' => isset($_GET['ok']),
        ]);
    }

    /** POST /my/threads/delete */
    public function deleteThread(array $params = []): void
    {
        $this->requireAuth('/my/threads');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . url('/my/threads'));
            exit;
        }

        $meId = (int)AuthService::user()['id'];
        $id = (int)($_POST['id'] ?? 0);
        $ok = (new Thread())->deleteOwnedDraft($id, $meId);

        if ($ok) {
            try {
                ActivityLogService::log($meId, 'deleted_own_draft', 'success', 'thread', $id, '');
            } catch (\Throwable $e) {
            }
            header('Location: ' . url('/my/threads') . '?status=draft&ok=deleted');
        } else {
            header('Location: ' . url('/my/threads') . '?error=delete');
        }
        exit;
    }

    /** POST /my/threads/publish */
    public function publishThread(array $params = []): void
    {
        $this->requireAuth('/my/threads');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . url('/my/threads'));
            exit;
        }

        $meId = (int)AuthService::user()['id'];
        $id = (int)($_POST['id'] ?? 0);

        $thread = (new Thread())->findById($id);
        if (!$thread || (int)$thread['user_id'] !== $meId) {
            header('Location: ' . url('/my/threads') . '?error=notfound');
            exit;
        }
        if (($thread['status'] ?? '') !== 'draft') {
            header('Location: ' . url('/my/threads') . '?error=notdraft');
            exit;
        }

        $result = (new ThreadService())->setStatus($id, 'published', $meId);
        $slug = (string)($thread['slug'] ?? '');
        if (!empty($result['ok'])) {
            header('Location: ' . url('/forums/' . rawurlencode($slug)));
        } else {
            header('Location: ' . url('/my/threads') . '?error=publish');
        }
        exit;
    }


    /** GET /my/subscriptions */
    public function subscriptions(array $params = [])
    {
        $this->requireAuth('/my/subscriptions');
        $me = AuthService::user();
        $meId = (int)$me['id'];
        $page = max(1, (int)($_GET['page'] ?? 1));
        $list = (new \App\Models\ThreadSubscription())->listForUser($meId, $page, 20);

        $this->title = 'Мои подписки | SweetLolly';
        return $this->render('my/subscriptions', [
            'items' => $list['items'],
            'page'  => $list['page'],
            'pages' => $list['pages'],
            'total' => $list['total'],
            'csrf'  => $_SESSION['csrf_token'] ?? '',
        ]);
    }

    /** GET /my/settings */
    public function settings(array $params = [])
    {
        $this->requireAuth('/my/settings');

        $me = AuthService::user();
        $meId = (int)$me['id'];

        // свежие данные (включая email/bio)
        $userModel = new User();
        $fresh = $userModel->findWithRole($meId) ?? $me;

        // bio отдельно — findWithRole может не тянуть, если SELECT *
        // findWithRole uses u.* so bio is there if column exists
        $roleLabel = (new Role())->label((string)($fresh['role_name'] ?? 'user'));

        $tab = strtolower(trim((string)($_GET['tab'] ?? 'profile')));
        if (!in_array($tab, ['profile', 'security', 'avatar', 'notifications'], true)) {
            $tab = 'profile';
        }

        $this->title = 'Настройки аккаунта | SweetLolly';
        return $this->render('my/settings', [
            'user'        => $fresh,
            'roleLabel'   => $roleLabel,
            'tab'         => $tab,
            'csrf'        => $_SESSION['csrf_token'] ?? '',
            'errors'      => [],
            'success'     => $_GET['ok'] ?? null,
            'old'         => [],
            'notifyPrefs' => $userModel->getNotificationPrefs($meId),
        ]);
    }

    /** POST /my/settings/profile — bio + email */
    public function settingsProfile(array $params = [])
    {
        $this->requireAuth('/my/settings');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . url('/my/settings'));
            exit;
        }

        $me = AuthService::user();
        $meId = (int)$me['id'];
        $userModel = new User();
        $fresh = $userModel->findWithRole($meId) ?? $me;

        $errors = [];
        $bio = trim((string)($_POST['bio'] ?? ''));
        if (mb_strlen($bio) > 500) {
            $errors['bio'] = 'Максимум 500 символов';
            $bio = mb_substr($bio, 0, 500);
        }

        $email = trim((string)($_POST['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Укажите корректный email';
        } elseif (mb_strlen($email) > 255) {
            $errors['email'] = 'Слишком длинный email';
        } elseif ($userModel->emailTaken($email, $meId)) {
            $errors['email'] = 'Этот email уже занят';
        }

        // смена email — подтвердить паролем
        $currentEmail = (string)($fresh['email'] ?? '');
        if ($email !== $currentEmail && empty($errors['email'])) {
            $password = (string)($_POST['current_password'] ?? '');
            $hash = $userModel->getPasswordHash($meId);
            if ($password === '' || !$hash || !password_verify($password, $hash)) {
                $errors['current_password'] = 'Для смены email нужен текущий пароль';
            }
        }

        if ($errors) {
            $this->title = 'Настройки аккаунта | SweetLolly';
            return $this->render('my/settings', [
                'user'        => array_merge($fresh, ['bio' => $bio, 'email' => $email]),
                'roleLabel'   => (new Role())->label((string)($fresh['role_name'] ?? 'user')),
                'tab'         => 'profile',
                'csrf'        => $_SESSION['csrf_token'] ?? '',
                'errors'      => $errors,
                'success'     => null,
                'old'         => $_POST,
                'notifyPrefs' => $userModel->getNotificationPrefs($meId),
            ]);
        }

        $data = [
            'email' => $email,
            'bio'   => $bio === '' ? null : $bio,
        ];
        $userModel->updateSettings($meId, $data);

        // обновить сессию / кэш AuthService
        AuthService::login($meId);

        header('Location: ' . url('/my/settings') . '?tab=profile&ok=profile');
        exit;
    }

    /** POST /my/settings/password */
    public function settingsPassword(array $params = [])
    {
        $this->requireAuth('/my/settings');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . url('/my/settings?tab=security'));
            exit;
        }

        $me = AuthService::user();
        $meId = (int)$me['id'];
        $userModel = new User();
        $fresh = $userModel->findWithRole($meId) ?? $me;

        $current = (string)($_POST['current_password'] ?? '');
        $new     = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['new_password_confirm'] ?? '');

        $errors = [];
        $hash = $userModel->getPasswordHash($meId);
        if ($current === '' || !$hash || !password_verify($current, $hash)) {
            $errors['current_password'] = 'Неверный текущий пароль';
        }
        if (mb_strlen($new) < 8) {
            $errors['new_password'] = 'Новый пароль — минимум 8 символов';
        } elseif (mb_strlen($new) > 128) {
            $errors['new_password'] = 'Слишком длинный пароль';
        }
        if ($new !== $confirm) {
            $errors['new_password_confirm'] = 'Пароли не совпадают';
        }
        if ($new !== '' && $hash && password_verify($new, $hash)) {
            $errors['new_password'] = 'Новый пароль совпадает со старым';
        }

        if ($errors) {
            $this->title = 'Настройки аккаунта | SweetLolly';
            return $this->render('my/settings', [
                'user'        => $fresh,
                'roleLabel'   => (new Role())->label((string)($fresh['role_name'] ?? 'user')),
                'tab'         => 'security',
                'csrf'        => $_SESSION['csrf_token'] ?? '',
                'errors'      => $errors,
                'success'     => null,
                'old'         => [],
                'notifyPrefs' => $userModel->getNotificationPrefs($meId),
            ]);
        }

        $userModel->changePassword($meId, $new);

        try {
            ActivityLogService::log($meId, 'changed_password', 'success', 'user', $meId, '');
        } catch (\Throwable $e) {
        }

        header('Location: ' . url('/my/settings') . '?tab=security&ok=password');
        exit;
    }

    /** POST /my/settings/avatar — URL или загрузка файла */
    public function settingsAvatar(array $params = [])
    {
        $this->requireAuth('/my/settings');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . url('/my/settings?tab=avatar'));
            exit;
        }

        $me = AuthService::user();
        $meId = (int)$me['id'];
        $username = (string)($me['username'] ?? '');
        $userModel = new User();
        $fresh = $userModel->findWithRole($meId) ?? $me;
        $errors = [];
        $avatarValue = null;
        $avatarSvc = new \App\Services\AvatarService();

        $action = (string)($_POST['avatar_action'] ?? 'url');

        // post_max_size: PHP очищает $_POST/$_FILES
        if (empty($_POST) && empty($_FILES) && ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            $errors['avatar'] = 'Запрос слишком большой и был отклонён сервером (post_max_size='
                . (ini_get('post_max_size') ?: '?') . '). Уменьшите файл (макс. 2 МБ).';
            $this->title = 'Настройки аккаунта | SweetLolly';
            return $this->render('my/settings', [
                'user'      => $fresh,
                'roleLabel' => (new Role())->label((string)($fresh['role_name'] ?? 'user')),
                'tab'       => 'avatar',
                'csrf'      => $_SESSION['csrf_token'] ?? '',
                'errors'    => $errors,
                'success'   => null,
                'old'       => [],
                'notifyPrefs' => $userModel->getNotificationPrefs($meId),
            ]);
        }

        if ($action === 'remove') {
            $avatarSvc->deleteLocal($username);
            $avatarValue = null;
        } elseif ($action === 'upload') {
            $file = $_FILES['avatar_file'] ?? [];
            $result = $avatarSvc->storeUpload(is_array($file) ? $file : [], $username);
            if (empty($result['ok'])) {
                $errors['avatar'] = $result['error'] ?? 'Не удалось загрузить';
            } else {
                $avatarValue = $result['path'];
            }
        } else {
            $url = trim((string)($_POST['avatar_url'] ?? ''));
            if ($url === '') {
                $avatarSvc->deleteLocal($username);
                $avatarValue = null;
            } elseif (!preg_match('#^https?://#i', $url)) {
                $errors['avatar'] = 'Укажите ссылку, начинающуюся с http:// или https://';
            } elseif (mb_strlen($url) > 255) {
                $errors['avatar'] = 'Слишком длинная ссылка (макс. 255 символов)';
            } else {
                // внешний URL — локальный файл больше не нужен
                $avatarSvc->deleteLocal($username);
                $avatarValue = $url;
            }
        }

        if ($errors) {
            $this->title = 'Настройки аккаунта | SweetLolly';
            return $this->render('my/settings', [
                'user'      => $fresh,
                'roleLabel' => (new Role())->label((string)($fresh['role_name'] ?? 'user')),
                'tab'       => 'avatar',
                'csrf'      => $_SESSION['csrf_token'] ?? '',
                'errors'    => $errors,
                'success'   => null,
                'old'       => $_POST,
                'notifyPrefs' => $userModel->getNotificationPrefs($meId),
            ]);
        }

        $userModel->updateSettings($meId, ['avatar' => $avatarValue]);
        AuthService::login($meId);

        header('Location: ' . url('/my/settings') . '?tab=avatar&ok=avatar');
        exit;
    }

    /** POST /my/settings/notifications */
    public function settingsNotifications(array $params = [])
    {
        $this->requireAuth('/my/settings');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . url('/my/settings?tab=notifications'));
            exit;
        }

        $meId = (int)AuthService::user()['id'];
        $userModel = new User();
        $defaults = User::defaultNotificationPrefs();
        $prefs = [];
        foreach ($defaults as $key => $_) {
            $prefs[$key] = !empty($_POST['pref'][$key]);
        }
        $userModel->setNotificationPrefs($meId, $prefs);

        header('Location: ' . url('/my/settings') . '?tab=notifications&ok=notifications');
        exit;
    }

    private function requireAuth(string $redirect = '/'): void
    {
        if (!AuthService::check()) {
            header('Location: ' . url('/login') . '?redirect=' . rawurlencode($redirect));
            exit;
        }
    }
}
