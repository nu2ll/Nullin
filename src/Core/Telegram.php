<?php

final class Telegram
{
    private string $base;
    private $ch = null;


    public function __construct(private string $token, private bool $premium = false, private bool $test = false)
    {
        $this->base = "https://api.telegram.org/bot{$token}/" . ($test ? 'test/' : '');
    }

    public function token(): string
    {
        return $this->token;
    }

    private function handle()
    {
        if ($this->ch === null) {
            $this->ch = curl_init();
            curl_setopt_array($this->ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_TCP_KEEPALIVE  => 1,
            ]);
        }
        return $this->ch;
    }

    public function call(string $method, array $params = [], int $timeout = 20): ?array
    {
        // Virtual inline id of a plain chat message ("c:<chat_id>:<message_id>", see GamesMenu::vid):
        // games started from /games are edited as normal chat messages.
        if (isset($params['inline_message_id']) && is_string($params['inline_message_id'])
            && preg_match('/^c:(-?\d+):(\d+)$/', $params['inline_message_id'], $vm) === 1) {
            unset($params['inline_message_id']);
            $params['chat_id']    = $vm[1];
            $params['message_id'] = (int) $vm[2];
        }
        $r      = $this->request($method, $params, $timeout);
        MessageHandler::tidySeen($method, $params, $r);
        if (!empty($r['ok']) && preg_match('/^send(Message|Photo|Video|Document|Audio|Voice|Animation|MediaGroup|VideoNote|Sticker|RichMessage|Dice)$/', $method)) {
            Http::$pulse = null;
        }
        return $r;
    }

    private function request(string $method, array $params, int $timeout): ?array
    {
        if ($this->premium && ($alt = Premium::apply($method, $params)) !== null) {
            $r = $this->exec($method, $alt, $timeout);
            if ($r === null || !empty($r['ok']) || !preg_match('/emoji|entit|icon|button/i', (string) ($r['description'] ?? ''))) {
                return $r;
            }
        }
        return $this->exec($method, $params, $timeout);
    }

    private function exec(string $method, array $params, int $timeout): ?array
    {
        foreach ($params as $k => $v) {
            if ($v === null) {
                unset($params[$k]);
            } elseif (is_array($v)) {
                $params[$k] = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            } elseif (is_bool($v)) {
                $params[$k] = $v ? 'true' : 'false';
            }
        }

        $tries = 0;
        while (true) {
            $ch = $this->handle();
            curl_setopt_array($ch, [
                CURLOPT_URL            => $this->base . $method,
                CURLOPT_POSTFIELDS     => $params,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_NOPROGRESS     => Http::$pulse === null,
                CURLOPT_PROGRESSFUNCTION => static function (): int {
                    Http::pulse();
                    return 0;
                },
            ]);
            $response = curl_exec($ch);

            if ($response === false) {
                logWarn('tg', "{$method}: network error: " . curl_error($ch));
                curl_close($ch);
                $this->ch = null;
                if (++$tries >= 10) {
                    return null;
                }
                usleep(400000);
                continue;
            }

            $data = json_decode((string) $response, true);
            if (!is_array($data)) {
                return null;
            }

            if (empty($data['ok'])) {
                $code = (int) ($data['error_code'] ?? 0);
                $desc = (string) ($data['description'] ?? '');

                if ($code === 429) {
                    if (++$tries >= 10) {
                        return $data;
                    }
                    $wait = (int) ($data['parameters']['retry_after'] ?? 1);
                    sleep(max(1, $wait));
                    continue;
                }
                if (stripos($desc, 'not modified') === false && stripos($desc, 'query is too old') === false && !($code === 409 && $method === 'getUpdates')) {
                    logWarn('tg', "{$method} {$code}: {$desc}");
                }
            }
            return $data;
        }
    }

    public function multi(string $method, array $list, int $timeout = 10): array
    {
        $mh = curl_multi_init();
        $hs = [];
        foreach ($list as $k => $params) {
            $ch = curl_init($this->base . $method);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => array_map(static fn($v) => is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (string) $v, $params),
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_CONNECTTIMEOUT => 6,
            ]);
            curl_multi_add_handle($mh, $ch);
            $hs[$k] = $ch;
        }
        do {
            $st = curl_multi_exec($mh, $running);
            if ($running) {
                curl_multi_select($mh, 0.5);
            }
        } while ($running && $st === CURLM_OK);
        $out = [];
        foreach ($hs as $k => $ch) {
            $data    = json_decode((string) curl_multi_getcontent($ch), true);
            $out[$k] = is_array($data) ? $data : null;
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }
        curl_multi_close($mh);
        return $out;
    }

    public function send(int|string $chatId, string $text, array $extra = []): ?array
    {
        return $this->call('sendMessage', $extra + [
            'chat_id'    => $chatId,
            'text'       => $text,
            'parse_mode' => 'HTML',
            'link_preview_options' => ['is_disabled' => true],
        ]);
    }

    public function replyRich(array $msg, string $markdown): ?array
    {
        return $this->call('sendRichMessage', [
            'chat_id'          => $msg['chat']['id'],
            'rich_message'     => ['markdown' => $markdown],
            'reply_parameters' => ['message_id' => $msg['message_id'], 'allow_sending_without_reply' => true],
        ]);
    }

    public function answer(array $cq, ?string $text = null, bool $alert = false): void
    {
        $this->call('answerCallbackQuery', [
            'callback_query_id' => $cq['id'],
            'text'              => $text !== null ? mb_substr($text, 0, 200) : null,
            'show_alert'        => $alert ? true : null,
        ]);
    }

    public function alert(array $cq, string $text): void
    {
        $this->answer($cq, $text, false);
    }

    public function action(int|string $chatId, string $action = 'typing'): void
    {
        Http::$pulse = ['tg' => $this, 'chat' => $chatId, 'action' => $action, 'at' => microtime(true)];
        $this->call('sendChatAction', ['chat_id' => $chatId, 'action' => $action], 8);
    }

    public function ping(int|string $chatId, string $action): void
    {
        $ch = curl_init($this->base . 'sendChatAction');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => ['chat_id' => $chatId, 'action' => $action],
            CURLOPT_TIMEOUT        => 4,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        curl_exec($ch);
        curl_close($ch);
    }

    public function react(int|string $chatId, int $messageId, string $emoji): void
    {
        $this->call('setMessageReaction', [
            'chat_id'    => $chatId,
            'message_id' => $messageId,
            'reaction'   => [['type' => 'emoji', 'emoji' => $emoji]],
        ], 8);
    }

    public function download(string $fileId): ?string
    {
        $info = $this->call('getFile', ['file_id' => $fileId]);
        $path = $info['result']['file_path'] ?? null;
        if (!$path) {
            return null;
        }
        $r = Http::request('GET', "https://api.telegram.org/file/bot{$this->token}/" . ($this->test ? 'test/' : '') . $path, ['timeout' => 40]);
        return $r['code'] === 200 ? $r['body'] : null;
    }

    public function photoFileId(int|string $chatId, string $bytes): ?string
    {
        $info = @getimagesizefromstring($bytes);
        $mime = $info['mime'] ?? 'image/jpeg';
        $ext  = $mime === 'image/png' ? 'png' : ($mime === 'image/webp' ? 'webp' : 'jpg');
        $tmp  = tempnam(sys_get_temp_dir(), 'nl_img_');
        if ($tmp === false || file_put_contents($tmp, $bytes) === false) {
            return null;
        }
        try {
            $r = $this->call('sendPhoto', [
                'chat_id'              => $chatId,
                'photo'                => new CURLFile($tmp, $mime, "nullini.{$ext}"),
                'disable_notification' => true,
            ], 90);
        } finally {
            @unlink($tmp);
        }
        if (empty($r['ok'])) {
            return null;
        }
        $sizes = $r['result']['photo'] ?? [];
        $id    = end($sizes)['file_id'] ?? null;
        if (isset($r['result']['message_id'])) {
            $this->call('deleteMessage', ['chat_id' => $chatId, 'message_id' => $r['result']['message_id']]);
        }
        return $id;
    }

    public function voiceFileId(int|string $chatId, string $file): ?string
    {
        $r = $this->call('sendVoice', [
            'chat_id'              => $chatId,
            'voice'                => new CURLFile($file, 'audio/ogg', 'voice.ogg'),
            'disable_notification' => true,
        ], 180);
        if (empty($r['ok'])) {
            return null;
        }
        $id = $r['result']['voice']['file_id'] ?? null;
        if (isset($r['result']['message_id'])) {
            $this->call('deleteMessage', ['chat_id' => $chatId, 'message_id' => $r['result']['message_id']]);
        }
        return $id;
    }

    private function sendPhotoBytesClassic(int|string $chatId, string $bytes, string $caption = '', ?int $replyTo = null, bool $ai = false): bool
    {
        $info = @getimagesizefromstring($bytes);
        $mime = $info['mime'] ?? 'image/jpeg';
        $ext  = $mime === 'image/png' ? 'png' : ($mime === 'image/webp' ? 'webp' : 'jpg');
        $tmp  = tempnam(sys_get_temp_dir(), 'nl_img_');
        if ($tmp === false || file_put_contents($tmp, $bytes) === false) {
            return false;
        }
        try {
            $r = $this->call('sendPhoto', [
                'chat_id'          => $chatId,
                'photo'            => new CURLFile($tmp, $mime, "nullini.{$ext}"),
                'caption'          => $caption !== '' ? $caption : null,
                'parse_mode'       => 'HTML',
                'reply_parameters' => $replyTo ? ['message_id' => $replyTo, 'allow_sending_without_reply' => true] : null,
            ], 90);
        } finally {
            @unlink($tmp);
        }
        if ($ai && !empty($r['ok'])) {
            AI::markMsg($chatId, $r['result']['message_id'] ?? 0);
        }
        return !empty($r['ok']);
    }

    private function sendPhotoCardClassic(int|string $chatId, string $bytes, string $caption, ?int $replyTo = null, ?array $markup = null): ?int
    {
        $info = @getimagesizefromstring($bytes);
        $mime = $info['mime'] ?? 'image/jpeg';
        $ext  = $mime === 'image/png' ? 'png' : ($mime === 'image/webp' ? 'webp' : 'jpg');
        $tmp  = tempnam(sys_get_temp_dir(), 'nl_img_');
        if ($tmp === false || file_put_contents($tmp, $bytes) === false) {
            return null;
        }
        try {
            $r = $this->call('sendPhoto', [
                'chat_id'          => $chatId,
                'photo'            => new CURLFile($tmp, $mime, "nullini.{$ext}"),
                'caption'          => $caption !== '' ? $caption : null,
                'parse_mode'       => 'HTML',
                'reply_markup'     => $markup,
                'reply_parameters' => $replyTo ? ['message_id' => $replyTo, 'allow_sending_without_reply' => true] : null,
            ], 90);
        } finally {
            @unlink($tmp);
        }
        return !empty($r['ok']) ? (int) ($r['result']['message_id'] ?? 0) : null;
    }

    /** عکس آپلودی به‌صورت ریچ‌مسیج (عکس + کپشن + دکمه تو یه حباب)؛ null یعنی نشد. */
    private function richPhotoUpload(int|string $chatId, string $bytes, string $html, ?int $replyTo, ?array $kb): ?array
    {
        $info = @getimagesizefromstring($bytes);
        $mime = $info['mime'] ?? 'image/jpeg';
        $ext  = $mime === 'image/png' ? 'png' : ($mime === 'image/webp' ? 'webp' : 'jpg');
        $tmp  = tempnam(sys_get_temp_dir(), 'nl_img_');
        if ($tmp === false || file_put_contents($tmp, $bytes) === false) {
            return null;
        }
        try {
            $r = $this->call('sendRichMessage', [
                'chat_id'          => $chatId,
                'rich_message'     => [
                    'html'   => '<img src="tg://photo?id=pic"/>' . ($html === '' ? '' : (str_starts_with($html, Rich::RAW) ? substr($html, strlen(Rich::RAW)) : '<p>' . str_replace("\n", '<br>', $html) . '</p>')) . Rich::buttonsHtml($kb),
                    'media'  => [['id' => 'pic', 'media' => ['type' => 'photo', 'media' => 'attach://picfile']]],
                ] + (Lang::is('fa') ? ['is_rtl' => true] : []),
                'picfile'          => new CURLFile($tmp, $mime, "nullini.{$ext}"),
                'reply_parameters' => $replyTo ? ['message_id' => $replyTo, 'allow_sending_without_reply' => true] : null,
            ], 90);
        } finally {
            @unlink($tmp);
        }
        if (empty($r['ok']) || empty($r['result']['message_id'])) {
            logWarn('rich', 'photo upload: ' . mb_substr((string) ($r['description'] ?? 'no response'), 0, 200));
            return null;
        }
        Rich::mark((int) ($r['result']['chat']['id'] ?? $chatId), (int) $r['result']['message_id']);
        return $r;
    }

    public function sendPhotoBytes(int|string $chatId, string $bytes, string $caption = '', ?int $replyTo = null, bool $ai = false): bool
    {
        $r = $this->richPhotoUpload($chatId, $bytes, $caption, $replyTo, null);
        if ($r === null) {
            return $this->sendPhotoBytesClassic($chatId, $bytes, (string) preg_replace('#</?(?:aside|blockquote)>#', '', str_replace(Rich::RAW, '', $caption)), $replyTo, $ai);
        }
        if ($ai) {
            AI::markMsg($chatId, $r['result']['message_id'] ?? 0);
        }
        return true;
    }

    public function sendPhotoCard(int|string $chatId, string $bytes, string $caption, ?int $replyTo = null, ?array $markup = null): ?int
    {
        if ($markup === null || Rich::usable($markup)) {
            $r = $this->richPhotoUpload($chatId, $bytes, $caption, $replyTo, $markup);
            if ($r !== null) {
                return (int) $r['result']['message_id'];
            }
        }
        return $this->sendPhotoCardClassic($chatId, $bytes, (string) preg_replace('#</?(?:aside|blockquote)>#', '', str_replace(Rich::RAW, '', $caption)), $replyTo, $markup);
    }

    /**
     * فایل (audio / voice_note / document) به‌صورت ریچ‌مسیج. $file مسیر فایل روی دیسک یا file_id.
     * $meta برای audio: title, performer, duration, thumb (مسیر فایل). null یعنی نشد (کال‌کننده بره سراغ مسیر قدیمی).
     */
    public function sendRichFile(int|string $chatId, string $type, string $file, string $html = '', ?int $replyTo = null, ?array $kb = null, array $meta = []): ?array
    {
        if (!in_array($type, ['audio', 'voice_note', 'document'], true)) {
            return null;
        }
        $upload = is_file($file);
        $m      = ['type' => $type, 'media' => $upload ? 'attach://mfile' : $file];
        $params = ['chat_id' => $chatId, 'reply_parameters' => $replyTo ? ['message_id' => $replyTo, 'allow_sending_without_reply' => true] : null];
        if ($upload) {
            $name = basename($file);
            if ($type === 'document' && !empty($meta['name'])) {
                $name = (string) $meta['name'];
            }
            $mime = $type === 'audio' ? 'audio/mpeg' : ($type === 'voice_note' ? 'audio/ogg' : 'application/octet-stream');
            $params['mfile'] = new CURLFile($file, $mime, $name);
        }
        if ($type === 'audio') {
            foreach (['title', 'performer', 'duration'] as $k) {
                if (!empty($meta[$k])) {
                    $m[$k] = $meta[$k];
                }
            }
            if ($upload && !empty($meta['thumb']) && is_file((string) $meta['thumb'])) {
                $m['thumbnail']  = 'attach://tfile';
                $params['tfile'] = new CURLFile((string) $meta['thumb'], 'image/jpeg', 'cover.jpg');
            }
        }
        $tag  = $type === 'document'
            ? '<tg-document src="tg://document?id=m"></tg-document>'
            : '<audio src="tg://audio?id=m"></audio>';
        $body = $html === '' ? $tag : (str_starts_with($html, Rich::RAW)
            ? $tag . substr($html, strlen(Rich::RAW))
            : '<figure>' . $tag . '<figcaption>' . $html . '</figcaption></figure>');
        $params['rich_message'] = [
            'html'  => $body . Rich::buttonsHtml($kb),
            'media' => [['id' => 'm', 'media' => $m]],
        ] + (Lang::is('fa') ? ['is_rtl' => true] : []);
        $r = $this->call('sendRichMessage', $params, 300);
        if (empty($r['ok']) || empty($r['result']['message_id'])) {
            logWarn('rich', "{$type} upload: " . mb_substr((string) ($r['description'] ?? 'no response'), 0, 200));
            return null;
        }
        Rich::mark((int) ($r['result']['chat']['id'] ?? $chatId), (int) $r['result']['message_id']);
        return $r;
    }

    /** file_idهای صوت/سند داخل پیام ریچِ برگشتی، به ترتیب بلوک‌ها. */
    public static function richFileIds(?array $r): array
    {
        $out  = [];
        $walk = static function ($blocks) use (&$walk, &$out): void {
            foreach ((array) $blocks as $b) {
                if (!is_array($b)) {
                    continue;
                }
                foreach (['audio', 'voice', 'document'] as $k) {
                    if (isset($b[$k]['file_id'])) {
                        $out[] = (string) $b[$k]['file_id'];
                    }
                }
                if (isset($b['blocks'])) {
                    $walk($b['blocks']);
                }
            }
        };
        $walk($r['result']['rich_message']['blocks'] ?? []);
        return $out;
    }

    /**
     * آلبوم آهنگ تو یه ریچ‌مسیج. هر آیتم: file (مسیر) یا id (file_id) + title/performer/duration/thumb.
     * خروجی: لیست file_id به ترتیب آیتم‌ها (ممکنه کوتاه‌تر باشه اگه تلگرام file_id نداد)؛ null یعنی ارسال نشد.
     */
    public function sendRichAudios(int|string $chatId, array $tracks, ?int $replyTo = null): ?array
    {
        if (count($tracks) < 1 || count($tracks) > 50) {
            return null;
        }
        $params = ['chat_id' => $chatId, 'reply_parameters' => $replyTo ? ['message_id' => $replyTo, 'allow_sending_without_reply' => true] : null];
        $html   = '';
        $media  = [];
        foreach (array_values($tracks) as $k => $t) {
            $m = ['type' => 'audio', 'media' => $t['file'] !== null ? "attach://m{$k}" : (string) $t['id']];
            if ($t['file'] !== null) {
                $params["m{$k}"] = new CURLFile((string) $t['file'], 'audio/mpeg', preg_replace('/[^\w\- ]+/u', '', (string) ($t['name'] ?? 'track')) . '.mp3');
                foreach (['title', 'performer', 'duration'] as $f) {
                    if (!empty($t[$f])) {
                        $m[$f] = $t[$f];
                    }
                }
                if (!empty($t['thumb']) && is_file((string) $t['thumb'])) {
                    $m['thumbnail']   = "attach://c{$k}";
                    $params["c{$k}"] = new CURLFile((string) $t['thumb'], 'image/jpeg', 'cover.jpg');
                }
            }
            $html   .= "<audio src=\"tg://audio?id=a{$k}\"></audio>";
            $media[] = ['id' => "a{$k}", 'media' => $m];
        }
        $params['rich_message'] = ['html' => $html, 'media' => $media] + (Lang::is('fa') ? ['is_rtl' => true] : []);
        $r = $this->call('sendRichMessage', $params, 300);
        if (empty($r['ok']) || empty($r['result']['message_id'])) {
            logWarn('rich', 'audio album: ' . mb_substr((string) ($r['description'] ?? 'no response'), 0, 200));
            return null;
        }
        Rich::mark((int) ($r['result']['chat']['id'] ?? $chatId), (int) $r['result']['message_id']);
        return self::richFileIds($r);
    }

    // Rich Message (Bot API 10.3): عکس + نقل‌قول تو در تو + دکمه‌های داخل پیام، همه تو یه حباب
    public function sendRichCard(int|string $chatId, string $bytes, string $html, ?int $replyTo = null): ?int
    {
        $tmp = tempnam(sys_get_temp_dir(), 'nl_rich_');
        if ($tmp === false || file_put_contents($tmp, $bytes) === false) {
            return null;
        }
        try {
            $r = $this->call('sendRichMessage', [
                'chat_id'          => $chatId,
                'rich_message'     => [
                    'html'   => $html,
                    'is_rtl' => Lang::is('fa'),
                    'media'  => [['id' => 'card', 'media' => ['type' => 'photo', 'media' => 'attach://cardfile']]],
                ],
                'cardfile'         => new CURLFile($tmp, 'image/png', 'card.png'),
                'reply_parameters' => $replyTo ? ['message_id' => $replyTo, 'allow_sending_without_reply' => true] : null,
            ], 90);
        } finally {
            @unlink($tmp);
        }
        if (empty($r['ok'])) {
            logWarn('rich', mb_substr((string) ($r['description'] ?? 'no response'), 0, 200));
            return null;
        }
        return (int) ($r['result']['message_id'] ?? 0);
    }

    public function sendAnimationBytes(int|string $chatId, string $bytes, string $caption = '', ?int $replyTo = null): bool
    {
        $tmp = tempnam(sys_get_temp_dir(), 'nl_gif_');
        if ($tmp === false || file_put_contents($tmp, $bytes) === false) {
            return false;
        }
        $mp4 = substr($bytes, 4, 4) === 'ftyp';
        try {
            $r = $this->call('sendAnimation', [
                'chat_id'          => $chatId,
                'animation'        => $mp4 ? new CURLFile($tmp, 'video/mp4', 'nullini.mp4') : new CURLFile($tmp, 'image/gif', 'nullini.gif'),
                'caption'          => $caption !== '' ? $caption : null,
                'parse_mode'       => 'HTML',
                'reply_parameters' => $replyTo ? ['message_id' => $replyTo, 'allow_sending_without_reply' => true] : null,
            ], 90);
        } finally {
            @unlink($tmp);
        }
        return !empty($r['ok']);
    }
}
