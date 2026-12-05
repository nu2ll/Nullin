<?php

final class ImageGen
{
    private static ?string $notice  = null;
    private static ?string $failMsg  = null;
    private static bool    $quotaOut = false;

    public static function failText(): string
    {
        if (self::$failMsg !== null) {
            return self::$failMsg;
        }
        if (self::$notice !== null) {
            return '😕 ' . h(mb_substr(self::$notice, 0, 400));
        }
        if (self::$quotaOut) {
            return L("😕 سهمیه‌ی ساخت عکس برای امروز تموم شده؛\nفردا دوباره امتحان کن.", "😕 The image quota for today is used up;\ntry again tomorrow.");
        }
        return L("😕 سرویس ساخت عکس الان جواب نمی‌ده؛\nچند دقیقه دیگه امتحان کن.", "😕 The image service isn't responding right now;\ntry again in a few minutes.");
    }

    public static function fileId(string $bytes): ?string
    {
        $chat = (string) App::cfg('storage_chat', '');
        $chat = $chat !== '' ? $chat : (string) (App::cfg('admins', [])[0] ?? '');
        return $chat === '' ? null : App::tg()->photoFileId($chat, $bytes);
    }

    private static function cloudflare(string $prompt, callable $tick): ?string
    {
        $account = trim((string) App::cfg('cloudflare_account_id', ''));
        $token   = trim((string) App::cfg('cloudflare_api_token', ''));
        if ($account === '' || $token === '') {
            return null;
        }
        $tick();
        $model = (string) App::cfg('cloudflare_image_model', '@cf/black-forest-labs/flux-1-schnell');
        $steps = max(1, min(8, (int) App::cfg('cloudflare_image_steps', 4)));
        $r = Http::postJson(
            "https://api.cloudflare.com/client/v4/accounts/{$account}/ai/run/{$model}",
            ['prompt' => mb_substr($prompt, 0, 2000), 'steps' => $steps],
            ['Authorization: Bearer ' . $token],
            90
        );
        $b64 = (string) ($r['data']['result']['image'] ?? '');
        if ($r['code'] === 200 && $b64 !== '') {
            $bytes = base64_decode($b64, true);
            if (is_string($bytes) && $bytes !== '' && @getimagesizefromstring($bytes) !== false) {
                return $bytes;
            }
        }
        $err  = (string) ($r['data']['errors'][0]['message'] ?? '');
        $ecode = (int) ($r['data']['errors'][0]['code'] ?? 0);
        logWarn('image', "cloudflare failed (HTTP {$r['code']}, code {$ecode}): " . mb_substr($err !== '' ? $err : (string) $r['raw'], 0, 160));
        if ($ecode === 3036) {
            self::$quotaOut = true;
        } elseif ($ecode === 3030) {
            self::$notice  = $err;
            self::$failMsg = L("😕 سرویس عکس به این درخواست گیر داد؛\nیه‌کم جمله‌ت رو عوض کن و دوباره بنویس.", "😕 The image service got stuck on this request;\nchange your wording a bit and try again.");
        }
        return null;
    }

    public static function generate(string $prompt, callable $tick): ?string
    {
        self::$notice   = null;
        self::$failMsg  = null;
        self::$quotaOut = false;
        return self::cloudflare($prompt, $tick);
    }

    private static function fail(array $msg, string $text, array $rec): void
    {
        AnswerButtons::sendFail($msg, $text, $rec + [
            'k' => 'img', 'u' => (int) ($msg['from']['id'] ?? 0), 'o' => (int) ($msg['message_id'] ?? 0),
        ]);
    }

    public static function retry(array $cq, array $rec): void
    {
        $tg     = App::tg();
        $m      = $cq['message'];
        $chatId = (int) $m['chat']['id'];
        $mid    = (int) $m['message_id'];
        $origId = (int) ($rec['o'] ?? 0) ?: $mid;
        $msg    = ['chat' => ['id' => $chatId, 'type' => (string) ($m['chat']['type'] ?? 'private')], 'message_id' => $origId];
        $live   = new LiveReply($msg, null, '', true, true);
        $live->adopt($mid, !empty($rec['rc']));
        $bytes = null;
        $sent  = false;
        try {
            $tg->action($chatId, 'upload_photo');
            $prompt  = (string) ($rec['p'] ?? '');
            $caption = $rec['c'] ?? null;
            if ($prompt === '') {
                $request = (string) ($rec['q'] ?? '');
                $prompt  = (string) AI::googleTranslate($request, 'English');
                if ($prompt === '') {
                    $plan    = AI::imagePrompt($request);
                    $prompt  = (string) ($plan['prompt'] ?? '');
                    $caption = $plan['caption'] ?? null;
                }
            }
            if ($prompt !== '') {
                $bytes = self::generate($prompt, static fn() => $tg->action($chatId, 'upload_photo'));
            }
            if ($bytes !== null) {
                $captions = [L('🎨 بفرما، اینم عکست!', '🎨 Here\'s your picture!'), L('🖼 اینم از این، امیدوارم خوشت بیاد!', '🖼 Here it is, hope you like it!'), L('✨ تازه از زیر قلمم دراومده!', '✨ Fresh off my brush!')];
                $sent     = $tg->sendPhotoBytes($chatId, $bytes, boxOnly(h($caption ?? $captions[array_rand($captions)])), $origId, true);
            }
        } finally {
            $live->stop();
            if ($sent) {
                $live->discard();
                Store::delete('aibtn', $chatId . ':' . $mid);
            } else {
                $text = $bytes !== null ? L('😕 عکس ساخته شد ولی ارسالش به مشکل خورد؛', '😕 The image was created but sending it failed;') . "\n" . L('دوباره امتحان کن.', 'try again.') : self::failText();
                AnswerButtons::failEdit($chatId, $mid, $text);
            }
        }
    }

    private static function status(array $msg): ?int
    {
        $r = Rich::replyTo($msg, boxOnly(Lang::is('en') ? LiveReply::DRAWING_EN : LiveReply::DRAWING));
        return isset($r['result']['message_id']) ? (int) $r['result']['message_id'] : null;
    }

    private static function clear(int|string $chatId, ?LiveReply $live, ?int $statusId): void
    {
        if ($live?->active()) {
            $live->discard();
        }
        if ($statusId !== null) {
            App::tg()->call('deleteMessage', ['chat_id' => $chatId, 'message_id' => $statusId], 8);
        }
    }

    public static function handle(array $msg, string $request): void
    {
        $tg       = App::tg();
        $chatId   = $msg['chat']['id'];
        $tg->action($chatId, 'upload_photo');
        Users::hit('image');
        $statusId = self::status($msg);

        $en = AI::googleTranslate($request, 'English');
        if ($en !== null) {
            self::draw($msg, $en, null, null, $statusId);
            return;
        }
        $plan = AI::imagePrompt($request);
        if ($plan === null) {
            self::clear($chatId, null, $statusId);
            self::fail($msg, L('😕 الان نتونستم درخواستت رو بفهمم؛', '😕 I couldn\'t understand your request just now;') . "\n" . L('یه‌کم دیگه دوباره بگو.', 'say it again in a bit.'), ['q' => $request]);
            return;
        }
        self::draw($msg, $plan['prompt'], $plan['caption'] ?? null, null, $statusId);
    }

    public static function draw(array $msg, string $prompt, ?string $caption = null, ?LiveReply $live = null, ?int $statusId = null): bool
    {
        $tg     = App::tg();
        $chatId = $msg['chat']['id'];
        $tg->action($chatId, 'upload_photo');
        if ($statusId === null && !$live?->active()) {
            $statusId = self::status($msg);
        }
        $bytes = self::generate($prompt, static fn() => $tg->action($chatId, 'upload_photo'));
        if ($bytes === null) {
            self::clear($chatId, $live, $statusId);
            self::fail($msg, self::failText(), ['p' => $prompt, 'c' => $caption, 'q' => $prompt]);
            return false;
        }
        $captions = [L('🎨 بفرما، اینم عکست!', '🎨 Here\'s your picture!'), L('🖼 اینم از این، امیدوارم خوشت بیاد!', '🖼 Here it is, hope you like it!'), L('✨ تازه از زیر قلمم دراومده!', '✨ Fresh off my brush!')];
        $cap      = boxOnly(h($caption ?? $captions[array_rand($captions)]));
        $sent = $tg->sendPhotoBytes($chatId, $bytes, $cap, $msg['message_id'] ?? null, true);
        self::clear($chatId, $live, $statusId);
        if (!$sent) {
            self::fail($msg, L('😕 عکس ساخته شد ولی ارسالش به مشکل خورد؛', '😕 The image was created but sending it failed;') . "\n" . L('دوباره امتحان کن.', 'try again.'), ['p' => $prompt, 'c' => $caption, 'q' => $prompt]);
            return false;
        }
        return true;
    }
}
