<?php
namespace App\Services;

use App\Models\Notification;
use App\Models\User;

/**
 * Фасад создания уведомлений.
 * Вызывается из ApplicationService / Report / Discussion / Friends.
 */
class NotificationService
{
    private Notification $model;

    public function __construct()
    {
        $this->model = new Notification();
        $this->model->ensureSchema();
    }

    /** Права текущего пользователя (для list/count). Админ = все ключи не нужны — передаём спец-флаг. */
    public static function permissionsForCurrentUser(): array
    {
        if (!AuthService::check()) {
            return [];
        }
        if (AuthService::isAdmin()) {
            // Админ видит все group-уведомления: подставляем известные ключи
            return [
                'applications.view',
                'applications.review',
                'reports.view',
                'reports.resolve',
                'resolve_report',
                'players.view',
                'discussions.view_mod',
                'threads.view_mod',
                'manage_roles',
                'view_logs',
                'manage_categories',
            ];
        }
        $user = AuthService::user();
        $perms = $user['permissions'] ?? [];
        if (is_string($perms)) {
            $perms = json_decode($perms, true) ?: [];
        }
        $keys = [];
        foreach ($perms as $k => $v) {
            if (!empty($v)) {
                $keys[] = $k;
            }
        }
        // can() + legacy → чтобы group-notify совпадали с реальными правами
        foreach ([
            'applications.view', 'applications.review',
            'reports.view', 'reports.resolve', 'resolve_report',
            'players.view', 'threads.view_mod', 'discussions.view_mod',
        ] as $extra) {
            if (AuthService::can($extra) && !in_array($extra, $keys, true)) {
                $keys[] = $extra;
            }
        }
        return $keys;
    }

    public function unreadCount(?int $userId = null): int
    {
        $userId = $userId ?? (int)(AuthService::user()['id'] ?? 0);
        if ($userId <= 0) {
            return 0;
        }
        return $this->model->unreadCount($userId, self::permissionsForCurrentUser());
    }

    public function list(?int $userId = null, int $limit = 30): array
    {
        $userId = $userId ?? (int)(AuthService::user()['id'] ?? 0);
        if ($userId <= 0) {
            return [];
        }
        return $this->model->listForUser($userId, self::permissionsForCurrentUser(), $limit);
    }

    public function markRead(int $id, ?int $userId = null): void
    {
        $userId = $userId ?? (int)(AuthService::user()['id'] ?? 0);
        if ($userId <= 0) {
            return;
        }
        $this->model->markRead($id, $userId);
    }

    public function markAllRead(?int $userId = null): void
    {
        $userId = $userId ?? (int)(AuthService::user()['id'] ?? 0);
        if ($userId <= 0) {
            return;
        }
        $this->model->markAllRead($userId, self::permissionsForCurrentUser());
    }

    /**
     * Взять в работу group-уведомление.
     * @return array{ok:bool, url?:string, message?:string, already?:bool}
     */
    public function claim(int $notificationId, ?int $userId = null): array
    {
        $userId = $userId ?? (int)(AuthService::user()['id'] ?? 0);
        if ($userId <= 0) {
            return ['ok' => false, 'message' => 'Unauthorized'];
        }

        $row = $this->model->findById($notificationId);
        if (!$row) {
            return ['ok' => false, 'message' => 'Не найдено'];
        }

        if (empty($row['target_permission'])) {
            return ['ok' => false, 'message' => 'Нельзя взять personal-уведомление'];
        }

        $perm = (string)$row['target_permission'];
        // Видит в списке (права из JSON) ИЛИ can() с legacy — можно брать
        $allowed = AuthService::isAdmin()
            || AuthService::can($perm)
            || in_array($perm, self::permissionsForCurrentUser(), true);
        if (!$allowed) {
            return ['ok' => false, 'message' => 'Нет права'];
        }

        $url = $row['data']['url'] ?? null;
        $already = !empty($row['is_dismissed']) || !empty($row['claimed_by']);

        // Всегда пробуем claim (снимет дубликаты по related_*)
        $this->model->claim($notificationId, $userId);

        return [
            'ok'      => true,
            'already' => $already,
            'url'     => $url,
        ];
    }

    /** Учитывать настройки пользователя для personal-уведомлений */
    private function wantsPersonal(int $userId, string $type): bool
    {
        if ($userId <= 0) {
            return false;
        }
        try {
            return (new User())->wantsNotification($userId, $type);
        } catch (\Throwable $e) {
            return true;
        }
    }

    // ─── Конкретные события ───────────────────────────────────────────

    public function friendRequest(int $fromUserId, int $toUserId, string $fromUsername): void
    {
        if (!$this->wantsPersonal($toUserId, 'friend_request')) {
            return;
        }
        $this->model->createForUser($toUserId, 'friend_request', [
            'from_user_id' => $fromUserId,
            'from'         => $fromUsername,
            'message'      => $fromUsername . ' хочет добавить вас в друзья',
            'url'          => '/profile/' . rawurlencode($fromUsername),
        ], 'friendship', $fromUserId);
    }

    /** Новое личное сообщение */
    public function privateMessage(int $toUserId, int $fromUserId, string $fromUsername, string $content): void
    {
        if (!$this->wantsPersonal($toUserId, 'private_message')) {
            return;
        }
        $plain = trim(preg_replace('/\s+/u', ' ', strip_tags($content)));
        $preview = mb_strlen($plain) > 60 ? mb_substr($plain, 0, 57) . '…' : $plain;

        $this->model->createForUser($toUserId, 'private_message', [
            'from_user_id' => $fromUserId,
            'from'         => $fromUsername,
            'message'      => $fromUsername . ': ' . $preview,
            'url'          => '/messages/' . rawurlencode($fromUsername),
        ], 'private_message', $fromUserId);
    }

    public function applicationSubmitted(int $applicationId, int $applicantUserId, string $formName, string $applicantName): void
    {
        $this->model->createForPermission('applications.review', 'application_new', [
            'application_id' => $applicationId,
            'from_user_id'   => $applicantUserId,
            'from'           => $applicantName,
            'message'        => 'Новая заявка: ' . $formName . ' от ' . $applicantName,
            'url'            => '/moderation/applications/show/' . $applicationId,
        ], 'application', $applicationId);
    }

    public function applicationStatusChanged(int $applicationId, int $applicantUserId, string $status, string $formName, ?string $comment = null): void
    {
        if (!$this->wantsPersonal($applicantUserId, 'application_status')) {
            return;
        }

        $labels = [
            'accepted'   => 'принята',
            'rejected'   => 'отклонена',
            'needs_info' => 'требует уточнения',
        ];
        $label = $labels[$status] ?? $status;
        $msg = 'Ваша заявка «' . $formName . '» ' . $label;
        if ($comment) {
            $msg .= ': ' . mb_substr($comment, 0, 120);
        }
        $this->model->createForUser($applicantUserId, 'application_status', [
            'application_id' => $applicationId,
            'status'         => $status,
            'message'        => $msg,
            'url'            => '/my/applications/' . $applicationId,
        ], 'application', $applicationId);

        // Групповое «новая заявка» больше не актуально
        if (in_array($status, ['accepted', 'rejected'], true)) {
            $this->model->dismissRelated('application', $applicationId);
        }
    }

    public function applicationStaffMessage(int $applicationId, int $applicantUserId, string $formName): void
    {
        if (!$this->wantsPersonal($applicantUserId, 'application_reply')) {
            return;
        }

        $this->model->createForUser($applicantUserId, 'application_reply', [
            'application_id' => $applicationId,
            'message'        => 'Новый ответ по заявке «' . $formName . '»',
            'url'            => '/my/applications/' . $applicationId,
        ], 'application', $applicationId);
    }

    public function applicationPlayerReply(int $applicationId, string $applicantName, string $formName): void
    {
        $this->model->createForPermission('applications.review', 'application_player_reply', [
            'application_id' => $applicationId,
            'from'           => $applicantName,
            'message'        => $applicantName . ' ответил по заявке «' . $formName . '»',
            'url'            => '/moderation/applications/show/' . $applicationId,
        ], 'application', $applicationId);
    }

    public function reportCreated(int $reportId, int $reporterId, string $reporterName, string $targetLabel = ''): void
    {
        $msg = 'Новый репорт' . ($targetLabel !== '' ? ': ' . $targetLabel : '') . ' от ' . $reporterName;
        $this->model->createForPermission('reports.resolve', 'report_new', [
            'report_id'    => $reportId,
            'from_user_id' => $reporterId,
            'from'         => $reporterName,
            'message'      => $msg,
            'url'          => '/moderation/reports?id=' . $reportId,
        ], 'report', $reportId);
    }

    public function reportResolved(int $reportId, int $reporterId, string $status): void
    {
        if (!$this->wantsPersonal($reporterId, 'report_status')) {
            return;
        }

        $labels = [
            'resolved' => 'рассмотрен',
            'rejected' => 'отклонён',
            'closed'   => 'закрыт',
        ];
        $label = $labels[$status] ?? $status;
        $this->model->createForUser($reporterId, 'report_status', [
            'report_id' => $reportId,
            'status'    => $status,
            'message'   => 'Ваш репорт ' . $label,
            'url'       => '/my/reports/' . $reportId,
        ], 'report', $reportId);

        $this->model->dismissRelated('report', $reportId);
    }

    public function reportStaffReply(int $reportId, int $reporterId): void
    {
        if (!$this->wantsPersonal($reporterId, 'report_reply')) {
            return;
        }

        $this->model->createForUser($reporterId, 'report_reply', [
            'report_id' => $reportId,
            'message'   => 'Новый ответ по вашему репорту',
            'url'       => '/my/reports/' . $reportId,
        ], 'report', $reportId);
    }

    public function postReply(int $threadId, int $authorUserId, string $replierName, string $threadTitle, string $slug = ''): void
    {
        if (!$this->wantsPersonal($authorUserId, 'post_reply')) {
            return;
        }

        if ($authorUserId <= 0) {
            return;
        }
        $url = $slug !== '' ? '/forums/' . $slug : '/forums/' . $threadId;
        $this->model->createForUser($authorUserId, 'post_reply', [
            'thread_id' => $threadId,
            'from'      => $replierName,
            'message'   => $replierName . ' ответил в теме «' . mb_substr($threadTitle, 0, 60) . '»',
            'url'       => $url,
        ], 'thread', $threadId);
    }

    /**
     * Уведомить подписчиков о новом сообщении (не при редактировании).
     * @param int[] $subscriberIds
     */
    public function threadNewPost(
        array $subscriberIds,
        int $threadId,
        string $slug,
        string $threadTitle,
        string $fromName,
        int $postId
    ): void {
        $title = mb_substr($threadTitle, 0, 60);
        $url = '/forums/' . ($slug !== '' ? $slug : (string)$threadId);
        if ($postId > 0) {
            $url .= '#post-' . $postId;
        }
        $msg = $fromName . ' написал в теме «' . $title . '»';
        foreach ($subscriberIds as $uid) {
            $uid = (int)$uid;
            if ($uid <= 0) {
                continue;
            }
            if (!$this->wantsPersonal($uid, 'thread_reply')) {
                continue;
            }
            $this->model->createForUser($uid, 'thread_reply', [
                'thread_id' => $threadId,
                'post_id'   => $postId,
                'from'      => $fromName,
                'message'   => $msg,
                'url'       => $url,
            ], 'thread', $threadId);
        }
    }

    public function dismiss(string $relatedType, int $relatedId): void
    {
        $this->model->dismissRelated($relatedType, $relatedId);
    }

    public function markFriendRequestHandled(int $toUserId, int $fromUserId): void
    {
        $this->model->markFriendRequestRead($toUserId, $fromUserId);
    }
}
