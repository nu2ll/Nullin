<?php

final class Broadcast
{
    private const NS  = 'bc_wait';
    private const TTL = 120;

    private static function keyboard(string $mode = 'c', bool $pick = false, bool $groups = false): array
    {
        $b = static fn(string $k, string $label, bool $on) => btn($label, 'bc:m:' . $k, !$pick && $on ? 'success' : null);
        if ($groups) {
            return ikb([
                [$b('gc', L('📤 ارسال عادی', '📤 Normal send'), $mode === 'gc'), $b('gf', L('↪️ فوروارد', '↪️ Forward'), $mode === 'gf')],
                [btn(L('🔙 برگشت', '🔙 Back'), 'bc:m:b', null)],
                [btn(L('❌ انصراف', '❌ Cancel'), 'bc:x', null)],
            ]);
        }
        return ikb([
            [
                $b('c', L('📤 ارسال عادی', '📤 Normal send'), $mode === 'c'),
                $b('g', L('👥 گروه‌ها', '👥 Groups'), $mode === 'gc' || $mode === 'gf'),
                $b('f', L('↪️ فوروارد', '↪️ Forward'), $mode === 'f'),
            ],
            [btn(L('❌ انصراف', '❌ Cancel'), 'bc:x', null)],
        ]);
    }

    public static function waiting(int $uid): ?array
    {
        $w = Store::get(self::NS, (string) $uid);
        if (!is_array($w) || time() - (int) ($w['at'] ?? 0) > self::TTL) {
            return null;
        }
        return $w;
    }

    public static function sweep(): void
    {
        $rows = Db::run('SELECT k, v FROM kv WHERE ns = ? AND updated_at < ?', [self::NS, time() - self::TTL])->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $w = json_decode((string) $row['v'], true);
            if (is_array($w) && !empty($w['m'])) {
                self::del((int) $row['k'], (int) $w['m']);
            }
            Store::delete(self::NS, (string) $row['k']);
        }
    }

    private static function del(int|string $chat, ?int $mid): void
    {
        if ($mid) {
            App::tg()->call('deleteMessage', ['chat_id' => $chat, 'message_id' => $mid], 8);
        }
    }

    private static function prompt(int|string $chat, int $uid, ?int $src = null): void
    {
        $old = self::waiting($uid);
        if ($old && !empty($old['m'])) {
            self::del($chat, (int) $old['m']);
        }
        $other = Store::get('ck_wait', (string) $uid);
        if (is_array($other) && !empty($other['m'])) {
            self::del($chat, (int) $other['m']);
        }
        Store::delete('ck_wait', (string) $uid);
        $r   = Rich::send($chat, '📣', self::keyboard('c', $src !== null));
        $mid = (int) ($r['result']['message_id'] ?? 0);
        Store::set(self::NS, (string) $uid, ['m' => $mid, 'at' => time(), 'mode' => 'c'] + ($src !== null ? ['src' => $src] : []));
    }

    private static function dispatch(int|string $chat, int $uid, int $srcMid, ?int $promptMid, string $mode = 'c'): void
    {
        $tg     = App::tg();
        $method = in_array($mode, ['f', 'gf'], true) ? 'forwardMessage' : 'copyMessage';
        Store::delete(self::NS, (string) $uid);
        if ($promptMid) {
            self::del($chat, $promptMid);
        }
        $last = Store::get('bc_last', (string) $uid);
        if (is_array($last)) {
            self::del($chat, (int) ($last['s'] ?? 0));
            self::del($chat, (int) ($last['r'] ?? 0));
        }
        $ok   = 0;
        $fail = 0;
        if ($mode === 'gc' || $mode === 'gf') {
            Chats::eachActive(static function (int $id) use ($tg, $chat, $srcMid, $method, &$ok, &$fail) {
                $r = $tg->call($method, ['chat_id' => $id, 'from_chat_id' => $chat, 'message_id' => $srcMid], 10);
                if (!empty($r['ok'])) {
                    $ok++;
                } else {
                    $fail++;
                    if ((int) ($r['error_code'] ?? 0) === 403) {
                        Chats::setActive($id, false);
                    }
                }
                usleep(40000);
            });
        } else {
            Users::eachReachable(static function (int $id) use ($tg, $chat, $srcMid, $method, &$ok, &$fail) {
                $r = $tg->call($method, ['chat_id' => $id, 'from_chat_id' => $chat, 'message_id' => $srcMid], 10);
                if (!empty($r['ok'])) {
                    $ok++;
                } else {
                    $fail++;
                    if ((int) ($r['error_code'] ?? 0) === 403) {
                        Users::markBlocked($id);
                    }
                }
                usleep(40000);
            });
        }
        logInfo('broadcast', "ok={$ok} fail={$fail}");
        $rid = Rich::replyWithButton(['chat' => ['id' => $chat], 'message_id' => $srcMid], fa($ok) . '✔️' . fa($fail) . '✖️', 'Nullin', 'noop', null);
        Store::set('bc_last', (string) $uid, ['s' => $srcMid, 'r' => (int) $rid]);
    }

    public static function command(array $msg): void
    {
        $chat  = $msg['chat']['id'];
        $uid   = (int) $msg['from']['id'];
        $cmdId = !empty($msg['message_id']) ? (int) $msg['message_id'] : null;
        $src   = !empty($msg['reply_to_message']['message_id']) ? (int) $msg['reply_to_message']['message_id'] : null;

        self::del($chat, $cmdId);
        if ($src) {
            self::prompt($chat, $uid, $src);
            return;
        }
        self::prompt($chat, $uid);
    }

    public static function input(array $msg): bool
    {
        $uid = (int) ($msg['from']['id'] ?? 0);
        if (!$uid || !App::isAdmin($uid)) {
            return false;
        }
        $w = self::waiting($uid);
        if ($w === null) {
            return false;
        }
        $mid = !empty($msg['message_id']) ? (int) $msg['message_id'] : 0;
        if (!$mid) {
            return true;
        }
        self::dispatch($msg['chat']['id'], $uid, $mid, (int) ($w['m'] ?? 0), (string) ($w['mode'] ?? 'c'));
        return true;
    }

    public static function onCallback(array $cq, string $data): void
    {
        $tg  = App::tg();
        $uid = (int) ($cq['from']['id'] ?? 0);
        if (!App::isAdmin($uid)) {
            $tg->answer($cq, L('🙅 ارسال همگانی مخصوص ادمینه.', '🙅 Broadcast is for admins only.'));
            return;
        }
        if (in_array($data, ['bc:m:c', 'bc:m:f', 'bc:m:g', 'bc:m:gc', 'bc:m:gf', 'bc:m:b'], true)) {
            $w = self::waiting($uid);
            if ($w === null) {
                $tg->answer($cq, L('⌛️ این پیام منقضی شده؛ دوباره /broadcast بزن', '⌛️ This message has expired; send /broadcast again'));
                return;
            }
            $mode = substr($data, 5);
            $chat = $cq['message']['chat']['id'] ?? null;
            $mid  = (int) ($cq['message']['message_id'] ?? 0);
            if ($mode === 'g' || $mode === 'b') {
                if ($chat !== null && $mid > 0) {
                    $tg->call('editMessageReplyMarkup', ['chat_id' => $chat, 'message_id' => $mid, 'reply_markup' => self::keyboard((string) ($w['mode'] ?? 'c'), !empty($w['src']), $mode === 'g')], 8);
                }
                $tg->answer($cq);
                return;
            }
            if (!empty($w['src']) && $chat !== null) {
                $tg->answer($cq, L('📣 دارم می‌فرستم...', '📣 Sending...'));
                self::dispatch($chat, $uid, (int) $w['src'], (int) ($w['m'] ?? 0), $mode);
                return;
            }
            $w['mode'] = $mode;
            $w['at']   = time();
            Store::set(self::NS, (string) $uid, $w);
            if ($chat !== null && $mid > 0) {
                $tg->call('editMessageReplyMarkup', ['chat_id' => $chat, 'message_id' => $mid, 'reply_markup' => self::keyboard($mode, false, $mode === 'gc' || $mode === 'gf')], 8);
            }
            $tg->answer($cq, ['c' => L('📤 ارسال عادی انتخاب شد', '📤 Normal send selected'), 'f' => L('↪️ فوروارد انتخاب شد', '↪️ Forward selected'), 'gc' => L('👥 گروه‌ها: ارسال عادی', '👥 Groups: normal send'), 'gf' => L('👥 گروه‌ها: فوروارد', '👥 Groups: forward')][$mode]);
            return;
        }
        if ($data === 'bc:x') {
            Store::delete(self::NS, (string) $uid);
            self::del($cq['message']['chat']['id'] ?? $uid, (int) ($cq['message']['message_id'] ?? 0));
        }
        $tg->answer($cq);
    }
}
