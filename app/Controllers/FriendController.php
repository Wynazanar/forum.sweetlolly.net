<?php
namespace App\Controllers;

use Core\Controller;
use Core\Model;
use App\Services\AuthService;
use App\Services\NotificationService;
use App\Models\User;

/**
 * Друзья: accept / reject заявки.
 * Таблица friendships уже есть в migration.
 */
class FriendController extends Controller
{
    /** POST /friends/accept  body: from (username) или from_user_id */
    public function accept(array $params = []): void
    {
        $this->handle('accepted');
    }

    /** POST /friends/reject */
    public function reject(array $params = []): void
    {
        $this->handle('rejected');
    }

    private function handle(string $status): void
    {
        $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
            || (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'))
            || isset($_GET['ajax']);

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
                // fallback: findWithRole / raw
                $u = $this->findUserByName($fromNick);
            }
            $fromUserId = (int)($u['id'] ?? 0);
        }

        if ($fromUserId <= 0 || $fromUserId === $meId) {
            $this->respond($isAjax, false, 'Некорректный отправитель');
            return;
        }

        $ok = $this->updateFriendship($fromUserId, $meId, $status);
        if (!$ok) {
            $this->respond($isAjax, false, 'Заявка не найдена');
            return;
        }

        // Гасим уведомление
        (new NotificationService())->markFriendRequestHandled($meId, $fromUserId);

        $this->respond($isAjax, true, $status === 'accepted' ? 'Заявка принята' : 'Заявка отклонена');
    }

    private function updateFriendship(int $fromId, int $toId, string $status): bool
    {
        // Ищем pending в обе стороны (кто кому отправил)
        $model = new class extends Model {
            public function run(string $sql, array $p = []): bool
            {
                return $this->execute($sql, $p);
            }
            public function one(string $sql, array $p = []): ?array
            {
                return $this->findOne($sql, $p);
            }
        };

        $row = $model->one(
            "SELECT id FROM friendships
             WHERE status = 'pending'
               AND (
                    (user_id = ? AND friend_id = ?)
                 OR (user_id = ? AND friend_id = ?)
               )
             LIMIT 1",
            [$fromId, $toId, $toId, $fromId]
        );

        if (!$row) {
            // Создадим accepted, если accept и записи не было (edge)
            if ($status === 'accepted') {
                $model->run(
                    "INSERT INTO friendships (user_id, friend_id, status, updated_at)
                     VALUES (?, ?, 'accepted', NOW())
                     ON DUPLICATE KEY UPDATE status = 'accepted', updated_at = NOW()",
                    [$fromId, $toId]
                );
                // зеркало
                $model->run(
                    "INSERT INTO friendships (user_id, friend_id, status, updated_at)
                     VALUES (?, ?, 'accepted', NOW())
                     ON DUPLICATE KEY UPDATE status = 'accepted', updated_at = NOW()",
                    [$toId, $fromId]
                );
                return true;
            }
            return false;
        }

        $model->run(
            "UPDATE friendships SET status = ?, updated_at = NOW() WHERE id = ?",
            [$status, (int)$row['id']]
        );

        if ($status === 'accepted') {
            // Симметричная запись
            $model->run(
                "INSERT INTO friendships (user_id, friend_id, status, updated_at)
                 VALUES (?, ?, 'accepted', NOW())
                 ON DUPLICATE KEY UPDATE status = 'accepted', updated_at = NOW()",
                [$toId, $fromId]
            );
        }

        return true;
    }

    private function findUserByName(string $name): ?array
    {
        $model = new class extends Model {
            public function one(string $sql, array $p = []): ?array
            {
                return $this->findOne($sql, $p);
            }
        };
        return $model->one(
            'SELECT id, username FROM users WHERE username = ? LIMIT 1',
            [$name]
        );
    }

    private function respond(bool $ajax, bool $ok, string $message): void
    {
        if ($ajax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => $ok, 'message' => $message], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $ref = $_SERVER['HTTP_REFERER'] ?? url('/');
        header('Location: ' . $ref);
        exit;
    }
}
