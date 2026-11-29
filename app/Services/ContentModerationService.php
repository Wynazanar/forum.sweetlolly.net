<?php
namespace App\Services;

/**
 * Автопроверка текста/блоков перед публикацией.
 *
 * Умеет ловить не только точное слово, но и:
 *  - латиницу вместо кириллицы (x→х, y→у, a→а …)
 *  - пропуски/вставки разделителей (х.у.й, х*уй, х у й)
 *  - одну опечатку (пропуск/замена буквы) при длине слова ≥ 4
 */
class ContentModerationService
{
    private array $config;

    /** Латиница / похожие символы → кириллица */
    private const LOOKALIKES = [
        'a' => 'а', 'b' => 'в', 'c' => 'с', 'e' => 'е', 'ё' => 'е',
        'h' => 'н', 'k' => 'к', 'm' => 'м', 'n' => 'п', 'o' => 'о',
        'p' => 'р', 'r' => 'г', 't' => 'т', 'u' => 'и', 'x' => 'х',
        'y' => 'у', 's' => 'с',
        '0' => 'о', '3' => 'з', '4' => 'ч', '6' => 'б',
        '@' => 'а', '$' => 'с',
    ];

    public function __construct(?array $config = null)
    {
        if ($config !== null) {
            $this->config = $config;
            return;
        }
        $path = dirname(__DIR__) . '/Config/moderation_filters.php';
        $this->config = is_file($path) ? (require $path) : ['enabled' => false];
    }

    /**
     * @param array $blocks content_blocks
     * @return array{ok: bool, reasons: string[]}
     */
    public function checkBlocks(array $blocks): array
    {
        $text = '';
        foreach ($blocks as $b) {
            if (($b['type'] ?? '') === 'text') {
                $text .= ' ' . ($b['md'] ?? '');
            }
            if (($b['type'] ?? '') === 'images') {
                foreach ($b['items'] ?? [] as $it) {
                    if (!empty($it['href'])) {
                        $text .= ' ' . $it['href'];
                    }
                }
            }
        }
        return $this->checkText($text);
    }

    /**
     * @return array{ok: bool, reasons: string[]}
     */
    public function checkText(string $text): array
    {
        if (empty($this->config['enabled'])) {
            return ['ok' => true, 'reasons' => []];
        }

        $reasons = [];
        $fuzzy = !empty($this->config['fuzzy']);
        $maxDist = max(0, (int)($this->config['max_distance'] ?? 1));
        $gaps = array_key_exists('allow_letter_gaps', $this->config)
            ? (bool)$this->config['allow_letter_gaps']
            : true;

        $normalized = $this->normalize($text);
        // только буквы/цифры слитно — для поиска «х.у.й» → «хуй»
        $compact = preg_replace('/[^\p{L}\p{N}]+/u', '', $normalized) ?? $normalized;
        $tokens = preg_split('/\s+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        foreach ($this->config['stop_words'] ?? [] as $word) {
            $word = trim((string)$word);
            if ($word === '') {
                continue;
            }
            $nw = $this->normalize($word);
            $cw = preg_replace('/[^\p{L}\p{N}]+/u', '', $nw) ?? $nw;
            if ($cw === '') {
                continue;
            }

            $hit = false;

            // 1) Точное вхождение в нормализованном тексте
            if (mb_strpos($normalized, $nw) !== false || mb_strpos($compact, $cw) !== false) {
                $hit = true;
            }

            // 2) Буквы с разделителями: х.у.й / х*у*й / х у й
            if (!$hit && $gaps && mb_strlen($cw) >= 3) {
                $pattern = $this->gapPattern($cw);
                if ($pattern !== '' && preg_match($pattern, $normalized)) {
                    $hit = true;
                }
            }

            // 3) Нечёткое: расстояние Левенштейна ≤ max_distance к токену
            if (!$hit && $fuzzy && mb_strlen($cw) >= 4) {
                foreach ($tokens as $token) {
                    $ct = preg_replace('/[^\p{L}\p{N}]+/u', '', $token) ?? $token;
                    if ($ct === '') {
                        continue;
                    }
                    // сравниваем только близкие по длине
                    $lenDiff = abs(mb_strlen($ct) - mb_strlen($cw));
                    if ($lenDiff > $maxDist) {
                        continue;
                    }
                    if ($this->mbLevenshtein($ct, $cw) <= $maxDist) {
                        $hit = true;
                        break;
                    }
                    // подстрока с одной опечаткой: скользящее окно
                    if (mb_strlen($ct) > mb_strlen($cw)) {
                        $wLen = mb_strlen($cw);
                        $maxI = mb_strlen($ct) - $wLen + $maxDist;
                        for ($i = 0; $i <= max(0, $maxI); $i++) {
                            $slice = mb_substr($ct, $i, $wLen + $maxDist);
                            // try exact window sizes around wLen
                            for ($L = max(1, $wLen - $maxDist); $L <= $wLen + $maxDist; $L++) {
                                $sub = mb_substr($ct, $i, $L);
                                if ($sub !== '' && $this->mbLevenshtein($sub, $cw) <= $maxDist) {
                                    $hit = true;
                                    break 3;
                                }
                            }
                        }
                    }
                }
            }

            if ($hit) {
                $reasons[] = 'Стоп-слово: «' . $word . '»';
            }
        }

        foreach ($this->config['bad_link_parts'] ?? [] as $part) {
            $part = trim((string)$part);
            if ($part === '') {
                continue;
            }
            if (mb_strpos(mb_strtolower($text), mb_strtolower($part)) !== false) {
                $reasons[] = 'Подозрительная ссылка: «' . $part . '»';
            }
        }

        $maxLinks = (int)($this->config['max_links'] ?? 0);
        if ($maxLinks > 0) {
            preg_match_all('~https?://[^\s<>"\']++~iu', $text, $m);
            $count = count($m[0] ?? []);
            if ($count > $maxLinks) {
                $reasons[] = 'Слишком много ссылок: ' . $count . ' (лимит ' . $maxLinks . ')';
            }
        }

        $reasons = array_values(array_unique($reasons));
        return [
            'ok'      => $reasons === [],
            'reasons' => $reasons,
        ];
    }

    public function resolvePublishStatus(array $blocks, bool $canBypass): string
    {
        if ($canBypass) {
            return 'published';
        }
        $check = $this->checkBlocks($blocks);
        return $check['ok'] ? 'published' : 'pending';
    }

    /** Нормализация: lower + lookalikes + ё→е + схлопывание пробелов */
    private function normalize(string $text): string
    {
        $text = mb_strtolower($text);
        $text = str_replace('ё', 'е', $text);
        $out = '';
        $len = mb_strlen($text);
        for ($i = 0; $i < $len; $i++) {
            $ch = mb_substr($text, $i, 1);
            if (isset(self::LOOKALIKES[$ch])) {
                $ch = self::LOOKALIKES[$ch];
            }
            $out .= $ch;
        }
        // разделители между буквами оставляем как пробел (для gap-pattern)
        $out = preg_replace('/[\.\,\;\:\*\-\_\+\=\|\/\\\\·•]+/u', ' ', $out) ?? $out;
        $out = preg_replace('/\s+/u', ' ', $out) ?? $out;
        return trim($out);
    }

    /** Регулярка: буквы слова с опциональным мусором между ними */
    private function gapPattern(string $compactWord): string
    {
        $chars = preg_split('//u', $compactWord, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($chars) < 3) {
            return '';
        }
        $parts = [];
        foreach ($chars as $ch) {
            $parts[] = preg_quote($ch, '/');
        }
        // между буквами: 0–3 не-буквенных символа
        $body = implode('[^\p{L}\p{N}]{0,3}', $parts);
        return '/' . $body . '/u';
    }

    /** Levenshtein для UTF-8 (короткие строки) */
    private function mbLevenshtein(string $a, string $b): int
    {
        if (function_exists('levenshtein') && strlen($a) === mb_strlen($a) && strlen($b) === mb_strlen($b)) {
            // pure ASCII fast path
            return levenshtein($a, $b);
        }
        $al = preg_split('//u', $a, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $bl = preg_split('//u', $b, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $n = count($al);
        $m = count($bl);
        if ($n === 0) {
            return $m;
        }
        if ($m === 0) {
            return $n;
        }
        $prev = range(0, $m);
        for ($i = 1; $i <= $n; $i++) {
            $cur = [$i];
            for ($j = 1; $j <= $m; $j++) {
                $cost = ($al[$i - 1] === $bl[$j - 1]) ? 0 : 1;
                $cur[$j] = min(
                    $prev[$j] + 1,
                    $cur[$j - 1] + 1,
                    $prev[$j - 1] + $cost
                );
            }
            $prev = $cur;
        }
        return (int)$prev[$m];
    }
}
