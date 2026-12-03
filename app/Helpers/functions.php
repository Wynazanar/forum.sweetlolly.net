<?php

if (!function_exists('env')) {
    function env(string $key, mixed $default = null): mixed
    {
        return $_ENV[$key] ?? $_SERVER[$key] ?? $default;
    }
}

if (!function_exists('config')) {
    function config(string $key, mixed $default = null): mixed
    {
        static $config = null;

        if ($config === null) {
            $config = [
                'app'      => require __DIR__ . '/../Config/app.php',
                'database' => require __DIR__ . '/../Config/database.php',
                'bridge'   => require __DIR__ . '/../Config/bridge.php',
            ];
        }

        $keys = explode('.', $key);
        $value = $config;

        foreach ($keys as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }
}

if (!function_exists('url')) {
    function url(string $path = ''): string
    {
        $base = rtrim((string) config('app.base_path'), '/');
        $path = '/' . ltrim($path, '/');

        if ($path === '/') {
            return $base . '/';
        }

        return $base . rtrim($path, '/');
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string
    {
        return url('assets/' . ltrim($path, '/'));
    }
}
if (!function_exists('avatar_url')) {
    /**
     * URL аватара: свой файл/URL или Minecraft-bust по нику.
     * Для локальных файлов добавляет ?v=mtime, чтобы сбросить кэш после замены.
     */
    function avatar_url(?string $avatar, string $username = 'player'): string
    {
        $avatar = trim((string)$avatar);
        $username = trim($username) !== '' ? trim($username) : 'player';

        if ($avatar === '') {
            return 'https://nmsr.nickac.dev/bust/' . rawurlencode($username);
        }

        if (preg_match('#^https?://#i', $avatar)) {
            return $avatar;
        }

        $rel = ltrim($avatar, '/');
        $href = url($rel);

        // cache-bust для uploads/avatars/*
        $public = dirname(__DIR__, 1) . '/../public/' . $rel;
        // app/Helpers -> project root is parent of app
        $public = dirname(__DIR__, 2) . '/public/' . $rel;
        if (is_file($public)) {
            $href .= (str_contains($href, '?') ? '&' : '?') . 'v=' . (int)filemtime($public);
        }

        return $href;
    }
}

if (!function_exists('avatar_safe_name')) {
    /** Имя файла аватара по нику: только безопасные символы */
    function avatar_safe_name(string $username): string
    {
        $s = preg_replace('/[^a-zA-Z0-9._-]+/', '_', $username) ?? 'user';
        $s = trim($s, '._-');
        if ($s === '') {
            $s = 'user';
        }
        return mb_substr($s, 0, 64);
    }
}
