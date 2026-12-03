<?php
namespace App\Services;

/**
 * Хранение аватаров: один файл на игрока (по нику), старые расширения удаляются.
 */
class AvatarService
{
    public const MAX_BYTES = 2 * 1024 * 1024; // 2 MB

    public const MIME_EXT = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];

    public function publicDir(): string
    {
        return dirname(__DIR__, 2) . '/public';
    }

    public function avatarsDir(): string
    {
        return $this->publicDir() . '/uploads/avatars';
    }

    public function ensureDir(): bool
    {
        $dir = $this->avatarsDir();
        if (is_dir($dir)) {
            return is_writable($dir);
        }
        return @mkdir($dir, 0755, true) && is_writable($dir);
    }

    /** Удалить все локальные аватары пользователя (любое расширение). */
    public function deleteLocal(string $username): void
    {
        $base = avatar_safe_name($username);
        $dir = $this->avatarsDir();
        if (!is_dir($dir)) {
            return;
        }
        foreach (glob($dir . '/' . $base . '.*') ?: [] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    /**
     * Загрузить новый аватар, заменить старый.
     * @return array{ok:bool, path?:string, error?:string}
     */
    public function storeUpload(array $file, string $username): array
    {
        // Пустой $_FILES при превышении post_max_size
        if ($file === [] || (!isset($file['error']) && empty($file['tmp_name']))) {
            $postMax = ini_get('post_max_filesize') ?: ini_get('post_max_size') ?: '?';
            $upMax = ini_get('upload_max_filesize') ?: '?';
            return [
                'ok' => false,
                'error' => 'Файл не дошёл до сервера. Часто это лимит размера: upload_max_filesize='
                    . $upMax . ', post_max_size=' . $postMax
                    . '. Уменьшите фото или сожмите его.',
            ];
        }

        $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => $this->phpUploadError($err)];
        }

        $tmp = (string)($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return ['ok' => false, 'error' => 'Временный файл загрузки отсутствует (возможна блокировка сервером).'];
        }

        $size = (int)($file['size'] ?? 0);
        if ($size <= 0) {
            return ['ok' => false, 'error' => 'Пустой файл (0 байт).'];
        }
        if ($size > self::MAX_BYTES) {
            $mb = round($size / 1048576, 2);
            return [
                'ok' => false,
                'error' => 'Файл слишком большой: ' . $mb . ' МБ. Максимум 2 МБ. Сожмите изображение.',
            ];
        }

        $mime = '';
        if (class_exists(\finfo::class)) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = (string)$finfo->file($tmp);
        } elseif (function_exists('mime_content_type')) {
            $mime = (string)@mime_content_type($tmp);
        }

        // fallback by extension if mime empty
        if ($mime === '' || $mime === 'application/octet-stream') {
            $extGuess = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
            $map = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'];
            if (isset($map[$extGuess])) {
                $mime = $map[$extGuess];
            }
        }

        if (!isset(self::MIME_EXT[$mime])) {
            return [
                'ok' => false,
                'error' => 'Формат не поддерживается'
                    . ($mime !== '' ? ' (сервер определил: ' . $mime . ')' : '')
                    . '. Допустимы: JPG, PNG, WEBP, GIF.',
            ];
        }

        // Проверка, что это реально картинка
        $info = @getimagesize($tmp);
        if ($info === false) {
            return ['ok' => false, 'error' => 'Файл не является корректным изображением (повреждён или это не картинка).'];
        }

        if (!$this->ensureDir()) {
            return ['ok' => false, 'error' => 'Папка uploads/avatars недоступна для записи. Проверьте права на public/uploads.'];
        }

        $ext = self::MIME_EXT[$mime];
        $base = avatar_safe_name($username);
        $rel = 'uploads/avatars/' . $base . '.' . $ext;
        $dest = $this->publicDir() . '/' . $rel;

        // Удалить старые варианты (другие расширения / прежние имена)
        $this->deleteLocal($username);

        if (!@move_uploaded_file($tmp, $dest)) {
            // иногда open_basedir / SELinux
            if (!@copy($tmp, $dest)) {
                $last = error_get_last();
                $detail = $last['message'] ?? 'нет деталей';
                return ['ok' => false, 'error' => 'Не удалось сохранить файл на диск: ' . $detail];
            }
            @unlink($tmp);
        }
        @chmod($dest, 0644);

        if (!is_file($dest)) {
            return ['ok' => false, 'error' => 'Файл не появился после сохранения. Проверьте права на public/uploads/avatars.'];
        }

        return ['ok' => true, 'path' => $rel];
    }

    private function phpUploadError(int $code): string
    {
        $upMax = ini_get('upload_max_filesize') ?: '?';
        $postMax = ini_get('post_max_size') ?: '?';

        return match ($code) {
            UPLOAD_ERR_INI_SIZE => 'Файл больше лимита PHP upload_max_filesize (' . $upMax . '). Сожмите фото.',
            UPLOAD_ERR_FORM_SIZE => 'Файл больше лимита формы. Максимум 2 МБ.',
            UPLOAD_ERR_PARTIAL => 'Файл загрузился только частично. Повторите попытку.',
            UPLOAD_ERR_NO_FILE => 'Файл не выбран.',
            UPLOAD_ERR_NO_TMP_DIR => 'На сервере нет временной папки для загрузок (tmp).',
            UPLOAD_ERR_CANT_WRITE => 'Сервер не смог записать файл на диск (права/место).',
            UPLOAD_ERR_EXTENSION => 'Загрузку остановило PHP-расширение.',
            default => 'Ошибка загрузки, код ' . $code . '. Лимиты: upload_max_filesize=' . $upMax . ', post_max_size=' . $postMax,
        };
    }
}
