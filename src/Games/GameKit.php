<?php

final class GameKit
{
    public const NS = 'games';

    public const TAGGED = ['ttt', 'c4', 'rps', 'math', 'mem', 'dab', 'chess', 'gmk'];

    public static ?string $gid = null;

    public static bool $guest = false;

    public static function load(string $imid): ?array
    {
        $s = Store::get(self::NS, $imid);
        if (is_array($s)) {
            self::$gid = isset($s['gid']) ? (string) $s['gid'] : null;
            return $s;
        }
        return null;
    }

    public static function save(string $imid, array $s): void
    {
        $s['bot'] = App::botIndex();
        if (!empty($s['guest']) && empty($s['gid'])) {
            $s['gid'] = bin2hex(random_bytes(4));
            Store::set('gameid', $s['gid'], $imid);
        }
        self::$gid = !empty($s['guest']) ? (string) $s['gid'] : null;
        Store::set(self::NS, $imid, $s);
    }

    public static function home(string $gid): ?string
    {
        $h = Store::get('gameid', $gid);
        return is_string($h) && $h !== '' ? $h : null;
    }

    public static function tag(?array $kb): ?array
    {
        if (self::$gid === null || $kb === null) {
            return $kb;
        }
        foreach ($kb['inline_keyboard'] ?? [] as $i => $row) {
            foreach ($row as $j => $b) {
                $d = (string) ($b['callback_data'] ?? '');
                if ($d === '' || str_contains($d, '~')) {
                    continue;
                }
                $pre = strstr($d, ':', true);
                if ($pre !== false && in_array($pre, self::TAGGED, true) && strlen($d) + strlen(self::$gid) + 1 <= 64) {
                    $kb['inline_keyboard'][$i][$j]['callback_data'] = $d . '~' . self::$gid;
                }
            }
        }
        return $kb;
    }

    public static function player(array $from): array
    {
        return ['id' => (int) $from['id'], 'name' => mb_substr(userName($from), 0, 28)];
    }

    public static function fresh(string $game, array $creator, array $extra = []): array
    {
        return ['game' => $game, 'status' => 'mode', 'p1' => $creator, 'p2' => null, 'lang' => Lang::get()] + (self::$guest ? ['guest' => true] : []) + $extra;
    }

    public static function ensure(string $imid, string $game, array $from, array $extra = []): array
    {
        $s = self::load($imid);
        if ($s === null || ($s['game'] ?? '') !== $game) {
            $s = self::fresh($game, self::player($from), $extra);
        }
        // The inline message is shared: keep it in the creator's language whoever taps a button.
        if (!empty($s['lang'])) {
            Lang::pin((string) $s['lang']);
        }
        return $s;
    }

    public static function name(?array $p, ?string $fallback = null): string
    {
        $fallback ??= L('حریف', 'Opponent');
        return $p ? bidi(h($p['name'])) : $fallback;
    }

    /**
     * Fair sides: every new game flips a coin. "Piece seat" 1 is the side that moves first
     * (X / red / black / white); "player seat" 1 is always the creator (p1) and 2 the opponent (p2).
     * Without a swap they are the same; with a swap the creator plays the second side.
     */
    public static function roll(): bool
    {
        return random_int(0, 1) === 1;
    }

    public static function swapped(array $s): bool
    {
        return !empty($s['swap']);
    }

    /** Player seat (1 = creator, 2 = opponent) that owns the given piece seat. */
    public static function who(array $s, int $pieceSeat): int
    {
        return self::swapped($s) ? 3 - $pieceSeat : $pieceSeat;
    }

    /** The player record that owns the given piece seat (null while waiting for an opponent). */
    public static function pieceP(array $s, int $pieceSeat): ?array
    {
        return self::who($s, $pieceSeat) === 1 ? $s['p1'] : ($s['p2'] ?? null);
    }

    /** Piece seat the bot plays (it always sits in player seat 2). */
    public static function botPiece(array $s): int
    {
        return self::swapped($s) ? 1 : 2;
    }

    /** Exchange two marks on a board so a bot written for one side can play the other. */
    public static function mirror(array $b, mixed $a, mixed $c): array
    {
        return array_map(static fn($v) => $v === $a ? $c : ($v === $c ? $a : $v), $b);
    }

    public static function isPlayer(array $s, int $uid): bool
    {
        return (int) ($s['p1']['id'] ?? 0) === $uid || (int) ($s['p2']['id'] ?? 0) === $uid;
    }

    public static function isCreator(array $s, int $uid): bool
    {
        return (int) ($s['p1']['id'] ?? 0) === $uid;
    }

    public static function seat(array &$s, array $from, int $turn): int
    {
        $uid = (int) $from['id'];
        if ((int) $s['p1']['id'] === $uid) {
            return 1;
        }
        if (!empty($s['p2'])) {
            return (int) $s['p2']['id'] === $uid ? 2 : 0;
        }
        if ($turn === 2 && ($s['mode'] ?? '') === 'pvp') {
            $s['p2'] = self::player($from);
            return 2;
        }
        return 0;
    }

    /** True while handling a game that lives in a normal chat message (started with /games). */
    public static bool $chat = false;

    public static function edit(string $imid, string $text, mixed ...$rest): ?array
    {
        return Rich::editInline($imid, titled($text), ...$rest);
    }

    public static function modeKeyboard(string $prefix, ?string $pvpLabel = null): array
    {
        $pvpLabel ??= L('👥 دو نفره', '👥 Two players');
        $rows = [[btn(L('🤖 با ربات', '🤖 Vs bot'), "{$prefix}:mode:bot"), btn($pvpLabel, "{$prefix}:mode:pvp")]];
        if (self::$chat) {
            $rows[] = [btn(L('🔙 لیست بازی‌ها', '🔙 Games list'), GamesMenu::P . ':back', null)];
        }
        return ikb($rows);
    }

    public static function replayKeyboard(string $prefix): array
    {
        return ikb([[btn(L('🔁 بازی دوباره', '🔁 Play again'), "{$prefix}:replay", 'success')]]);
    }

    public static function cancelRow(string $prefix): array
    {
        return [btn(L('✖️ لغو بازی', '✖️ Cancel game'), "{$prefix}:cancel", 'danger')];
    }

    public static function controlRow(array $s, string $prefix): array
    {
        if (($s['mode'] ?? '') === 'pvp' && empty($s['p2'])) {
            return self::cancelRow($prefix);
        }
        return [btn(L('🏳 تسلیم', '🏳 Resign'), "{$prefix}:resign", 'danger')];
    }

    public static function resignNote(array $s): string
    {
        return '';
    }

    public static function resignLine(array $s): string
    {
        $loser  = (int) ($s['resigned'] ?? 0) === 1 ? $s['p1'] : ($s['p2'] ?? null);
        $winner = (int) ($s['resigned'] ?? 0) === 1 ? ($s['p2'] ?? null) : $s['p1'];
        return '🏳 ' . self::name($loser) . L(' تسلیم شد؛ 🏆 <b>', ' resigned; 🏆 <b>') . self::name($winner) . L(' برد!</b>', ' wins!</b>');
    }

    public static function common(array &$s, array $cq, string $data, string $prefix, callable $onMode, callable $onReplay, callable $renderCancel, ?callable $onResign = null): bool
    {
        $tg  = App::tg();
        $uid = (int) $cq['from']['id'];

        if ($data === "{$prefix}:resign" && $onResign !== null) {
            if (!self::isPlayer($s, $uid)) {
                $tg->alert($cq, L('🚫 تو این بازی نیستی.', '🚫 You are not in this game.'));
                return true;
            }
            if (($s['status'] ?? '') !== 'playing') {
                $tg->answer($cq, L('⌛️ این بازی تموم شده', '⌛️ This game is over'));
                return true;
            }
            $asked = (int) ($s['resign_ask'][(string) $uid] ?? 0);
            if (time() - $asked > 15) {
                $s['resign_ask'] = [(string) $uid => time()];
                $onResign(false);
                $tg->answer($cq, L("🏳 مطمئنی؟\nبرای تسلیم تا ۱۵ ثانیه دیگه دوباره بزن.", "🏳 Are you sure?\nTap again within 15 seconds to resign."));
                return true;
            }
            unset($s['resign_ask']);
            $s['status']   = 'over';
            $s['resigned'] = self::isCreator($s, $uid) ? 1 : 2;
            $onResign(true);
            $tg->answer($cq, L('🏳 تسلیم شدی', '🏳 You resigned'));
            return true;
        }

        if ($data === "{$prefix}:replay") {
            if (!self::isPlayer($s, $uid)) {
                $tg->alert($cq, L("🔒 فقط بازیکن‌های همین بازی\nمی‌تونن دوباره شروعش کنن.", "🔒 Only the players of this game\ncan start it again."));
                return true;
            }
            $onReplay();
            $tg->answer($cq, L('🔁 بزن بریم!', '🔁 Let’s go!'));
            return true;
        }

        if (str_starts_with($data, "{$prefix}:mode:")) {
            if (($s['status'] ?? '') !== 'mode') {
                $tg->answer($cq, L('⏳ بازی شروع شده', '⏳ The game has already started'));
                return true;
            }
            if (!self::isCreator($s, $uid)) {
                $tg->alert($cq, L('🔒 حالت بازی رو فقط سازنده انتخاب می‌کنه.', '🔒 Only the creator can pick the game mode.'));
                return true;
            }
            $onMode(substr($data, strlen("{$prefix}:mode:")));
            $tg->answer($cq);
            return true;
        }

        if ($data === "{$prefix}:cancel") {
            if (!self::isPlayer($s, $uid)) {
                $tg->alert($cq, L('🚫 فقط بازیکن‌ها می‌تونن بازی رو لغو کنن.', '🚫 Only the players can cancel the game.'));
                return true;
            }
            if (($s['status'] ?? '') === 'over') {
                $tg->answer($cq);
                return true;
            }
            $s['status'] = 'over';
            $renderCancel(bidi(h(userName($cq['from']))));
            $tg->answer($cq, L('بازی لغو شد', 'Game cancelled'));
            return true;
        }
        return false;
    }
}
