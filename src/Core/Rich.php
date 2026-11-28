<?php

final class Rich
{
    private static array $sent = [];

    public static function was(int $chatId, int $mid): bool
    {
        return isset(self::$sent[$chatId . ':' . $mid]);
    }

    public static function mark(int $chatId, int $mid): void
    {
        self::$sent[$chatId . ':' . $mid] = true;
    }

    public static function reply(array $msg, string $text): ?int
    {
        if (!in_array($msg['chat']['type'] ?? '', ['private', 'group', 'supergroup'], true) || trim($text) === '' || mb_strlen($text) > 30000) {
            return null;
        }
        $r = App::tg()->replyRich($msg, self::markdown($text));
        $id = empty($r['ok']) ? 0 : (int) ($r['result']['message_id'] ?? 0);
        if ($id > 0) {
            self::mark((int) $msg['chat']['id'], $id);
        }
        return $id > 0 ? $id : null;
    }

    public static function notice(array $msg, string $html): ?array
    {
        return self::sendHtml($msg['chat']['id'], $html, (int) $msg['message_id']);
    }

    public static function editInlineRich(string $inlineId, string $html): ?array
    {
        return App::tg()->call('editMessageText', ['inline_message_id' => $inlineId, 'rich_message' => self::payload($html, null, null)], 10);
    }

    public static function replyWithButton(array $msg, string $text, string $label = 'Nullin', string $data = 'noop', ?string $style = null): ?int
    {
        $btn = '<tg-button-row><tg-button type="callback_data"' . ($style !== null ? ' style="' . $style . '"' : '') . ' data="' . h($data) . '">' . h($label) . '</tg-button></tg-button-row>';
        $r   = App::tg()->replyRich($msg, self::markdown($text) . "\n\n" . $btn);
        $id  = empty($r['ok']) ? 0 : (int) ($r['result']['message_id'] ?? 0);
        if ($id > 0) {
            self::mark((int) $msg['chat']['id'], $id);
        }
        return $id > 0 ? $id : null;
    }

    public static function mdTable(array $head, array $rows): string
    {
        $l = ['| ' . implode(' | ', $head) . ' |', '|' . str_repeat(' --- |', count($head))];
        foreach ($rows as $r) {
            $l[] = '| ' . implode(' | ', $r) . ' |';
        }
        return implode("\n", $l);
    }

    private static function mdPayload(string $md, ?array $kb): array
    {
        $btn = self::buttonsHtml($kb);
        return ['markdown' => self::markdown($md) . ($btn !== '' ? "\n\n" . $btn : ''), 'is_rtl' => Lang::is('fa')];
    }

    public static function inlineContentMd(string $md, ?array $kb = null): array
    {
        return ['rich_message' => self::mdPayload($md, $kb)];
    }

    public static function editMdMsg(int|string $chatId, int $mid, string $md, ?array $kb = null): ?array
    {
        return App::tg()->call('editMessageText', ['chat_id' => $chatId, 'message_id' => $mid, 'rich_message' => self::mdPayload($md, $kb)], 10);
    }

    public static function editCbMd(array $cq, ?string $imid, string $md, ?array $kb = null): ?array
    {
        if ($imid !== null) {
            return self::editInlineMd($imid, $md, $kb);
        }
        return self::editMdMsg($cq['message']['chat']['id'], (int) $cq['message']['message_id'], $md, $kb);
    }

    public static function sendMd(int|string $chatId, string $md, ?array $kb = null, ?int $replyTo = null): ?array
    {
        $r = App::tg()->call('sendRichMessage', [
            'chat_id'          => $chatId,
            'rich_message'     => self::mdPayload($md, $kb),
            'reply_parameters' => $replyTo ? ['message_id' => $replyTo, 'allow_sending_without_reply' => true] : null,
        ], 10);
        if (!empty($r['ok']) && !empty($r['result']['message_id'])) {
            self::mark((int) ($r['result']['chat']['id'] ?? $chatId), (int) $r['result']['message_id']);
        }
        return $r;
    }

    public static function editInlineMd(string $inlineId, string $md, ?array $kb = null): ?array
    {
        return App::tg()->call('editMessageText', ['inline_message_id' => $inlineId, 'rich_message' => self::mdPayload($md, $kb)], 10);
    }

    public static function hasButtons(?array $kb): bool
    {
        foreach ((array) ($kb['inline_keyboard'] ?? []) as $row) {
            if (!empty($row)) {
                return true;
            }
        }
        return false;
    }

    public static function usable(?array $kb): bool
    {
        return self::hasButtons($kb) && self::supports($kb);
    }

    private static function notModified(?array $r): bool
    {
        return stripos((string) ($r['description'] ?? ''), 'not modified') !== false;
    }

    public static function supports(?array $kb): bool
    {
        foreach ((array) ($kb['inline_keyboard'] ?? []) as $row) {
            foreach ((array) $row as $b) {
                if (!isset($b['callback_data']) && !isset($b['url']) && !isset($b['switch_inline_query_current_chat']) && !isset($b['copy_text']['text'])) {
                    return false;
                }
            }
        }
        return true;
    }

    public static function buttonsHtml(?array $kb): string
    {
        $out   = '';
        $shown = false;
        foreach ((array) ($kb['inline_keyboard'] ?? []) as $row) {
            $r   = '';
            $src = false;
            $ctr = false;
            foreach ((array) $row as $b) {
                $src   = $src || !empty($b['src']);
                $ctr   = $ctr || !empty($b['ctr']);
                $style = isset($b['style']) ? ' style="' . h((string) $b['style']) . '"' : '';
                $label = h((string) ($b['text'] ?? ''));
                if (isset($b['callback_data'])) {
                    $r .= '<tg-button type="callback_data"' . $style . ' data="' . h((string) $b['callback_data']) . '">' . $label . '</tg-button>';
                } elseif (isset($b['url'])) {
                    $r .= '<tg-button type="url"' . $style . ' url="' . h((string) $b['url']) . '">' . $label . '</tg-button>';
                } elseif (isset($b['switch_inline_query_current_chat'])) {
                    $r .= '<tg-button type="switch_inline_query_current_chat"' . $style . ' query="' . h((string) $b['switch_inline_query_current_chat']) . '">' . $label . '</tg-button>';
                } elseif (isset($b['copy_text']['text'])) {
                    $r .= '<tg-button type="copy_text"' . $style . ' text="' . h((string) $b['copy_text']['text']) . '">' . $label . '</tg-button>';
                }
            }
            if ($r === '') {
                continue;
            }
            if ($src && !$shown) {
                $out  .= '<aside>' . h(AnswerButtons::sourcesLabel()) . '</aside>';
                $shown = true;
            }
            $out .= '<tg-button-row' . ($src || $ctr ? ' align="center"' : '') . '>' . $r . '</tg-button-row>';
        }
        return $out;
    }

    private static function payload(string $html, ?array $kb, ?string $img, ?bool $rtl = null): array
    {
        $rtl ??= Lang::is('fa');
        $body = '<p>' . str_replace("\n", '<br>', $html) . '</p>' . self::buttonsHtml($kb);
        if ($img !== null && preg_match('#^(?:https://|[A-Za-z0-9_-]{20,}$)#', $img)) {
            return ['html' => '<img src="tg://photo?id=thumb"/>' . $body] + ($rtl ? ['is_rtl' => true] : []) + ['media' => [['id' => 'thumb', 'media' => ['type' => 'photo', 'media' => $img]]]];
        }
        return ['html' => $body] + ($rtl ? ['is_rtl' => true] : []);
    }

    public static function editHtml(int|string $chatId, int $mid, string $html, ?array $kb = null, ?string $img = null, ?bool $rtl = null): bool
    {
        $r = App::tg()->call('editMessageText', ['chat_id' => $chatId, 'message_id' => $mid, 'rich_message' => self::payload($html, $kb, $img, $rtl)], 10);
        if (empty($r['ok']) && $img !== null && $img !== '' && stripos((string) ($r['description'] ?? ''), 'not modified') === false) {
            $r = App::tg()->call('editMessageText', ['chat_id' => $chatId, 'message_id' => $mid, 'rich_message' => self::payload($html, $kb, null, $rtl)], 10);
        }
        return !empty($r['ok']) || stripos((string) ($r['description'] ?? ''), 'not modified') !== false;
    }

    public static function editInline(string $inlineId, string $html, ?array $kb = null, ?string $img = null, bool $isHtml = true, ?array $preview = null, ?bool $rtl = null): ?array
    {
        $tg   = App::tg();
        $kb   = GameKit::tag($kb);
        $body = $isHtml ? $html : h($html);
        if (self::usable($kb)) {
            return $tg->call('editMessageText', ['inline_message_id' => $inlineId, 'rich_message' => self::payload($body, $kb, $img, $rtl)], 10);
        }
        $r = $tg->editInline($inlineId, $html, $kb, $isHtml, $preview);
        if (empty($r['ok']) && !self::notModified($r) && !self::hasButtons($kb)) {
            $r2 = $tg->call('editMessageText', ['inline_message_id' => $inlineId, 'rich_message' => self::payload($body, null, $img, $rtl)], 10);
            if (!empty($r2['ok'])) {
                return $r2;
            }
        }
        return $r;
    }

    public static function editInlinePhoto(string $inlineId, string $html, string $fileId, ?array $kb = null, ?bool $rtl = null): ?array
    {
        return App::tg()->call('editMessageText', ['inline_message_id' => $inlineId, 'rich_message' => self::payload($html, $kb, $fileId, $rtl)], 15);
    }

    public static function videoPayload(string $html, string $media, ?array $kb = null): array
    {
        return [
            'html'   => '<video src="tg://video?id=v"></video>' . ($html !== '' ? '<p>' . str_replace("\n", '<br>', $html) . '</p>' : '') . self::buttonsHtml($kb),
            'media'  => [['id' => 'v', 'media' => ['type' => 'video', 'media' => $media]]],
        ];
    }

    public static function editInlineVideo(string $inlineId, string $html, string $media, ?array $kb = null): ?array
    {
        return App::tg()->call('editMessageText', ['inline_message_id' => $inlineId, 'rich_message' => self::videoPayload($html, $media, $kb)], 15);
    }

    /** Guest/inline: replaces the message with a rich message whose HTML references media by file_id (e.g. a <tg-slideshow>). */
    public static function editInlineSlideshow(string $inlineId, string $html, array $media): ?array
    {
        return App::tg()->call('editMessageText', ['inline_message_id' => $inlineId, 'rich_message' => ['html' => $html, 'media' => $media] + (Lang::is('fa') ? ['is_rtl' => true] : [])], 30);
    }

    public static function editVideoMsg(int|string $chatId, int $mid, string $html, string $media, ?array $kb = null): ?array
    {
        return App::tg()->call('editMessageText', ['chat_id' => $chatId, 'message_id' => $mid, 'rich_message' => self::videoPayload($html, $media, $kb)], 15);
    }

    public static function sendVideo(int|string $chatId, string $html, string $media, ?int $replyTo = null, ?array $kb = null): ?array
    {
        return App::tg()->call('sendRichMessage', [
            'chat_id'          => $chatId,
            'rich_message'     => self::videoPayload($html, $media, $kb),
            'reply_parameters' => $replyTo ? ['message_id' => $replyTo, 'allow_sending_without_reply' => true] : null,
        ], 30);
    }

    public static function editMsg(int|string $chatId, int $mid, string $html, ?array $kb = null, ?string $img = null): ?array
    {
        $tg = App::tg();
        if (self::usable($kb)) {
            return $tg->call('editMessageText', ['chat_id' => $chatId, 'message_id' => $mid, 'rich_message' => self::payload($html, $kb, $img)], 10);
        }
        $r = $tg->editMessage($chatId, $mid, $html, $kb);
        if (empty($r['ok']) && !self::notModified($r) && !self::hasButtons($kb)) {
            $r2 = $tg->call('editMessageText', ['chat_id' => $chatId, 'message_id' => $mid, 'rich_message' => self::payload($html, null, $img)], 10);
            if (!empty($r2['ok'])) {
                return $r2;
            }
        }
        return $r;
    }

    public static function send(int|string $chatId, string $html, ?array $kb = null, ?int $replyTo = null, ?string $img = null, array $plain = [], ?bool $rtl = null): ?array
    {
        if (self::hasButtons($kb) && !self::supports($kb)) {
            return App::tg()->send($chatId, $html, ($replyTo ? ['reply_parameters' => ['message_id' => $replyTo, 'allow_sending_without_reply' => true]] : []) + ['reply_markup' => $kb] + $plain);
        }
        if (!self::hasButtons($kb) && $img === null) {
            return App::tg()->send($chatId, $html, ($replyTo ? ['reply_parameters' => ['message_id' => $replyTo, 'allow_sending_without_reply' => true]] : []) + $plain);
        }
        $r = self::sendHtml($chatId, $html, $replyTo, self::hasButtons($kb) ? $kb : null, $img, $rtl);
        if (!empty($r['ok']) && !empty($r['result']['message_id'])) {
            self::mark((int) ($r['result']['chat']['id'] ?? $chatId), (int) $r['result']['message_id']);
        }
        return $r;
    }

    public static function replyTo(array $msg, string $html, ?array $kb = null, ?string $img = null, array $plain = []): ?array
    {
        return self::send($msg['chat']['id'], $html, $kb, (int) $msg['message_id'], $img, $plain);
    }

    public static function inlineContent(string $html, ?array $kb = null, ?string $img = null): array
    {
        return ['rich_message' => self::payload($html, $kb, $img)];
    }

    public static function edit(int|string $chatId, int $mid, string $html, ?array $kb = null, ?string $img = null): void
    {
        self::editHtml($chatId, $mid, $html, $kb, $img);
    }

    public static function sendHtml(int|string $chatId, string $html, ?int $replyTo = null, ?array $kb = null, ?string $img = null, ?bool $rtl = null): ?array
    {
        return App::tg()->call('sendRichMessage', [
            'chat_id'          => $chatId,
            'rich_message'     => self::payload($html, $kb, $img, $rtl),
            'reply_parameters' => $replyTo ? ['message_id' => $replyTo, 'allow_sending_without_reply' => true] : null,
        ], 10);
    }

    public static function markdown(string $text): string
    {
        $parts = preg_split('/(```.*?```)/su', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return $text;
        }
        $out = '';
        foreach ($parts as $i => $part) {
            $out .= $i % 2 === 1 ? $part : self::prose($part);
        }
        return $out;
    }

    private static function prose(string $s): string
    {
        $bits = preg_split('/(\[[^\]\n]{1,100}\]\(https?:\/\/[^)\s]+\)|`[^`\n]{1,200}`)/u', $s, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($bits === false) {
            return $s;
        }
        $o = '';
        foreach ($bits as $i => $b) {
            $o .= $i % 2 === 1 ? $b : (preg_replace('/([\\\\<$])/u', '\\\\$1', $b) ?? $b);
        }
        return self::breaks($o);
    }

    private static function breaks(string $s): string
    {
        $lines = explode("\n", $s);
        $n     = count($lines);
        for ($i = 0; $i < $n - 1; $i++) {
            $cur  = rtrim($lines[$i]);
            $next = ltrim($lines[$i + 1]);
            if ($cur === '' || $next === '' || preg_match('/^\s*(?:#{1,6}\s|\||>)/u', $cur) === 1 || preg_match('/^(?:#{1,6}\s|\||>)/u', $next) === 1 || preg_match('/^(?:[-+*]|\d+[.)])\s/u', $next) === 1 || preg_match('/^(?:[-*_]\s*){3,}$/', $next) === 1) {
                continue;
            }
            $lines[$i] = $cur . '\\';
        }
        return implode("\n", $lines);
    }
}
