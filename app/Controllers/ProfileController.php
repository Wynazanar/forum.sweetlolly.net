<?php
namespace App\Controllers;

use Core\Controller;
use App\Models\User;
use App\Models\Thread;
use App\Models\Post;
use App\Models\Reaction;
use App\Models\Friendship;
use App\Models\Role;
use App\Services\AuthService;

class ProfileController extends Controller
{
    public function show(array $params = [])
    {
        $username = trim(urldecode($params['username'] ?? ''));
        if ($username === '') {
            return $this->error(404);
        }

        $userModel = new User();
        $profile = $userModel->findProfileByUsername($username);

        if (!$profile) {
            return $this->error(404);
        }

        $viewer = AuthService::user();
        $viewerId = $viewer ? (int)$viewer['id'] : 0;
        $isOwn = $viewerId > 0 && $viewerId === (int)$profile['id'];
        $isAdmin = AuthService::isAdmin();

        // Скрываем деактивированные аккаунты (кроме владельца и админов)
        if ((int)($profile['is_active'] ?? 1) === 0 && !$isOwn && !$isAdmin) {
            return $this->error(404);
        }

        $uid = (int)$profile['id'];
        $tab = strtolower(trim((string)($_GET['tab'] ?? 'activity')));
        if (!in_array($tab, ['activity', 'topics', 'posts', 'about'], true)) {
            $tab = 'activity';
        }

        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 12;

        $threadModel = new Thread();
        $postModel = new Post();
        $reactionModel = new Reaction();
        $friendModel = new Friendship();

        // Счётчики
        $topicsCount = $threadModel->countByUser($uid);
        $postsCount  = (int)($profile['posts_count'] ?? 0);
        // Если счётчик в users устарел — подстрахуемся
        if ($postsCount <= 0) {
            $postsCount = $postModel->countByUser($uid);
        }
        $reactionsReceived = $reactionModel->countReceivedByUser($uid);
        $reactionsGiven    = $reactionModel->countGivenByUser($uid);

        $stats = [
            'topics'             => $topicsCount,
            'posts'              => $postsCount,
            'reactions_received' => $reactionsReceived,
            'reactions_given'    => $reactionsGiven,
        ];

        // Друзья
        $friends = $friendModel->listAccepted($uid, 24);
        $friendsCount = $friendModel->countAccepted($uid);

        // Friendship status with viewer
        $friendshipStatus = null; // none | pending_out | pending_in | accepted | blocked
        if ($viewerId > 0 && !$isOwn) {
            $friendshipStatus = $friendModel->statusBetween($viewerId, $uid);
        }

        $activity = [];
        $topics = [];
        $posts = [];
        $totalPages = 1;
        $totalItems = 0;

        if ($tab === 'activity') {
            $activity = $this->buildActivity($uid, $page, $perPage);
            $totalItems = $activity['total'];
            $totalPages = $activity['pages'];
            $activity = $activity['items'];
        } elseif ($tab === 'topics') {
            $res = $threadModel->findByUser($uid, $page, $perPage);
            $topics = $res['items'];
            $totalItems = $res['total'];
            $totalPages = $res['pages'];
        } elseif ($tab === 'posts') {
            $res = $postModel->findByUser($uid, $page, $perPage);
            $posts = $res['items'];
            $totalItems = $res['total'];
            $totalPages = $res['pages'];
        }

        $roleLabel = (new Role())->label((string)($profile['role_name'] ?? 'user'));

        $this->title = $profile['username'] . ' | Профиль | SweetLolly';

        return $this->render('profile/show', [
            'profile'          => $profile,
            'roleLabel'        => $roleLabel,
            'stats'            => $stats,
            'friends'          => $friends,
            'friendsCount'     => $friendsCount,
            'friendshipStatus' => $friendshipStatus,
            'isOwn'            => $isOwn,
            'viewerId'         => $viewerId,
            'tab'              => $tab,
            'activity'         => $activity,
            'topics'           => $topics,
            'posts'            => $posts,
            'page'             => $page,
            'pages'            => $totalPages,
            'total'            => $totalItems,
            'csrf'             => $_SESSION['csrf_token'] ?? '',
        ]);
    }

    /**
     * Смешанная лента: создание тем + ответы (без первого поста темы).
     * @return array{items: array, total: int, pages: int}
     */
    private function buildActivity(int $userId, int $page, int $perPage): array
    {
        $postModel = new Post();
        // Берём больше, чтобы смешать
        $raw = $postModel->findActivityByUser($userId, 1, 60);

        $items = $raw['items'] ?? [];
        $total = count($items);
        $pages = max(1, (int)ceil($total / $perPage));
        $page = min($page, $pages);
        $offset = ($page - 1) * $perPage;
        $slice = array_slice($items, $offset, $perPage);

        return [
            'items' => $slice,
            'total' => $total,
            'pages' => $pages,
        ];
    }
}
