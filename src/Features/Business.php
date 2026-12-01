<?php

final class Business
{
    private const HISTORY = 6;
    private const TYPING_CPS = 18;
    private const TYPING_MIN = 1.2;
    private const TYPING_MAX = 9.0;
    private const TYPING_REFRESH = 4.0;
    private const OWNER_MIN_PAUSE = 1;
    private const CHAT_URL = 'https://api.groq.com/openai/v1/chat/completions';
    private const STT_URL = 'https://api.groq.com/openai/v1/audio/transcriptions';
    private const WHISPER = 'whisper-large-v3-turbo';
    private const RETRY = [0, 401, 402, 403, 408, 429, 500, 502, 503, 504];
    private const VISION = 'qwen/qwen3.8-27b';
    private const KNOWN = [
        'text', 'animation', 'audio', 'document', 'live_photo', 'paid_media', 'photo', 'sticker', 'story', 'video', 'video_note', 'voice',
        'rich_message', 'widget', 'checklist', 'contact', 'dice', 'game', 'poll', 'venue', 'location', 'invoice', 'web_app_data',
        'giveaway', 'giveaway_created', 'giveaway_winners', 'giveaway_completed', 'gift', 'unique_gift', 'gift_upgrade_sent',
        'message_auto_delete_timer_changed', 'pinned_message', 'successful_payment', 'refunded_payment', 'users_shared', 'chat_shared',
        'connected_website', 'write_access_allowed', 'passport_data', 'proximity_alert_triggered', 'chat_background_set',
        'checklist_tasks_done', 'checklist_tasks_added', 'direct_message_price_changed', 'paid_message_price_changed', 'paid_messages_waived',
        'poll_option_added', 'poll_option_deleted', 'managed_bot_created', 'ton_wallet_transfer',
    ];

    private static function modes(): array
    {
        $m = ['instant' => [L('⚡ فوری', '⚡ Instant'), 0]];
        for ($i = 5; $i <= 60; $i += 5) {
            $m[(string) $i] = [$i === 60 ? L('⏱ ۱ ساعت', '⏱ 1 hour') : L('⏱ ' . fa((string) $i) . ' دقیقه', '⏱ ' . $i . ' min'), $i];
        }
        $m['forever'] = [L('♾ دائمی', '♾ Forever'), null];
        return $m;
    }

    public static function cfg(int $uid): array
    {
        $c   = Store::get('biz_cfg', (string) $uid);
        $cfg = array_merge(['on' => true, 'keys' => [], 'prompt' => '', 'model' => '', 'pause' => '20', 'del' => false, 'edit' => false, 'vo' => false, 'think' => 'auto', 'hrs' => false, 'hf' => 0, 'ht' => 10], is_array($c) ? $c : []);
        $cfg['keys'] = self::keyList($cfg);
        return $cfg;
    }

    private static function keyList(array $c): array
    {
        $keys = array_merge((array) ($c['keys'] ?? []), [(string) ($c['key'] ?? '')]);
        return array_values(array_unique(array_filter(array_map('trim', $keys), static fn($k) => $k !== '')));
    }

    private static function rotate(array $keys): array
    {
        if (count($keys) < 2) {
            return $keys;
        }
        $s = random_int(0, count($keys) - 1);
        return array_merge(array_slice($keys, $s), array_slice($keys, 0, $s));
    }

    private static function save(int $uid, array $patch): void
    {
        Store::update('biz_cfg', (string) $uid, static fn($c) => array_merge(is_array($c) ? $c : [], $patch));
    }

    public static function clear(int $uid): void
    {
        Store::delete('biz_wait', (string) $uid);
    }

    public static function onConnection(array $c): void
    {
        $id  = (string) ($c['id'] ?? '');
        $uid = (int) ($c['user']['id'] ?? 0);
        if ($id === '' || !$uid) {
            return;
        }
        $first = Store::get('biz_conn', $id) === null;
        $on    = !empty($c['is_enabled']);
        Store::set('biz_conn', $id, [
            'owner' => $uid,
            'chat'  => (int) ($c['user_chat_id'] ?? $uid),
            'on'    => $on,
            'user'  => array_intersect_key((array) $c['user'], array_flip(['id', 'first_name', 'last_name', 'username'])),
        ]);
        if ($on && $first && Switches::on('business')) {
            Lang::set(Lang::forUser((array) $c['user']));
            Rich::sendHtml((int) ($c['user_chat_id'] ?? $uid), L("🎉 به اکانتت وصل شدم!\nبرای شروع، کلید گروکت رو ثبت کن.", "🎉 I’m connected to your account!\nTo get started, add your Groq key."), null, ikb([[btn(L('⚙️ پنل منشی', '⚙️ Assistant panel'), 'bz:menu', 'success')]]));
        }
    }

    private static function owner(string $id): ?array
    {
        $c = Store::get('biz_conn', $id);
        if (is_array($c)) {
            return $c;
        }
        $r = App::tg()->call('getBusinessConnection', ['business_connection_id' => $id], 8);
        $u = $r['result'] ?? null;
        if (empty($r['ok']) || !is_array($u) || empty($u['user']['id'])) {
            return null;
        }
        $c = [
            'owner' => (int) $u['user']['id'],
            'chat'  => (int) ($u['user_chat_id'] ?? $u['user']['id']),
            'on'    => !empty($u['is_enabled']),
            'user'  => array_intersect_key($u['user'], array_flip(['id', 'first_name', 'last_name', 'username'])),
        ];
        Store::set('biz_conn', $id, $c);
        return $c;
    }

    private static function kind(array $m): ?string
    {
        return match (true) {
            isset($m['animation'])                 => L('🎞 گیف', '🎞 GIF'),
            isset($m['video_note'])                => L('⭕ ویدیو مسیج', '⭕ Video message'),
            isset($m['video'])                     => L('🎬 ویدیو', '🎬 Video'),
            isset($m['voice'])                     => L('🎤 پیام صوتی', '🎤 Voice message'),
            isset($m['audio'])                     => L('🎵 آهنگ', '🎵 Song'),
            isset($m['photo'])                     => L('🖼 عکس', '🖼 Photo'),
            isset($m['sticker'])                   => L('🏷 استیکر', '🏷 Sticker'),
            isset($m['document'])                  => L('📎 فایل', '📎 File'),
            isset($m['paid_media'])                => L('⭐ مدیای پولی', '⭐ Paid media'),
            isset($m['story'])                     => L('📖 استوری', '📖 Story'),
            isset($m['contact'])                   => L('👤 مخاطب', '👤 Contact'),
            isset($m['venue'])                     => L('📍 مکان', '📍 Venue'),
            isset($m['location'])                  => L('🗺 موقعیت', '🗺 Location'),
            isset($m['poll'])                      => L('📊 نظرسنجی', '📊 Poll'),
            isset($m['checklist'])                 => L('☑️ چک‌لیست', '☑️ Checklist'),
            isset($m['dice'])                      => L('🎲 تاس', '🎲 Dice'),
            isset($m['game'])                      => L('🎮 بازی', '🎮 Game'),
            isset($m['invoice'])                   => L('🧾 فاکتور', '🧾 Invoice'),
            isset($m['giveaway']), isset($m['giveaway_winners']) => L('🎁 قرعه‌کشی', '🎁 Giveaway'),
            isset($m['gift']), isset($m['unique_gift']) => L('🎁 هدیه', '🎁 Gift'),
            isset($m['web_app_data'])              => L('🧩 وب‌اپ', '🧩 Web app'),
            default                                => null,
        };
    }

    private static function detail(array $m): string
    {
        $c = '';
        if (isset($m['sticker'])) {
            $c = (string) ($m['sticker']['emoji'] ?? '');
        } elseif (isset($m['dice'])) {
            $c = ($m['dice']['emoji'] ?? '') . ' ' . ($m['dice']['value'] ?? '');
        } elseif (isset($m['contact'])) {
            $c = trim(($m['contact']['first_name'] ?? '') . ' ' . ($m['contact']['last_name'] ?? '')) . ' ' . ($m['contact']['phone_number'] ?? '');
        } elseif (isset($m['venue'])) {
            $c = trim(($m['venue']['title'] ?? '') . ' - ' . ($m['venue']['address'] ?? ''), ' -');
        } elseif (isset($m['location'])) {
            $c = ($m['location']['latitude'] ?? '') . ', ' . ($m['location']['longitude'] ?? '');
        } elseif (isset($m['poll'])) {
            $opts = array_map(static fn($o) => (string) ($o['text'] ?? ''), (array) ($m['poll']['options'] ?? []));
            $c    = (string) ($m['poll']['question'] ?? '') . ($opts ? ' [' . implode(' | ', $opts) . ']' : '');
        } elseif (isset($m['checklist'])) {
            $tasks = array_map(static fn($t) => (string) ($t['text'] ?? ''), (array) ($m['checklist']['tasks'] ?? []));
            $c     = (string) ($m['checklist']['title'] ?? '') . ($tasks ? ' [' . implode(' | ', $tasks) . ']' : '');
        } elseif (isset($m['game'])) {
            $c = (string) ($m['game']['title'] ?? '');
        } elseif (isset($m['invoice'])) {
            $c = (string) ($m['invoice']['title'] ?? '');
        } elseif (isset($m['document']) && !empty($m['document']['file_name'])) {
            $c = (string) $m['document']['file_name'];
        } elseif (isset($m['audio'])) {
            $c = trim(($m['audio']['performer'] ?? '') . ' - ' . ($m['audio']['title'] ?? ''), ' -');
        }
        return trim($c);
    }

    private static function digest(array $m): string
    {
        $text   = trim((string) ($m['text'] ?? $m['caption'] ?? ''));
        $kind   = self::kind($m);
        if ($kind === null) {
            return $text;
        }
        $detail = self::detail($m);
        $parts  = array_filter([$detail, $text], static fn($x) => $x !== '');
        return trim($kind . ($parts ? ': ' . implode(' — ', $parts) : ''));
    }

    private static function mediaRef(array $m): ?array
    {
        foreach ([
            'animation'  => 'sendAnimation',
            'sticker'    => 'sendSticker',
            'video_note' => 'sendVideoNote',
            'video'      => 'sendVideo',
            'voice'      => 'sendVoice',
            'audio'      => 'sendAudio',
            'document'   => 'sendDocument',
        ] as $field => $method) {
            if (!empty($m[$field]['file_id'])) {
                return ['method' => $method, 'field' => $field, 'id' => (string) $m[$field]['file_id']];
            }
        }
        if (!empty($m['contact']['phone_number'])) {
            $c = $m['contact'];
            return ['method' => 'sendContact', 'params' => array_filter([
                'phone_number' => (string) $c['phone_number'],
                'first_name'   => (string) ($c['first_name'] ?? '') !== '' ? (string) $c['first_name'] : 'Contact',
                'last_name'    => $c['last_name'] ?? null,
                'vcard'        => $c['vcard'] ?? null,
            ], static fn($v) => $v !== null && $v !== '')];
        }
        if (isset($m['venue']['location']['latitude'])) {
            $v = $m['venue'];
            return ['method' => 'sendVenue', 'params' => array_filter([
                'latitude'  => $v['location']['latitude'],
                'longitude' => $v['location']['longitude'],
                'title'     => (string) ($v['title'] ?? '') !== '' ? (string) $v['title'] : 'Venue',
                'address'   => (string) ($v['address'] ?? '') !== '' ? (string) $v['address'] : '-',
            ], static fn($x) => $x !== null && $x !== '')];
        }
        if (isset($m['location']['latitude'], $m['location']['longitude'])) {
            return ['method' => 'sendLocation', 'params' => [
                'latitude'  => $m['location']['latitude'],
                'longitude' => $m['location']['longitude'],
            ]];
        }
        if (!empty($m['photo']) && is_array($m['photo'])) {
            $last = end($m['photo']);
            if (!empty($last['file_id'])) {
                return ['method' => 'sendPhoto', 'field' => 'photo', 'id' => (string) $last['file_id']];
            }
        }
        return null;
    }

    private static function who(string $name, int $uid, string $un): string
    {
        $rlm = Lang::is('en') ? '' : "\u{200F}";
        return $rlm . L('👤 نام: ', '👤 Name: ') . "<a href=\"tg://user?id={$uid}\">" . bidi(h($name)) . "</a>\n"
            . $rlm . L('🆔 آیدی: ', '🆔 ID: ') . "<code>{$uid}</code>\n"
            . $rlm . L('🔗 یوزرنیم: ', '🔗 Username: ') . ($un !== '' ? bidi('@' . h($un)) : L('ندارد', 'none'));
    }

    private static function note(string $cid, array $msg): void
    {
        $prevLang = Lang::get();
        if (($oc = self::owner($cid)) !== null) {
            Lang::set(Lang::forUser(['id' => (int) $oc['owner']]));
        }
        $d = self::digest($msg);
        Lang::set($prevLang);
        if ($d === '') {
            return;
        }
        $row = [
            'text' => mb_substr($d, 0, 1500),
            'name' => userName((array) ($msg['from'] ?? [])),
            'uid'  => (int) ($msg['from']['id'] ?? 0),
            'un'   => (string) ($msg['from']['username'] ?? ''),
        ];
        if (($ref = self::mediaRef($msg)) !== null) {
            $row['media'] = $ref;
            $row['cap']   = mb_substr(trim((string) ($msg['caption'] ?? '')), 0, 500);
        }
        Store::set('biz_msgs', $cid . '_' . $msg['chat']['id'] . '_' . $msg['message_id'], $row);
    }

    private static function isOnce(array $m): bool
    {
        return array_intersect_key($m, array_flip(self::KNOWN)) === [];
    }

    private static function onceKey(string $cid, array $m): string
    {
        return $cid . '_' . ($m['chat']['id'] ?? 0) . '_' . ($m['message_id'] ?? 0);
    }

    private static function grab(string $cid, array $conn, array $src): bool
    {
        $ref = self::mediaRef($src);
        if ($ref === null || !in_array($ref['field'] ?? '', ['photo', 'video', 'voice', 'video_note'], true)) {
            return false;
        }
        $key = self::onceKey($cid, $src);
        if (Store::get('biz_vo', $key) === 'd') {
            return false;
        }
        $prevLang = Lang::get();
        Lang::set(Lang::forUser(['id' => (int) $conn['owner']]));
        $f    = (array) ($src['from'] ?? $src['chat'] ?? []);
        $head = L('🔥 <b>مدیای زمان‌دار</b>', '🔥 <b>Self-destructing media</b>') . "\n\n" . self::who(userName($f), (int) ($f['id'] ?? 0), (string) ($f['username'] ?? ''));
        Lang::set($prevLang);

        $chat    = (int) $conn['chat'];
        $cap     = mb_substr(trim((string) ($src['caption'] ?? '')), 0, 500);
        $capable = $ref['field'] !== 'video_note';
        $caption = $head . ($cap !== '' ? "\n<blockquote>" . h($cap) . '</blockquote>' : '');
        if (!$capable) {
            Rich::send($chat, $head);
        }
        $params = ['chat_id' => $chat, $ref['field'] => $ref['id']];
        if ($capable) {
            $params += ['caption' => $caption, 'parse_mode' => 'HTML'];
        }
        $r = App::tg()->call($ref['method'], $params, 20);
        if (empty($r['ok'])) {
            Rich::send($chat, $head);
            return false;
        }
        Store::set('biz_vo', $key, 'd');
        return true;
    }

    private static function once(string $cid, array $conn, array $msg): void
    {
        $key = self::onceKey($cid, $msg);
        if (Store::get('biz_vo', $key) !== null) {
            return;
        }
        Store::set('biz_vo', $key, 'p');
        $tg = App::tg();
        $r  = $tg->call('sendMessage', [
            'business_connection_id' => $cid,
            'chat_id'                => $msg['chat']['id'],
            'text'                   => '/Nullin',
            'reply_parameters'       => ['message_id' => $msg['message_id'], 'allow_sending_without_reply' => true],
        ], 10);
        $sent = $r['result'] ?? null;
        if (empty($r['ok']) || !is_array($sent)) {
            return;
        }
        if (is_array($sent['reply_to_message'] ?? null)) {
            self::grab($cid, $conn, $sent['reply_to_message'] + ['chat' => $msg['chat']]);
        }
        if (!empty($sent['message_id'])) {
            $tg->call('deleteBusinessMessages', ['business_connection_id' => $cid, 'message_ids' => [(int) $sent['message_id']]], 8);
        }
    }

    private static function pause(int $owner, int $chat, string $reason): void
    {
        Store::set('biz_pause', "{$owner}_{$chat}", ['at' => time(), 'reason' => $reason]);
    }

    private static function paused(int $owner, int $chat, string $mode): bool
    {
        $r = Store::get('biz_pause', "{$owner}_{$chat}");
        if (!is_array($r)) {
            return false;
        }
        $modes = self::modes();
        $min   = isset($modes[$mode]) ? $modes[$mode][1] : 30;
        if ($min === 0 && ($r['reason'] ?? '') === 'owner') {
            $min = self::OWNER_MIN_PAUSE;
        }
        if ($min === 0) {
            return false;
        }
        if ($min === null) {
            return true;
        }
        return time() - (int) ($r['at'] ?? 0) < $min * 60;
    }

    private static function bio(int $id): string
    {
        $v = (static function () use ($id) {
            $r = App::tg()->call('getChat', ['chat_id' => $id], 8);
            return !empty($r['ok']) ? (string) ($r['result']['bio'] ?? '') : null;
        })();
        return is_string($v) ? $v : '';
    }

    private static function person(string $label, array $u, string $bio): string
    {
        return implode(' | ', [
            "{$label}:",
            'Name: ' . userName($u),
            !empty($u['username']) ? 'Username: @' . $u['username'] : 'Username: none',
            'Numeric ID: ' . (int) ($u['id'] ?? 0),
            'Bio: ' . ($bio !== '' ? $bio : 'not available'),
        ]);
    }

    private static function typing(string $cid, int $chat, string $reply): void
    {
        $d = mb_strlen($reply) / self::TYPING_CPS + mt_rand(-40, 60) / 100;
        $d = max(self::TYPING_MIN, min(self::TYPING_MAX, $d));
        while ($d > 0) {
            $r = App::tg()->call('sendChatAction', ['chat_id' => $chat, 'action' => 'typing', 'business_connection_id' => $cid], 5);
            if (empty($r['ok'])) {
                break;
            }
            $s = min(self::TYPING_REFRESH, $d);
            usleep((int) ($s * 1000000));
            $d -= $s;
        }
    }

    public static function onMessage(array $msg): void
    {
        $cid = (string) ($msg['business_connection_id'] ?? '');
        if ($cid === '' || !Switches::on('business') || !empty($msg['from']['is_bot'])) {
            return;
        }
        $conn = self::owner($cid);
        if ($conn === null || empty($conn['on'])) {
            return;
        }
        $owner  = (int) $conn['owner'];
        $chat   = (int) $msg['chat']['id'];
        $fromId = (int) ($msg['from']['id'] ?? 0);
        $cfg    = self::cfg($owner);

        if ($fromId === $owner) {
            $txt = mb_strtolower(trim((string) ($msg['text'] ?? '')));
            if ($txt === '/nullin' && isset($msg['sender_business_bot'])) {
                return;
            }
            self::pause($owner, $chat, 'owner');
            if ($cfg['vo'] && $txt === '/nullin' && is_array($msg['reply_to_message'] ?? null)) {
                $src = $msg['reply_to_message'] + ['chat' => $msg['chat']];
                if (Store::get('biz_vo', self::onceKey($cid, $src)) === 'p') {
                    self::grab($cid, $conn, $src);
                }
                App::tg()->call('deleteBusinessMessages', ['business_connection_id' => $cid, 'message_ids' => [(int) $msg['message_id']]], 8);
            }
            return;
        }
        if ($cfg['del'] || $cfg['edit']) {
            self::note($cid, $msg);
        }
        if ($cfg['vo'] && self::isOnce($msg)) {
            self::once($cid, $conn, $msg);
        }
        if (!$cfg['on'] || (!isset($msg['text']) && !Assistant::hasMedia($msg))) {
            return;
        }
        if (!self::inHours($cfg)) {
            return;
        }
        if (self::paused($owner, $chat, (string) $cfg['pause'])) {
            return;
        }

        if (!$cfg['keys']) {
            return;
        }

        $tg = App::tg();
        $tg->call('readBusinessMessage', ['business_connection_id' => $cid, 'chat_id' => $chat, 'message_id' => $msg['message_id']], 8);
        $tg->call('sendChatAction', ['chat_id' => $chat, 'action' => 'typing', 'business_connection_id' => $cid], 5);

        $system = ($cfg['prompt'] !== '' ? $cfg['prompt'] . "\n\n" : '')
            . "[Background info — for context only, don’t repeat it directly]\n"
            . self::person('Account owner info', (array) ($conn['user'] ?? ['id' => $owner]), self::bio($owner)) . "\n"
            . self::person('Info about the user chatting', (array) ($msg['from'] ?? []), self::bio($chat));

        $key      = "{$owner}_{$chat}";
        $reply    = null;
        $keys     = self::rotate($cfg['keys']);
        $deadline = microtime(true) + 60;
        $built    = self::build($msg, $keys, $deadline);
        $content  = $built['content'] ?? null;
        $saved    = $built['saved'] ?? '';
        $model    = !empty($built['vision']) ? self::visionModel($cfg['model']) : self::model($cfg['model']);

        if ($content !== null) {
            $messages = [['role' => 'system', 'content' => $system]];
            foreach (self::history($key) as $h) {
                $messages[] = $h;
            }
            $messages[] = ['role' => 'user', 'content' => $content];
            $text       = self::attempt($keys, $deadline, fn(string $k, int $t): array => self::groq($k, $model, $messages, (string) $cfg['think'], $t));
            if ($text !== null) {
                $text = AI::clean($text);
                if ($text !== '') {
                    $reply = $text;
                    self::remember($key, $saved, $reply);
                    self::pause($owner, $chat, 'bot');
                }
            }
        }

        $reply ??= L('الان مشکلی پیش اومد، بعداً دوباره پیام بدید.', 'Something went wrong right now; please message again later.');
        self::typing($cid, $chat, $reply);
        $tg->call('sendRichMessage', [
            'chat_id'                => $chat,
            'business_connection_id' => $cid,
            'rich_message'           => ['markdown' => Rich::markdown($reply)],
            'reply_parameters'       => ['message_id' => $msg['message_id'], 'allow_sending_without_reply' => true],
        ]);
    }

    private static function build(array $msg, array $keys, float $deadline): ?array
    {
        $question = trim((string) ($msg['text'] ?? $msg['caption'] ?? ''));
        $notes    = [];
        $parts    = [];
        $vision   = false;

        if (Assistant::hasMedia($msg)) {
            $kind = Assistant::kind($msg);
            $data = Assistant::dataInfo($msg);
            $info = Assistant::fileInfo($msg);
            if (isset($msg['voice'])) {
                $a     = $msg['voice'];
                $bytes = ($a['file_size'] ?? 0) <= 20000000 ? App::tg()->download((string) $a['file_id']) : null;
                $tr    = $bytes ? self::stt($keys, $bytes, (string) ($a['mime_type'] ?? 'audio/ogg'), $deadline) : null;
                if ($tr === null) {
                    return null;
                }
                $notes[]  = '[The customer sent a voice message; its transcript is below]';
                $question = $tr;
            } elseif ($data !== null) {
                $notes[] = "[The customer sent a {$data[0]}; {$data[1]}]";
            } elseif ($info !== null) {
                $notes[] = "[The customer sent a file; {$info}]";
            } else {
                $media = Assistant::mediaPart($msg);
                $emoji = (string) ($msg['sticker']['emoji'] ?? '');
                if ($media) {
                    $parts[]  = ['type' => 'image_url', 'image_url' => ['url' => 'data:' . $media['mime'] . ';base64,' . $media['data']]];
                    $vision   = true;
                    $notes[]  = ('[The customer sent a ' . $kind . '; ' . (Assistant::isFrame($msg) ? 'only its first-frame image is attached' : 'its image is attached') . ($emoji !== '' ? "; sticker emoji: {$emoji}" : '') . ', look at it and answer]');
                } else {
                    $notes[] = ('[The customer sent a ' . $kind . ' but its content can’t be seen' . ($emoji !== '' ? "; sticker emoji: {$emoji}" : '') . ']');
                }
            }
            $notes[0] = Assistant::withAlbum($notes[0], $msg);
        }

        $text = trim(implode("\n", $notes) . ($question !== '' ? "\n\n{$question}" : ''));
        if ($text === '') {
            return null;
        }
        return [
            'content' => $parts ? array_merge([['type' => 'text', 'text' => $text]], $parts) : $text,
            'saved'   => $text,
            'vision'  => $vision,
        ];
    }

    private static function effort(string $model, string $lv): ?string
    {
        if (!isset(AI::THINK_LEVELS[$lv]) || $lv === 'auto') {
            return null;
        }
        if (preg_match('/gpt-oss/i', $model) === 1) {
            return $lv === 'min' ? 'low' : $lv;
        }
        if (preg_match('/qwen/i', $model) === 1) {
            return $lv === 'min' ? 'none' : $lv;
        }
        return null;
    }

    private static function attempt(array $keys, float $deadline, callable $call): ?string
    {
        foreach ($keys as $k) {
            $left = $deadline - microtime(true);
            if ($left < 2) {
                return null;
            }
            $r = $call($k, (int) min($left, 60));
            AI::noteKey('groq', $k, $r['code']);
            if ($r['text'] !== null) {
                return $r['text'];
            }
            logWarn('biz', 'key…' . substr($k, -4) . " HTTP {$r['code']}: " . $r['err']);
            if (!in_array($r['code'], self::RETRY, true)) {
                return null;
            }
        }
        return null;
    }

    private static function groq(string $key, string $model, array $messages, string $think, int $timeout): array
    {
        $payload = ['model' => $model, 'messages' => $messages];
        if (($effort = self::effort($model, $think)) !== null) {
            $payload['reasoning_effort'] = $effort;
        }
        if (AI::searchOn() && preg_match('/gpt-oss/i', $model) === 1 && !str_contains($model, 'safeguard')) {
            $payload['tools'] = [['type' => 'browser_search']];
        }
        $merged = false;
        for ($try = 0; $try < 4; $try++) {
            $r   = Http::postJson(self::CHAT_URL, $payload, ['Authorization: Bearer ' . $key], $timeout);
            $raw = (string) ($r['raw'] ?? '');
            if ($r['code'] === 400 && isset($payload['reasoning_effort']) && preg_match('/reasoning/i', $raw) === 1) {
                unset($payload['reasoning_effort']);
                continue;
            }
            if ($r['code'] === 400 && isset($payload['tools']) && preg_match('/tool|function/i', $raw) === 1) {
                unset($payload['tools']);
                continue;
            }
            if ($r['code'] === 400 && !$merged && preg_match('/system/i', $raw) === 1 && FreeAI::mergeSystem($payload['messages']) !== $payload['messages']) {
                $payload['messages'] = FreeAI::mergeSystem($payload['messages']);
                $merged              = true;
                continue;
            }
            break;
        }
        $t = $r['code'] === 200 ? ($r['data']['choices'][0]['message']['content'] ?? null) : null;
        return [
            'text' => is_string($t) ? $t : null,
            'code' => (int) $r['code'],
            'err'  => mb_substr((string) ($r['data']['error']['message'] ?? $r['raw'] ?? ''), 0, 160),
        ];
    }

    private static function stt(array $keys, string $bytes, string $mime, float $deadline): ?string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'nbz');
        if ($tmp === false) {
            return null;
        }
        $file = $tmp . '.ogg';
        @rename($tmp, $file);
        if (@file_put_contents($file, $bytes) === false) {
            @unlink($file);
            return null;
        }
        $model = (string) (array_values(array_filter((array) (App::cfg('ai', [])['free_stt']['groq'] ?? [])))[0] ?? self::WHISPER);
        $text  = self::attempt($keys, $deadline, static function (string $key, int $timeout) use ($file, $mime, $model): array {
            $r = Http::request('POST', self::STT_URL, [
                'headers' => ['Authorization: Bearer ' . $key],
                'body'    => ['file' => new CURLFile($file, $mime, 'audio.ogg'), 'model' => $model, 'response_format' => 'json'],
                'timeout' => min(40, $timeout),
            ]);
            $j = $r['body'] !== null ? json_decode($r['body'], true) : null;
            $t = $r['code'] === 200 && is_array($j) ? trim((string) ($j['text'] ?? '')) : '';
            return [
                'text' => $t !== '' ? $t : null,
                'code' => (int) $r['code'],
                'err'  => mb_substr((string) ($r['body'] ?? $r['error'] ?? ''), 0, 160),
            ];
        });
        @unlink($file);
        return $text;
    }

    private static function history(string $key): array
    {
        $h = Store::get('biz_hist', $key);
        return is_array($h) ? $h : [];
    }

    private static function remember(string $key, string $user, string $assistant): void
    {
        Store::update('biz_hist', $key, static function ($h) use ($user, $assistant) {
            $h   = is_array($h) ? $h : [];
            $h[] = ['role' => 'user', 'content' => mb_substr($user, 0, 2000)];
            $h[] = ['role' => 'assistant', 'content' => mb_substr($assistant, 0, 2000)];
            return array_slice($h, -self::HISTORY);
        });
    }

    public static function onEdited(array $msg): void
    {
        $cid = (string) ($msg['business_connection_id'] ?? '');
        if ($cid === '' || !Switches::on('business')) {
            return;
        }
        $conn = self::owner($cid);
        if ($conn === null || empty($conn['on']) || (int) ($msg['from']['id'] ?? 0) === (int) $conn['owner']) {
            return;
        }
        Lang::set(Lang::forUser(['id' => (int) $conn['owner']]));
        $cfg = self::cfg((int) $conn['owner']);
        if (!$cfg['edit']) {
            $cfg['del'] && self::note($cid, $msg);
            return;
        }
        $key = $cid . '_' . $msg['chat']['id'] . '_' . $msg['message_id'];
        $old = Store::get('biz_msgs', $key);
        $new = self::digest($msg);
        self::note($cid, $msg);
        if (!is_array($old) || $new === '' || $old['text'] === mb_substr($new, 0, 1500)) {
            return;
        }
        $f = (array) ($msg['from'] ?? []);
        $rlm = Lang::is('en') ? '' : "\u{200F}";
        Rich::send((int) $conn['chat'], $rlm . L('✏️ <b>پیام ویرایش‌شده</b>', '✏️ <b>Edited message</b>') . "\n\n" . self::who(userName($f), (int) ($f['id'] ?? 0), (string) ($f['username'] ?? '')) . "\n\n" . $rlm . L('قبل:', 'Before:') . "\n<blockquote>" . h($old['text']) . "</blockquote>\n" . $rlm . L('بعد:', 'After:') . "\n<blockquote>" . h(mb_substr($new, 0, 1500)) . '</blockquote>');
    }

    public static function onDeleted(array $d): void
    {
        $cid = (string) ($d['business_connection_id'] ?? '');
        if ($cid === '' || !Switches::on('business')) {
            return;
        }
        $conn = self::owner($cid);
        if ($conn === null || empty($conn['on']) || !self::cfg((int) $conn['owner'])['del']) {
            return;
        }
        Lang::set(Lang::forUser(['id' => (int) $conn['owner']]));
        $tg    = App::tg();
        $chat  = (int) $conn['chat'];
        $lines = [];
        $sent  = 0;
        foreach ((array) ($d['message_ids'] ?? []) as $id) {
            $key = $cid . '_' . ($d['chat']['id'] ?? 0) . '_' . $id;
            $m   = Store::get('biz_msgs', $key);
            if (!is_array($m)) {
                continue;
            }
            Store::delete('biz_msgs', $key);
            if ((int) $m['uid'] === (int) $conn['owner']) {
                continue;
            }
            $media = $m['media'] ?? null;
            if (is_array($media) && isset($media['params'])) {
                if ($sent++ >= 10) {
                    continue;
                }
                $head = L("🗑 <b>پیام پاک‌شده</b>", "🗑 <b>Deleted message</b>") . "\n\n" . self::who((string) $m['name'], (int) $m['uid'], (string) ($m['un'] ?? ''));
                Rich::send($chat, $head);
                $r = $tg->call($media['method'], ['chat_id' => $chat] + $media['params'], 20);
                if (empty($r['ok'])) {
                    Rich::send($chat, '<blockquote>' . h($m['text']) . '</blockquote>');
                }
                continue;
            }
            if (!is_array($media) || empty($media['id'])) {
                $lines[] = self::who((string) $m['name'], (int) $m['uid'], (string) ($m['un'] ?? '')) . "\n<blockquote>" . h($m['text']) . '</blockquote>';
                continue;
            }
            if ($sent++ >= 10) {
                continue;
            }
            $head    = L("🗑 <b>پیام پاک‌شده</b>", "🗑 <b>Deleted message</b>") . "\n\n" . self::who((string) $m['name'], (int) $m['uid'], (string) ($m['un'] ?? ''));
            $cap     = (string) ($m['cap'] ?? '');
            $capable = !in_array($media['method'], ['sendSticker', 'sendVideoNote'], true);
            $caption = $head . ($cap !== '' ? "\n<blockquote>" . h($cap) . '</blockquote>' : '');
            if (!$capable) {
                Rich::send($chat, $head);
            }
            $params = ['chat_id' => $chat, $media['field'] => $media['id']];
            if ($capable) {
                $params += ['caption' => $caption, 'parse_mode' => 'HTML'];
            }
            $r = $tg->call($media['method'], $params, 20);
            if (empty($r['ok'])) {
                Rich::send($chat, $head . "\n<blockquote>" . h($m['text']) . '</blockquote>');
            }
        }
        if ($lines) {
            Rich::send($chat, L("🗑 <b>پیام پاک‌شده</b>", "🗑 <b>Deleted message</b>") . "\n\n" . implode("\n\n", array_slice($lines, 0, 10)));
        }
    }

    private static function model(string $saved): string
    {
        $ids = array_column(FreeAI::models('groq'), 'id');
        return in_array($saved, $ids, true) ? $saved : (string) ($ids[0] ?? $saved);
    }

    private static function visionModel(string $saved): string
    {
        $cur = self::model($saved);
        if (FreeAI::sees($cur)) {
            return $cur;
        }
        foreach (array_column(FreeAI::models('groq'), 'id') as $id) {
            if (FreeAI::sees($id)) {
                return $id;
            }
        }
        return self::VISION;
    }

    private static function hourLabel(int $h): string
    {
        return fa(sprintf('%02d:00', $h));
    }

    private static function inHours(array $c): bool
    {
        if (empty($c['hrs'])) {
            return true;
        }
        $h = (int) date('G');
        $f = (int) $c['hf'];
        $t = (int) $c['ht'];
        if ($f === $t) {
            return true;
        }
        return $f < $t ? ($h >= $f && $h < $t) : ($h >= $f || $h < $t);
    }

    private static function hoursMenu(int $uid): array
    {
        $c    = self::cfg($uid);
        $text = L("<b>🕐 ساعت فعالیت</b>\nمنشی فقط تو این بازه جواب می‌ده؛\nبیرون از بازه ساکت می‌مونه.\n\n", "<b>🕐 Active hours</b>\nThe assistant only replies within this window;\noutside it, it stays silent.\n\n")
            . L('🔌 وضعیت: <b>', '🔌 Status: <b>') . ($c['hrs'] ? L('روشن', 'On') : L('خاموش (همیشه فعال)', 'Off (always active)')) . "</b>\n"
            . L('🌅 شروع: <b>', '🌅 Start: <b>') . self::hourLabel((int) $c['hf']) . "</b>\n"
            . L('🌙 پایان: <b>', '🌙 End: <b>') . self::hourLabel((int) $c['ht']) . "</b>\n\n"
            . L("💡 ساعت‌ها به وقت تهرانه.\nمثلاً از ۲۲:۰۰ تا ۰۸:۰۰ یعنی شبانه.", "💡 Hours are in Tehran time.\nFor example, 22:00 to 08:00 means overnight.");
        $kb = ikb([
            [btn($c['hrs'] ? L('🕐 ساعت فعالیت: روشن', '🕐 Active hours: on') : L('🕐 ساعت فعالیت: خاموش', '🕐 Active hours: off'), 'bz:hr:t', $c['hrs'] ? 'success' : 'danger')],
            [btn(L('🌅 شروع: ', '🌅 Start: ') . self::hourLabel((int) $c['hf']), 'bz:hr:f', null), btn(L('🌙 پایان: ', '🌙 End: ') . self::hourLabel((int) $c['ht']), 'bz:hr:e', null)],
            [btn(L('🔙 برگشت', '🔙 Back'), 'bz:menu', null)],
        ]);
        return [$text, $kb];
    }

    public static function panel(int $uid): array
    {
        $c     = self::cfg($uid);
        $modes = self::modes();
        $on    = L('روشن', 'On');
        $off   = L('خاموش', 'Off');
        $nKeys = count($c['keys']);
        $text  = L("<b>🤝 منشی هوشمند</b>\nبه پیام‌های پیوی اکانتت\nبا هوش مصنوعی جواب می‌دم؛ به هر نوع پیامی.\n\n", "<b>🤝 Smart assistant</b>\nI reply to the private messages\nof your account with AI, whatever the message type.\n\n")
            . L('🔌 وضعیت: <b>', '🔌 Status: <b>') . ($c['on'] ? $on : $off) . "</b>\n"
            . L('🔑 کلید گروک: <b>', '🔑 Groq key: <b>') . ($c['keys'] ? L(fa((string) $nKeys) . ' کلید', $nKeys . ($nKeys === 1 ? ' key' : ' keys')) : L('ثبت نشده', 'not set')) . "</b>\n"
            . L('🤖 مدل: <b>', '🤖 Model: <b>') . bidi(h(self::model($c['model']))) . "</b>\n"
            . L('📝 پرامپت: <b>', '📝 Prompt: <b>') . ($c['prompt'] !== '' ? L('سفارشی', 'custom') : L('بدون پرامپت', 'none')) . "</b>\n"
            . L('⏱ حالت پاسخ‌دهی: <b>', '⏱ Reply mode: <b>') . h($modes[$c['pause']][0] ?? $c['pause']) . "</b>\n"
            . L('🧠 سطح فکر کردن: <b>', '🧠 Thinking level: <b>') . h(AI::thinkLabel((string) $c['think'])) . "</b>\n"
            . L('🕐 ساعت فعالیت: <b>', '🕐 Active hours: <b>') . ($c['hrs'] ? L('از ' . self::hourLabel((int) $c['hf']) . ' تا ' . self::hourLabel((int) $c['ht']), 'from ' . self::hourLabel((int) $c['hf']) . ' to ' . self::hourLabel((int) $c['ht'])) : L('همیشه', 'always')) . "</b>\n"
            . L('🗑 پیام‌های پاک‌شده: <b>', '🗑 Deleted messages: <b>') . ($c['del'] ? $on : $off) . "</b>\n"
            . L('✏️ پیام‌های ویرایش‌شده: <b>', '✏️ Edited messages: <b>') . ($c['edit'] ? $on : $off) . "</b>\n"
            . L('🔥 مدیای زمان‌دار: <b>', '🔥 Self-destructing media: <b>') . ($c['vo'] ? $on : $off) . '</b>';
        $kb = ikb([
            [btn(L('🔑 کلید گروک', '🔑 Groq key'), 'bz:key'), btn(L('🤖 انتخاب مدل', '🤖 Choose model'), 'bz:md')],
            [btn($c['on'] ? L('🔌 منشی: روشن', '🔌 Assistant: on') : L('🔌 منشی: خاموش', '🔌 Assistant: off'), 'bz:on', $c['on'] ? 'success' : 'danger')],
            [btn(L('📝 پرامپت', '📝 Prompt'), 'bz:prompt', null), btn(L('⏱ حالت پاسخ‌دهی', '⏱ Reply mode'), 'bz:pm', null)],
            [btn(L('🧠 سطح فکر کردن', '🧠 Thinking level'), 'bz:th', null), btn(L('🕐 ساعت فعالیت', '🕐 Active hours'), 'bz:hr', null)],
            [btn(L('➕ اتصال به اکانت', '➕ Connect to account'), 'bz:how', 'primary')],
            [
                btn($c['del'] ? L('🗑 روشن', '🗑 On') : L('🗑 خاموش', '🗑 Off'), 'bz:del', $c['del'] ? 'success' : 'danger'),
                btn($c['edit'] ? L('✏️ روشن', '✏️ On') : L('✏️ خاموش', '✏️ Off'), 'bz:edit', $c['edit'] ? 'success' : 'danger'),
                btn($c['vo'] ? L('🔥 روشن', '🔥 On') : L('🔥 خاموش', '🔥 Off'), 'bz:vo', $c['vo'] ? 'success' : 'danger'),
            ],
            ...(Store::get('biz_back', (string) $uid) === 1 ? [[btn(L('🔙 برگشت', '🔙 Back'), 'home', null)]] : []),
        ]);
        return [$text, $kb];
    }

    public static function onCallback(array $cq, string $data): void
    {
        $tg     = App::tg();
        $uid    = (int) ($cq['from']['id'] ?? 0);
        $chatId = $cq['message']['chat']['id'] ?? null;
        $msgId  = $cq['message']['message_id'] ?? null;
        if ($chatId === null || $msgId === null || !Switches::on('business')) {
            $tg->answer($cq, L('🧰 این ابزار فعلاً خاموشه.', '🧰 This tool is switched off right now.'));
            return;
        }
        $back = [btn(L('🔙 برگشت', '🔙 Back'), 'bz:menu', null)];

        if ($data === 'bz:menu:h') {
            Store::set('biz_back', (string) $uid, 1);
        } elseif ($data === 'bz:on') {
            self::save($uid, ['on' => !self::cfg($uid)['on']]);
        } elseif ($data === 'bz:del') {
            self::save($uid, ['del' => !self::cfg($uid)['del']]);
        } elseif ($data === 'bz:edit') {
            self::save($uid, ['edit' => !self::cfg($uid)['edit']]);
        } elseif ($data === 'bz:vo') {
            self::save($uid, ['vo' => !self::cfg($uid)['vo']]);
        } elseif ($data === 'bz:clr') {
            self::save($uid, ['prompt' => '']);
        } elseif ($data === 'bz:key') {
            Store::set('biz_wait', (string) $uid, ['step' => 'key']);
            Ui::show($chatId, $msgId, L(
                "<b>🔑 کلید گروک</b>\nکلید API گروکت رو همین‌جا بفرست؛\nبا <code>gsk_</code> شروع می‌شه.\nرایگانه، از console.groq.com/keys بگیر.\n\n🔁 می‌تونی چند کلید بفرستی (هر کدوم تو یه خط)\nیا هر بار یکی اضافه کنی؛ منشی بینشون می‌چرخه\nو اگه یکی خطا داد، سراغ بعدی می‌ره.\n\n💡 بعد از ذخیره، پیامی که کلید توشه پاک می‌شه.",
                "<b>🔑 Groq key</b>\nSend your Groq API key right here;\nit starts with <code>gsk_</code>.\nIt’s free, get one at console.groq.com/keys.\n\n🔁 You can send several keys (one per line)\nor add them one at a time; the assistant rotates between them\nand moves on to the next if one fails.\n\n💡 After saving, the message containing the key is deleted."
            ), ikb([[btn(L('🗑 حذف همه کلیدها', '🗑 Delete all keys'), 'bz:kc', 'danger')], $back]));
            $tg->answer($cq);
            return;
        } elseif ($data === 'bz:kc') {
            self::save($uid, ['keys' => [], 'key' => '']);
        } elseif ($data === 'bz:md') {
            $rows = [];
            foreach (FreeAI::models('groq') as $i => $e) {
                $rows[] = [btn(FreeAI::title('groq', $e['id']), 'bz:md:' . $i, null)];
            }
            $rows[] = $back;
            Ui::show($chatId, $msgId, L("<b>🤖 انتخاب مدل</b>\nمدل مورد نظرت رو انتخاب کن 😎\nمنشی با همون به پیام‌هات جواب می‌ده.", "<b>🤖 Choose model</b>\nPick the model you want 😎\nThe assistant will use it to reply to your messages."), ikb($rows));
            $tg->answer($cq);
            return;
        } elseif (preg_match('/^bz:md:(\d+)$/', $data, $m) && isset(FreeAI::models('groq')[(int) $m[1]])) {
            self::save($uid, ['model' => FreeAI::models('groq')[(int) $m[1]]['id']]);
        } elseif ($data === 'bz:prompt') {
            Store::set('biz_wait', (string) $uid, ['step' => 'prompt']);
            Ui::show($chatId, $msgId, L(
                "<b>📝 پرامپت منشی</b>\nشخصیت و دستورالعمل منشی رو بفرست.\n\nمثال:\n<code>تو منشی شخصی من هستی؛\nوقتی نیستم مودب و کوتاه جواب بده\nو بگو وقتی خودم اومدم راهنماییت می‌کنم.</code>\n\n💡 اگه پرامپت نذاری، بدون پرامپت جواب می‌ده.",
                "<b>📝 Assistant prompt</b>\nSend the assistant’s personality and instructions.\n\nExample:\n<code>You are my personal assistant;\nwhen I’m away, reply politely and briefly\nand say I’ll get back to them when I’m back.</code>\n\n💡 If you don’t set a prompt, it replies without one."
            ), ikb([[btn(L('🗑 حذف پرامپت', '🗑 Delete prompt'), 'bz:clr', 'danger')], $back]));
            $tg->answer($cq);
            return;
        } elseif ($data === 'bz:pm') {
            $rows = [];
            foreach (array_chunk(array_keys(self::modes()), 2) as $pair) {
                $rows[] = array_map(static fn($k) => btn(self::modes()[$k][0], 'bz:pm:' . $k, null), $pair);
            }
            $rows[] = $back;
            Ui::show($chatId, $msgId, L(
                "<b>⏱ حالت پاسخ‌دهی</b>\nبعد از هر جواب، یا وقتی خودت دستی\nتو یه چت پیام می‌دی، چقدر ساکت بمونم؟\n\n⚡ فوری: همیشه جواب می‌دم؛\nفقط بعد از پیام دستی خودت ۱ دقیقه صبر می‌کنم.\n♾ دائمی: بعد از اولین جواب یا پیام دستی‌ت،\nدیگه خودکار جواب نمی‌دم.",
                "<b>⏱ Reply mode</b>\nAfter each reply, or when you message\nin a chat manually, how long should I stay quiet?\n\n⚡ Instant: I always reply;\nI only wait 1 minute after your own manual message.\n♾ Forever: after the first reply or your manual message,\nI stop replying automatically."
            ), ikb($rows));
            $tg->answer($cq);
            return;
        } elseif (preg_match('/^bz:pm:(\w+)$/', $data, $m) && isset(self::modes()[$m[1]])) {
            self::save($uid, ['pause' => $m[1]]);
        } elseif ($data === 'bz:th') {
            $cur  = self::cfg($uid)['think'];
            $rows = [];
            foreach (array_keys(AI::THINK_LEVELS) as $k) {
                $rows[] = [btn(($k === $cur ? '✅ ' : '') . AI::thinkLabel($k), 'bz:th:' . $k, $k === $cur ? 'success' : null)];
            }
            $rows[] = $back;
            Ui::show($chatId, $msgId, L(
                "<b>🧠 سطح فکر کردن</b>\nمنشی قبل از جواب چقدر فکر کنه؟\n\nفقط روی مدل‌هایی اثر داره که فکر کردن دارن.\nکمتر = سریع‌تر، بیشتر = دقیق‌تر.\n\nاین تنظیم مخصوص منشی توئه و به هوش مصنوعی اصلی ربات ربطی نداره.",
                "<b>🧠 Thinking level</b>\nHow much should the assistant think before replying?\n\nIt only affects models that support thinking.\nLower = faster, higher = more accurate.\n\nThis setting is for your assistant only and doesn’t affect the bot’s main AI."
            ), ikb($rows));
            $tg->answer($cq);
            return;
        } elseif (preg_match('/^bz:th:(\w+)$/', $data, $m) && isset(AI::THINK_LEVELS[$m[1]])) {
            self::save($uid, ['think' => $m[1]]);
        } elseif ($data === 'bz:hr' || preg_match('/^bz:hr:(t|f|e)(?::(\d+))?$/', $data, $m)) {
            $act = $m[1] ?? '';
            $num = isset($m[2]) ? (int) $m[2] : null;
            if ($act === 't') {
                self::save($uid, ['hrs' => !self::cfg($uid)['hrs']]);
            } elseif (($act === 'f' || $act === 'e') && $num !== null && $num >= 0 && $num <= 23) {
                self::save($uid, [$act === 'f' ? 'hf' : 'ht' => $num]);
            } elseif ($act === 'f' || $act === 'e') {
                $c    = self::cfg($uid);
                $cur  = (int) ($act === 'f' ? $c['hf'] : $c['ht']);
                $rows = [];
                foreach (array_chunk(range(0, 23), 4) as $chunk) {
                    $rows[] = array_map(static fn($h) => btn(($h === $cur ? '✅ ' : '') . self::hourLabel($h), "bz:hr:{$act}:{$h}", $h === $cur ? 'success' : null), $chunk);
                }
                $rows[] = [btn(L('🔙 برگشت', '🔙 Back'), 'bz:hr', null)];
                Ui::show($chatId, $msgId, $act === 'f'
                    ? L("<b>🌅 ساعت شروع</b>\nمنشی از چه ساعتی فعال بشه؟", "<b>🌅 Start time</b>\nFrom what hour should the assistant be active?")
                    : L("<b>🌙 ساعت پایان</b>\nمنشی تا چه ساعتی فعال باشه؟", "<b>🌙 End time</b>\nUntil what hour should the assistant be active?"), ikb($rows));
                $tg->answer($cq);
                return;
            }
            self::clear($uid);
            [$text, $kb] = self::hoursMenu($uid);
            Ui::show($chatId, $msgId, $text, $kb);
            $tg->answer($cq);
            return;
        } elseif ($data === 'bz:how') {
            $bot = App::botUsername();
            Ui::show($chatId, $msgId, L(
                "<b>➕ اتصال به اکانت</b>\n\n۱. تلگرام ← پروفایل\n۲. ویرایش پروفایل\n۳. خودکار سازی گفت و گو\n۴. یوزرنیم منو بزن: <code>@{$bot}</code>\n۵. چت‌هایی که می‌خوای جواب بدم رو انتخاب کن\n\n💡 دسترسی «پاسخ به پیام‌ها» رو هم بده،\nوگرنه نمی‌تونم جواب بدم.",
                "<b>➕ Connect to account</b>\n\n1. Telegram → Settings\n2. Telegram Business\n3. Chatbots\n4. Enter my username: <code>@{$bot}</code>\n5. Choose the chats you want me to reply in\n\n💡 Also grant the “Reply to messages” permission,\nor I won’t be able to reply."
            ), ikb([$back]));
            $tg->answer($cq);
            return;
        }

        self::clear($uid);
        [$text, $kb] = self::panel($uid);
        Ui::show($chatId, $msgId, $text, $kb);
        $tg->answer($cq);
    }

    public static function input(array $msg): bool
    {
        $uid = (int) $msg['from']['id'];
        $w   = Store::get('biz_wait', (string) $uid);
        if (!is_array($w)) {
            return false;
        }
        $tg   = App::tg();
        $text = mbTrim((string) ($msg['text'] ?? ''));
        if ($text === '') {
            Rich::notice($msg, L('فقط متن بفرست.', 'Please send text only.'));
            return true;
        }
        $found = [];
        if ($w['step'] === 'key') {
            $found = array_values(array_filter(preg_split('/\s+/u', $text) ?: [], static fn($t) => str_starts_with($t, 'gsk_')));
            if (!$found) {
                Rich::notice($msg, L("😕 این شبیه کلید گروک نیست؛\nباید با <code>gsk_</code> شروع بشه.\nدوباره بفرست.", "😕 That doesn’t look like a Groq key;\nit should start with <code>gsk_</code>.\nPlease send it again."));
                return true;
            }
        }
        self::clear($uid);
        if ($w['step'] === 'key') {
            self::save($uid, ['keys' => array_values(array_unique(array_merge(self::cfg($uid)['keys'], $found))), 'key' => '']);
            $tg->call('deleteMessage', ['chat_id' => $msg['chat']['id'], 'message_id' => $msg['message_id']], 8);
            $done = L('کلید ذخیره شد ✅', 'Key saved ✅');
        } else {
            self::save($uid, ['prompt' => mb_substr($text, 0, 2000)]);
            $done = L('پرامپت ذخیره شد ✅', 'Prompt saved ✅');
        }
        [$panel, $kb] = self::panel($uid);
        Rich::send($msg['chat']['id'], "{$done}\n\n" . $panel, $kb);
        return true;
    }
}
