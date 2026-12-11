<?php

function mbTrim(string $s, string $chars = " \t\n\r\x0B"): string
{
    $set = preg_quote($chars, '/');
    return preg_replace('/^[' . $set . '\s]+|[' . $set . '\s]+$/u', '', $s) ?? trim($s);
}

function env(string $key, $default = null)
{
    $v = getenv($key);
    if ($v === false || $v === '') {
        $v = $_ENV[$key] ?? null;
    }
    return ($v === null || $v === '') ? $default : $v;
}

function envList(string $key, array $default = []): array
{
    $v = env($key);
    if ($v === null) {
        return $default;
    }
    return array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', (string) $v) ?: []), static fn($x) => $x !== ''));
}

function h($text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function bidi(string $text): string
{
    return "\u{2068}{$text}\u{2069}";
}

function dirMark(string $text): string
{
    $first = preg_match('/\p{L}/u', $text, $m) ? $m[0] : '';
    return ($first === '' || preg_match('/[\p{Arabic}\p{Hebrew}\p{Thaana}\p{Syriac}\p{Nko}\p{Samaritan}\p{Mandaic}]/u', $first)) ? "\u{200F}" : "\u{200E}";
}

function userName(array $from): string
{
    $name = trim(($from['first_name'] ?? '') . ' ' . ($from['last_name'] ?? ''));
    return $name !== '' ? $name : L('کاربر', 'User');
}

function safeName(array $from, int $max = 32): string
{
    return bidi(h(mb_substr(userName($from), 0, $max)));
}

function userTag(?int $id, string $name, ?string $username = null): string
{
    $name = mbTrim($name);
    if ($id !== null && $id > 0) {
        return '<a href="tg://user?id=' . $id . '">' . bidi(h($name !== '' ? $name : (($username ?? '') !== '' ? $username : (string) $id))) . '</a>';
    }
    if ($username !== null && $username !== '') {
        return '@' . h($username);
    }
    return bidi(h($name));
}

function L(string $fa, string $en): string
{
    return Lang::pick($fa, $en);
}

function fa($text): string
{
    if (Lang::is('en')) {
        return (string) $text;
    }
    return strtr((string) $text, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
        '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
}

function en($text): string
{
    return strtr((string) $text, [
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ]);
}

function btn(string $text, string $data, ?string $style = 'primary'): array
{
    $b = ['text' => $text, 'callback_data' => $data];
    if ($style !== null) {
        $b['style'] = $style;
    }
    return $b;
}

function urlBtn(string $text, string $url, ?string $style = 'primary'): array
{
    $b = ['text' => $text, 'url' => $url];
    if ($style !== null) {
        $b['style'] = $style;
    }
    return $b;
}

function copyBtn(string $text, string $copy, ?string $style = 'primary'): array
{
    $b = ['text' => $text, 'copy_text' => ['text' => mb_substr($copy, 0, 256)]];
    if ($style !== null) {
        $b['style'] = $style;
    }
    return $b;
}

function ikb(array $rows): array
{
    return ['inline_keyboard' => array_values(array_filter($rows, static fn($r) => !empty($r)))];
}

function logLine(string $level, string $tag, string $msg): void
{
    $msg  = preg_replace('/\s+/u', ' ', trim($msg)) ?? $msg;
    $line = sprintf('%-5s %-6s %s', $level, $tag, mb_substr($msg, 0, 500));
    if (PHP_SAPI === 'cli-server') {
        if (@file_put_contents('/proc/1/fd/' . ($level === 'ERROR' ? 2 : 1), $line . "\n", FILE_APPEND) === false) {
            error_log($line);
        }
        return;
    }
    if ($level === 'ERROR' || !defined('STDOUT')) {
        error_log($line);
        return;
    }
    fwrite(STDOUT, $line . "\n");
}

function logInfo(string $tag, string $msg): void
{
    logLine('INFO', $tag, $msg);
}

function logWarn(string $tag, string $msg): void
{
    logLine('WARN', $tag, $msg);
}

function logError(string $tag, string $msg = ''): void
{
    if ($msg === '') {
        [$tag, $msg] = ['app', $tag];
    }
    logLine('ERROR', $tag, $msg);
}

function divider(): string
{
    return '━━━━━━━━━━━━';
}

function cardBlock(string $title, string $body, bool $center = true): string
{
    $body = trim($body, "\n");
    $head = '<aside><b>' . $title . '</b></aside>';
    if ($body === '') {
        return $head;
    }
    return $head . '<' . ($center ? 'aside' : 'blockquote') . '>' . str_replace("\n", '<br>', $body) . '</' . ($center ? 'aside' : 'blockquote') . '>';
}

function boxOnly(string $body): string
{
    return Rich::RAW . '<aside>' . str_replace("\n", '<br>', trim($body, "\n")) . '</aside>';
}

function card(string $title, string $body): string
{
    return Rich::RAW . cardBlock($title, $body);
}

/** پیام خطا/اعلان: هر خط وسط‌چین، بدون عنوان و کادر؛ همه‌ی خطاها با همین شکل. */
function errc(string $text): string
{
    if (str_starts_with($text, Rich::RAW)) {
        return $text;
    }
    $out = '';
    foreach (preg_split('/\n+/', trim($text, "\n")) ?: [] as $line) {
        if (trim($line) !== '') {
            $out .= '<aside>' . $line . '</aside>';
        }
    }
    return $out === '' ? $text : Rich::RAW . $out;
}

/** متن ساده‌ی یه پیام errc برای جاهایی که HTML ریچ نمی‌گیرن (alert و…). */
function errPlain(string $text): string
{
    return trim(strip_tags(str_replace(['</aside><aside>', Rich::RAW], ["\n", ''], $text)));
}

/** عنوان وسط‌چین + متن توی کادر؛ خط اول بولد (یا خط اول) عنوانه؛ پیام تک‌خطی دست‌نخورده می‌مونه */
function asCard(string $text): string
{
    if (str_starts_with($text, Rich::RAW)) {
        return $text;
    }
    $text = trim($text, "\n");
    if (preg_match('/^([^<\n]*)<b>([^\n]*?)<\/b>[^\S\n]*(?:\n+(.*))?$/su', $text, $m)) {
        return Rich::RAW . cardBlock($m[1] . $m[2], preg_replace('/\n{2,}/', "\n", (string) ($m[3] ?? '')) ?? '');
    }
    $parts = preg_split('/\n+/', $text, 2) ?: [$text];
    if (count($parts) === 2 && trim($parts[1]) !== '') {
        return Rich::RAW . cardBlock($parts[0], preg_replace('/\n{2,}/', "\n", $parts[1]) ?? $parts[1]);
    }
    return $text;
}

/** کپشن زیر اسلایدشو/آلبوم: کارت (عنوان وسط‌چین + کادر) یا پاراگراف ساده برای متن تک‌خطی */
function capHtml(string $cap): string
{
    $c = capCard($cap);
    return str_starts_with($c, Rich::RAW) ? substr($c, strlen(Rich::RAW)) : $c;
}

/** کپشن رسانه: متن چندخطی → کارت (عنوان وسط‌چین + کادر)، متن تک‌خطی → کادر ساده */
function capCard(string $cap): string
{
    $c = asCard($cap);
    if ($c === '' || str_starts_with($c, Rich::RAW)) {
        return $c;
    }
    return boxOnly($c);
}

/** کارت ریچ (aside + blockquote) → کپشن کلاسیک: عنوان بولد و متن توی blockquote؛ کپشن کلاسیک <br> و <p> و <aside> نمی‌فهمه. */
function classicHtml(string $html): string
{
    $h = str_starts_with($html, Rich::RAW) ? substr($html, strlen(Rich::RAW)) : $html;
    $h = (string) preg_replace('#<aside>(.*?)</aside>#su', "$1\n", $h);
    $h = (string) preg_replace_callback('#<blockquote(?:\s[^>]*)?>(.*?)</blockquote>#su', static fn(array $m): string => '<blockquote>' . str_replace(['<br>', '<br/>'], "\n", $m[1]) . '</blockquote>', $h);
    $h = (string) preg_replace('#<p>(.*?)</p>#su', "$1\n", $h);
    $h = str_replace(['<br>', '<br/>'], "\n", $h);
    return trim((string) preg_replace('/\n{3,}/', "\n\n", $h), "\n");
}

/** $center=false برای متن‌های تولیدشده‌ی هوش مصنوعی (جواب، ترجمه، روست): کادر بدون وسط‌چین. */
function titled(string $text, bool $multi = false, bool $center = true): string
{
    if (str_starts_with($text, Rich::RAW)) {
        return $text;
    }
    $text = trim(preg_replace('/\n{3,}/', "\n\n", preg_replace('/^' . preg_quote(divider(), '/') . '$/mu', '', $text) ?? $text) ?? $text, "\n");
    $out  = '';
    foreach ($multi ? (preg_split('/\n\n(?=<b>[^<\n]+<\/b>(?:\n|$))/u', $text) ?: [$text]) : [$text] as $part) {
        if (preg_match('/^\s*<b>([^<\n]+)<\/b>([^\n]*)(?:\n(.*))?$/su', $part, $m)) {
            $out .= cardBlock($m[1] . rtrim($m[2]), $m[3] ?? '', $center);
        } else {
            $out .= '<p>' . str_replace("\n", '<br>', $part) . '</p>';
        }
    }
    return Rich::RAW . $out;
}

/** RichText (رشته | آرایه‌ی RichText | آبجکت با text) → متن ساده. */
function richTextPlain(mixed $t): string
{
    if (is_string($t)) {
        return $t;
    }
    if (!is_array($t)) {
        return '';
    }
    if (array_is_list($t)) {
        $o = '';
        foreach ($t as $x) {
            $o .= richTextPlain($x);
        }
        return $o;
    }
    foreach (['text', 'expression'] as $k) {
        if (isset($t[$k])) {
            return richTextPlain($t[$k]);
        }
    }
    return '';
}

/** بلوک‌های پیام ریچ (Message.rich_message.blocks) → متن ساده، هر بلوک یه خط؛ مدیا فقط با کپشنش. */
function richBlocksPlain(mixed $blocks, int $depth = 0): string
{
    if (!is_array($blocks) || $depth > 16) {
        return '';
    }
    $lines = [];
    foreach ($blocks as $b) {
        if (!is_array($b)) {
            continue;
        }
        $type = (string) ($b['type'] ?? '');
        if ($type === 'divider' || $type === 'thinking') {
            continue;
        }
        $parts = [];
        foreach (['summary', 'text', 'expression'] as $k) {
            if (isset($b[$k])) {
                $x = trim(richTextPlain($b[$k]));
                if ($x !== '') {
                    $parts[] = $x;
                }
            }
        }
        if (isset($b['blocks'])) {
            $x = richBlocksPlain($b['blocks'], $depth + 1);
            if ($x !== '') {
                $parts[] = $x;
            }
        }
        if (isset($b['items']) && is_array($b['items'])) {
            foreach ($b['items'] as $it) {
                if (!is_array($it)) {
                    continue;
                }
                $label = trim(richTextPlain($it['label'] ?? ''));
                $body  = isset($it['blocks']) ? richBlocksPlain($it['blocks'], $depth + 1) : trim(richTextPlain($it['text'] ?? ''));
                if ($body !== '') {
                    $parts[] = ($label !== '' ? $label . ' ' : '• ') . $body;
                }
            }
        }
        if (isset($b['cells']) && is_array($b['cells'])) {
            foreach ($b['cells'] as $row) {
                $cells = [];
                foreach ((array) $row as $c) {
                    $x = trim(richTextPlain(is_array($c) && !isset($c['text']) && array_is_list($c) ? $c : ($c['text'] ?? '')));
                    if ($x !== '') {
                        $cells[] = $x;
                    }
                }
                if ($cells) {
                    $parts[] = implode(' | ', $cells);
                }
            }
        }
        foreach (['caption', 'credit'] as $k) {
            if (isset($b[$k])) {
                $x = trim(richTextPlain($b[$k]));
                if ($x !== '') {
                    $parts[] = $x;
                }
            }
        }
        if ($parts) {
            $lines[] = implode("\n", $parts);
        }
    }
    return implode("\n", $lines);
}

/** متن یه پیام: text، یا caption، یا محتوای پیام ریچ. */
function msgText(?array $m): string
{
    if (!is_array($m)) {
        return '';
    }
    $t = (string) ($m['text'] ?? $m['caption'] ?? '');
    if (trim($t) !== '') {
        return $t;
    }
    return isset($m['rich_message']['blocks']) ? trim(richBlocksPlain($m['rich_message']['blocks'])) : '';
}
