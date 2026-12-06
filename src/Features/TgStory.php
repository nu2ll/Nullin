<?php

final class TgStory
{
    private const PATTERN = '#^(?:https?://)?(?:www\.)?(?:t\.me|telegram\.me|telegram\.dog)/@?([A-Za-z][A-Za-z0-9_]{3,31})/s/(\d{1,10})/?(?:[?\#].*)?$#i';

    private static string $why = 'fail';

    public static function parse(string $url): ?array
    {
        if (preg_match(self::PATTERN, mbTrim($url), $m) !== 1) {
            return null;
        }
        return ['user' => $m[1], 'id' => (int) $m[2]];
    }

    public static function normalize(string $url): string
    {
        $p = self::parse($url);
        return $p === null ? $url : 'https://t.me/' . $p['user'] . '/s/' . $p['id'];
    }

    public static function session(): string
    {
        return trim((string) env('TG_USER_SESSION', ''));
    }

    public static function enabled(): bool
    {
        return self::session() !== ''
            && Downloader::apiId() > 0
            && Downloader::apiHash() !== ''
            && is_file(NULLINI_ROOT . '/bin/tgstory.py');
    }

    private static function notice(string $why): string
    {
        return match ($why) {
            'user', 'gone' => errc(Downloader::explain('http error 404')),
            'rate'         => errc(L('🐢 تلگرام گفت زیادی درخواست دادیم؛', '🐢 Telegram said we sent too many requests;') . "\n" . L('چند دقیقه دیگه امتحان کن.', 'try again in a few minutes.')),
            'timeout'      => errc(L('⌛️ تلگرام دیر جواب داد؛', '⌛️ Telegram took too long to respond;') . "\n" . L('یه‌کم دیگه دوباره امتحان کن.', 'please try again in a bit.')),
            'size'         => errc(L('📦 حجمش از سقف ', '📦 Its size is over the ') . Downloader::mb((float) Downloader::BOT_API_BYTES) . L(' بیشتره 😕', ' limit 😕')),
            default        => Downloader::genericError(),
        };
    }

    private static function fetch(array $p): ?array
    {
        self::$why = 'fail';
        if (!self::enabled()) {
            return null;
        }
        $dir = sys_get_temp_dir() . '/nullini-story-' . bin2hex(random_bytes(6));
        if (!@mkdir($dir, 0700, true) && !is_dir($dir)) {
            return null;
        }
        $job = [
            'session'  => self::session(),
            'api_id'   => Downloader::apiId(),
            'api_hash' => Downloader::apiHash(),
            'user'     => $p['user'],
            'id'       => $p['id'],
            'dir'      => $dir,
        ];
        $out = null;
        $res = Downloader::run(['python3', NULLINI_ROOT . '/bin/tgstory.py'], 90, static function (string $line) use (&$out): void {
            $j = json_decode($line, true);
            if (is_array($j) && array_key_exists('ok', $j)) {
                $out = $j;
            }
        }, ['NL_JOB' => json_encode($job, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        if (empty($out['ok']) || empty($out['file']) || !is_file((string) $out['file'])) {
            self::$why = (string) ($out['error'] ?? (in_array($res['code'], [124, 137], true) ? 'timeout' : 'fail'));
            logWarn('story', 'fetch failed (' . self::$why . ', exit ' . $res['code'] . '): ' . mb_substr(trim((string) $res['err']), -200));
            Downloader::rmrf($dir);
            return null;
        }
        if (filesize((string) $out['file']) > Downloader::BOT_API_BYTES) {
            self::$why = 'size';
            Downloader::rmrf($dir);
            return null;
        }
        $out['dir'] = $dir;
        return $out;
    }

    private static function caption(array $r, array $p): string
    {
        $bot  = App::botUsername();
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) ($r['caption'] ?? '')));
        $name = trim((string) ($r['name'] ?? ''));
        $d    = dirMark($text !== '' ? $text : $name);
        $icon = ($r['kind'] ?? '') === 'video' ? '🎬' : '🖼';
        $head = $text !== '' ? $d . $icon . ' <b>' . h(mb_substr($text, 0, 800)) . "</b>\n" : '';
        $head .= $d . '👤 ' . bidi(h($name !== '' ? $name : '@' . $p['user'])) . "\n";
        return $head . "\n" . $d . "📥 <a href=\"https://t.me/{$bot}\">@{$bot}</a>";
    }

    private static function send(int|string $chat, int|string|null $store, array $r, string $cap, int $replyTo): bool
    {
        if ($store === null) {
            logWarn('story', 'no storage chat to upload the file to');
            return false;
        }
        if (($r['kind'] ?? '') === 'video') {
            $fid = Downloader::videoFileId($store, (string) $r['file']);
            if ($fid === null) {
                return false;
            }
            $res = Rich::sendVideo($chat, capCard($cap), $fid, $replyTo ?: null);
            return !empty($res['ok']);
        }
        $fid = App::tg()->photoFileId($store, (string) file_get_contents((string) $r['file']));
        if ($fid === null) {
            return false;
        }
        $res = Rich::send($chat, capCard($cap), null, $replyTo ?: null, $fid, [], false);
        return !empty($res['ok']);
    }

    public static function deliver(array $msg, array $link, int $mid): void
    {
        $chat = $msg['chat']['id'];
        $uid  = (int) $msg['from']['id'];
        $p    = self::parse((string) $link['url']);
        if ($p === null) {
            Rich::editHtml($chat, $mid, self::notice('fail'), null, null, false);
            return;
        }
        Rich::editMsg($chat, $mid, boxOnly(L('⏳ دارم دریافتش می‌کنم...', '⏳ Fetching it...')));
        $r = self::fetch($p);
        if ($r === null) {
            Rich::editHtml($chat, $mid, self::notice(self::$why), null, null, false);
            return;
        }
        $ok = false;
        try {
            App::tg()->action($chat, $r['kind'] === 'video' ? 'upload_video' : 'upload_photo');
            $ok = self::send($chat, Fetch::imgStore($uid), $r, self::caption($r, $p), (int) $msg['message_id']);
        } catch (\Throwable $e) {
            logWarn('story', 'send failed: ' . $e->getMessage());
        } finally {
            Downloader::rmrf((string) $r['dir']);
        }
        if (!$ok) {
            Rich::editHtml($chat, $mid, self::notice('fail'), null, null, false);
            return;
        }
        Downloader::charge($uid);
        Users::hit('dl:story');
        App::tg()->call('deleteMessage', ['chat_id' => $chat, 'message_id' => $mid], 8);
    }

    public static function inline(array $link, string $imid, int|string|null $store, int $uid): void
    {
        $p = self::parse((string) $link['url']);
        if ($p === null || $store === null) {
            Rich::editInline($imid, self::notice('fail'), null, null, true, null, false);
            return;
        }
        Rich::editInline($imid, boxOnly(L('⏳ دارم دریافتش می‌کنم...', '⏳ Fetching it...')));
        $r = self::fetch($p);
        if ($r === null) {
            Rich::editInline($imid, self::notice(self::$why), null, null, true, null, false);
            return;
        }
        $ok = false;
        try {
            $ok = Downloader::slideshowInline($imid, $store, [[(string) $r['kind'], (string) $r['file']]], self::caption($r, $p));
        } catch (\Throwable $e) {
            logWarn('story', 'guest send failed: ' . $e->getMessage());
        } finally {
            Downloader::rmrf((string) $r['dir']);
        }
        if (!$ok) {
            Rich::editInline($imid, self::notice('fail'), null, null, true, null, false);
            return;
        }
        Downloader::charge($uid);
        Users::hit('dl:story:guest');
    }
}
