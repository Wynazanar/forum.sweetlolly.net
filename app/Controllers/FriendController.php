<?php
namespace App\Controllers;

use Core\Controller;
use App\Services\AuthService;
use App\Services\NotificationService;
use App\Models\User;
use App\Models\Friendship;

/**
 * Друзья: страница, заявки, accept/reject из UI и уведомлений.
 * В БД одна запись на пару (без зеркал).
 */
class FriendController extends Controller
{
    public function accept(array $params = []): void
    {
        $this->handleIncoming('accepted');
    }

    public function reject(array $params = []): void
    {
        $this->handleIncoming('rejected');
    }

    public function add(array $params = []): void
    {
        $isAjax = $this->isAjax();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !AuthService::check()) {
            $this->respond($isAjax, false, 'Unauthorized');
            return;
        }

        $me = AuthService::user();
        $meId = (int)$me['id'];

        $toUserId = (int)($_POST['to_user_id'] ?? 0);
        $toNick = trim((string)($_POST['to'] ?? $_POST['username'] ?? ''));

        if ($toUserId <= 0 && $toNick !== '') {
            $u = (new User())->findByUsername($toNick);
            $toUserId = $u ? (int)$u['id'] : 0;
        }

        if ($toUserId <= 0) {
            $this->respond($isAjax, false, 'Пользователь не найден');
            return;
        }

        $result = (new Friendship())->sendRequest($meId, $toUserId);
        if (empty($result['ok'])) {
            $this->respond($isAjax, false, $result['error'] ?? 'Ошибка');
            return;
        }

        try {
            if (($result['status'] ?? '') === 'pending_out') {
                (new NotificationService())->friendRequest(
                    $meId,
                    $toUserId,
                    (string)($me['username'] ?? '')
                );
            }
            if (($result['status'] ?? '') === 'accepted') {
                // встречная заявка принята — погасить уведомления с обеих сторон
                (new NotificationService())->markFriendRequestHandled($meId, $toUserId);
                (new NotificationService())->markFriendRequestHandled($toUserId, $meId);
            }
        } catch (\Throwable $e) {
        }

        $msg = ($result['status'] ?? '') === 'accepted' ? 'Теперь вы друзья' : 'Заявка отправлена';
        $this->respond($isAjax, true, $msg);
    }

    public function index(array $params = [])
    {
        if (!AuthService::check()) {
            header('Location: ' . url('/login') . '?redirect=' . rawurlencode('/friends'));
            exit;
        }

        $me = AuthService::user();
        $meId = (int)$me['id'];
        $fm = new Friendship();

        $this->title = 'Друзья | SweetLolly';
        return $this->render('friends/index', [
            'friends'  => $fm->listAccepted($meId, 200),
            'incoming' => $fm->listIncoming($meId),
            'outgoing' => $fm->listOutgoing($meId),
            'csrf'     => $_SESSION['csrf_token'] ?? '',
            'me'       => $me,
        ]);
    }

    public function remove(array $params = []): void
    {
        $isAjax = $this->isAjax();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !AuthService::check()) {
            $this->respond($isAjax, false, 'Unauthorized');
            return;
        }

        $meId = (int)AuthService::user()['id'];
        $otherId = (int)($_POST['user_id'] ?? $_POST['to_user_id'] ?? 0);
        if ($otherId <= 0) {
            $nick = trim((string)($_POST['username'] ?? ''));
            if ($nick !== '') {
                $u = (new User())->findByUsername($nick);
                $otherId = $u ? (int)$u['id'] : 0;
            }
        }

        $result = (new Friendship())->remove($meId, $otherId);
        $this->respond($isAjax, !empty($result['ok']), $result['error'] ?? 'Готово');
    }

    /**
     * Accept / reject входящей заявки (from = отправитель, me = получатель).
     */
    private function handleIncoming(string $status): void
    {
        $isAjax = $this->isAjax();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !AuthService::check()) {
            $this->respond($isAjax, false, 'Unauthorized');
            return;
        }

        $me = AuthService::user();
        $meId = (int)$me['id'];

        $fromUserId = (int)($_POST['from_user_id'] ?? 0);
        $fromNick = trim((string)($_POST['from'] ?? ''));

        if ($fromUserId <= 0 && $fromNick !== '') {
            $u = (new User())->findByUsername($fromNick);
            if (!$u) {
                $u = $this->findUserByName($fromNick);
            }
            $fromUserId = (int)($u['id'] ?? 0);
        }

        if ($fromUserId <= 0 || $fromUserId === $meId) {
            $this->respond($isAjax, false, 'Некорректный отправитель');
            return;
        }

        $fm = new Friendship();
        if ($status === 'accepted') {
            $result = $fm->accept($fromUserId, $meId);
        } else {
            $result = $fm->reject($fromUserId, $meId);
        }

        if (empty($result['ok'])) {
            $this->respond($isAjax, false, $result['error'] ?? 'Заявка не найдена');
            return;
        }

        try {
            (new NotificationService())->markFriendRequestHandled($meId, $fromUserId);
        } catch (\Throwable $e) {
        }

        $this->respond(
            $isAjax,
            true,
            $status === 'accepted' ? 'Заявка принята' : 'Заявка отклонена'
        );
    }

    private function findUserByName(string $name): ?array
    {
        return (new User())->findByUsername($name);
    }

    private function isAjax(): bool
    {
        return !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
            || (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'))
            || isset($_GET['ajax']);
    }

    private function respond(bool $ajax, bool $ok, string $message): void
    {
        if ($ajax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => $ok, 'message' => $message], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $ref = $_SERVER['HTTP_REFERER'] ?? url('/friends');
        header('Location: ' . $ref);
        exit;
    }
}
