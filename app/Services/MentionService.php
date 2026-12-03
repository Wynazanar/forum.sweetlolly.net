<?php
namespace App\Services;

use App\Models\User;
use App\Models\Notification;

/**
 * @ник — разбор, ссылки в HTML, уведомления.
 */
class MentionService
{
    /** @return string[] уникальные ники без @ */
    public function extract(string $text): array
    {
        if ($text === '') {
            return [];
        }
        if (!preg_match_all('/(?:^|[\s(])@([A-Za-z0-9_]{2,32})\b/u', $text, $m)) {
            return [];
        }
        $names = [];
        foreach ($m[1] as $n) {
            $names[mb_strtolower($n)] = $n;
        }
        return array_values($names);
    }

    /** Подсветка @ников ссылками (после htmlspecialchars). */
    public function linkifyEscaped(string $escapedHtml): string
    {
        return preg_replace_callback(
            '/(^|[\s(])@([A-Za-z0-9_]{2,32})\b/u',
            static function ($m) {
                $nick = $m[2];
                $url = url('/profile/' . rawurlencode($nick));
                return $m[1] . '<a class="mention" href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">@'
                    . htmlspecialchars($nick, ENT_QUOTES, 'UTF-8') . '</a>';
            },
            $escapedHtml
        ) ?? $escapedHtml;
    }

    /**
     * Уведомить упомянутых (кроме автора).
     * @param string[] $names
     */
    public function notify(array $names, int $fromUserId, string $fromName, string $url, string $contextLabel): void
    {
        if ($names === []) {
            return;
        }
        $userModel = new User();
        $notif = new Notification();
        $notif->ensureSchema();

        foreach ($names as $name) {
            $u = $userModel->findByUsername($name);
            if (!$u) {
                continue;
            }
            $uid = (int)$u['id'];
            if ($uid === $fromUserId) {
                continue;
            }
            if (!$userModel->wantsNotification($uid, 'mention')) {
                // fallback: если ключа нет — разрешаем
                $prefs = $userModel->getNotificationPrefs($uid);
                if (array_key_exists('mention', $prefs) && empty($prefs['mention'])) {
                    continue;
                }
            }
            $notif->createForUser($uid, 'mention', [
                'from_user_id' => $fromUserId,
                'from'         => $fromName,
                'message'      => $fromName . ' упомянул(а) вас' . ($contextLabel !== '' ? ' в «' . mb_substr($contextLabel, 0, 60) . '»' : ''),
                'url'          => $url,
            ], 'mention', $fromUserId);
        }
    }

    public function notifyFromPlain(
        string $plain,
        int $fromUserId,
        string $fromName,
        string $url,
        string $contextLabel = ''
    ): void {
        $this->notify($this->extract($plain), $fromUserId, $fromName, $url, $contextLabel);
    }
}
