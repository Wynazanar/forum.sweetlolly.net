<?php
namespace App\Controllers;

use Core\Controller;
use App\Services\AuthService;
use App\Services\NotificationService;

class NotificationController extends Controller
{
    private NotificationService $svc;

    public function __construct()
    {
        $this->svc = new NotificationService();
    }

    /**
     * GET /api/notifications
     * ?full=1 — список, иначе только unread count
     */
    public function index(array $params = []): void
    {
        header('Content-Type: application/json; charset=utf-8');

        try {
            if (!AuthService::check()) {
                echo json_encode(['unread' => 0, 'items' => []]);
                exit;
            }

            $user = AuthService::user();
            $userId = (int)$user['id'];
            $full = isset($_GET['full']) && $_GET['full'] !== '0';

            $unread = $this->svc->unreadCount($userId);

            if (!$full) {
                echo json_encode(['unread' => $unread]);
                exit;
            }

            $items = $this->svc->list($userId, 30);
            $out = [];
            foreach ($items as $it) {
                $data = $it['data'] ?? [];

                if (!empty($data['url'])) {
                    $data['url'] = $this->resolveUrl((string)$data['url']);
                }

                $isGroup = !empty($it['target_permission']);
                $canAct = ($it['type'] ?? '') === 'friend_request' && empty($it['is_read']);
                $canClaim = $isGroup && !empty($data['url']);
                $out[] = [
                    'id'         => (int)$it['id'],
                    'event_type' => $it['type'] ?? '',
                    'type'       => $it['type'] ?? '',
                    'payload'    => $data,
                    'data'       => $data,
                    'is_read'    => (int)$it['is_read'],
                    'is_group'   => $isGroup,
                    'can_act'    => $canAct,
                    'can_claim'  => $canClaim,
                    'created_at' => $it['created_at'] ?? null,
                    'url'        => $data['url'] ?? null,
                ];
            }

            echo json_encode(['unread' => $unread, 'items' => $out], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode([
                'unread' => 0,
                'items'  => [],
                'error'  => $e->getMessage(),
            ], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    /**
     * POST /api/notifications/opened
     */
    public function opened(array $params = []): void
    {
        header('Content-Type: application/json; charset=utf-8');

        try {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !AuthService::check()) {
                echo json_encode(['ok' => false, 'unread' => 0]);
                exit;
            }

            $userId = (int)AuthService::user()['id'];
            $this->svc->markAllRead($userId);

            echo json_encode([
                'ok'     => true,
                'unread' => $this->svc->unreadCount($userId),
            ]);
        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'unread' => 0, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * POST /api/notifications/read
     * body: id=123
     */
    public function readOne(array $params = []): void
    {
        header('Content-Type: application/json; charset=utf-8');

        try {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !AuthService::check()) {
                echo json_encode(['ok' => false]);
                exit;
            }

            $id = (int)($_POST['id'] ?? $params['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['ok' => false]);
                exit;
            }

            $userId = (int)AuthService::user()['id'];
            $this->svc->markRead($id, $userId);

            echo json_encode([
                'ok'     => true,
                'unread' => $this->svc->unreadCount($userId),
            ]);
        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * POST /api/notifications/claim
     * body: id=123 — взять group-уведомление в работу (пропадает у всех).
     */
    public function claim(array $params = []): void
    {
        header('Content-Type: application/json; charset=utf-8');

        try {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !AuthService::check()) {
                echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
                exit;
            }

            $id = (int)($_POST['id'] ?? $params['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['ok' => false, 'message' => 'Bad id']);
                exit;
            }

            $result = $this->svc->claim($id);
            $result['unread'] = $this->svc->unreadCount((int)AuthService::user()['id']);
            
            if (!empty($result['url'])) {
                $result['url'] = $this->resolveUrl((string)$result['url']);
            }
            
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    private function resolveUrl(string $path): string
    {
        $path = trim($path);
        if ($path === '') {
            return $path;
        }
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }
        return url($path);
    }
}
