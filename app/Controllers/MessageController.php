<?php
namespace App\Controllers;

use Core\Controller;
use App\Models\User;
use App\Models\PrivateMessage;
use App\Models\Friendship;
use App\Services\AuthService;
use App\Services\NotificationService;

/**
 * Единая страница сообщений: /messages и /messages/:username —
 * один layout (список диалогов + область чата).
 */
class MessageController extends Controller
{
    /** GET /messages — список + пустая область чата */
    public function index(array $params = [])
    {
        return $this->renderChat(null);
    }

    /** GET|POST /messages/:username */
    public function show(array $params = [])
    {
        $username = trim(urldecode($params['username'] ?? ''));
        if ($username === '') {
            header('Location: ' . url('/messages'));
            exit;
        }
        return $this->renderChat($username);
    }

    private function renderChat(?string $username)
    {
        $this->requireAuth();

        $me = AuthService::user();
        $meId = (int)$me['id'];
        $pm = new PrivateMessage();
        $conversations = $pm->listConversations($meId, 40);

        $peer = null;
        $messages = [];
        $error = null;
        $friendStatus = 'none';
        $page = 1;
        $pages = 1;
        $total = 0;

        if ($username !== null && $username !== '') {
            $peer = (new User())->findProfileByUsername($username);
            if (!$peer) {
                $row = (new User())->findByUsername($username);
                if ($row) {
                    $peer = (new User())->findWithRole((int)$row['id']);
                }
            }
            if (!$peer || (int)($peer['is_active'] ?? 1) === 0) {
                return $this->error(404);
            }

            $peerId = (int)$peer['id'];
            if ($peerId === $meId) {
                header('Location: ' . url('/messages'));
                exit;
            }

            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $content = (string)($_POST['content'] ?? '');
                $result = $pm->send($meId, $peerId, $content);
                if (!empty($result['ok'])) {
                    try {
                        (new NotificationService())->privateMessage(
                            $peerId,
                            $meId,
                            (string)$me['username'],
                            $content
                        );
                    } catch (\Throwable $e) {
                    }
                    header('Location: ' . url('/messages/' . rawurlencode($username)));
                    exit;
                }
                $error = $result['error'] ?? 'Не удалось отправить';
            }

            $pm->markReadFrom($meId, $peerId);
            $page = max(1, (int)($_GET['page'] ?? 1));
            $thread = $pm->conversation($meId, $peerId, $page, 50);
            $messages = $thread['items'];
            $pages = $thread['pages'];
            $total = $thread['total'];
            $friendStatus = (new Friendship())->statusBetween($meId, $peerId);

            $conversations = $pm->listConversations($meId, 40);
            $this->title = 'Переписка с ' . $username . ' | SweetLolly';
        } else {
            $this->title = 'Сообщения | SweetLolly';
        }

        return $this->render('messages/show', [
            'peer'          => $peer,
            'messages'      => $messages,
            'page'          => $page,
            'pages'         => $pages,
            'total'         => $total,
            'me'            => $me,
            'error'         => $error,
            'friendStatus'  => $friendStatus,
            'csrf'          => $_SESSION['csrf_token'] ?? '',
            'conversations' => $conversations,
            'unreadTotal'   => $pm->countUnread($meId),
        ]);
    }

    private function requireAuth(): void
    {
        if (!AuthService::check()) {
            header('Location: ' . url('/login') . '?redirect=' . rawurlencode('/messages'));
            exit;
        }
    }
}
