<?php

final class ConnectFour
{
    private const P    = 'c4';
    private const ROWS = 6;
    private const COLS = 7;
    private const DISC = ['R' => '🔴', 'Y' => '🟡', '' => '⚪'];

    public static function intro(): string
    {
        return titled(L("<b>🔴 دوز سکه‌ای</b>\n\nچهارتا هم‌رنگ پشت سر هم بچین!\n\nحالت بازی رو انتخاب کن:", "<b>🔴 Connect Four</b>\n\nLine up four discs of your color!\n\nPick a game mode:"));
    }

    public static function modeKeyboard(): array
    {
        return GameKit::modeKeyboard(self::P);
    }

    private static function drop(array $b, int $col): ?int
    {
        for ($r = self::ROWS - 1; $r >= 0; $r--) {
            if ($b[$r * self::COLS + $col] === '') {
                return $r;
            }
        }
        return null;
    }

    private static function winner(array $b): array
    {
        foreach ([[0, 1], [1, 0], [1, 1], [1, -1]] as [$dr, $dc]) {
            for ($r = 0; $r < self::ROWS; $r++) {
                for ($c = 0; $c < self::COLS; $c++) {
                    $m = $b[$r * self::COLS + $c];
                    if ($m === '') {
                        continue;
                    }
                    $cells = [$r * self::COLS + $c];
                    for ($k = 1; $k < 4; $k++) {
                        $rr = $r + $dr * $k;
                        $cc = $c + $dc * $k;
                        if ($rr < 0 || $rr >= self::ROWS || $cc < 0 || $cc >= self::COLS || $b[$rr * self::COLS + $cc] !== $m) {
                            continue 2;
                        }
                        $cells[] = $rr * self::COLS + $cc;
                    }
                    return [$m, $cells];
                }
            }
        }
        return [in_array('', $b, true) ? null : 'draw', []];
    }

    private static function validCols(array $b): array
    {
        return array_values(array_filter(range(0, self::COLS - 1), static fn($c) => $b[$c] === ''));
    }

    private const SLIP  = 40;
    private const BOT_THINK = [1200, 2200];
    private const ORDER = [3, 2, 4, 1, 5, 0, 6];

    private static array $tt      = [];
    private static array $windows = [];
    private static float $deadline = 0.0;
    private static int $nodes      = 0;
    private static bool $timeout   = false;

    private static function popc(int $x): int
    {
        $n = 0;
        while ($x) {
            $x &= $x - 1;
            $n++;
        }
        return $n;
    }

    private static function four(int $p): bool
    {
        $m = $p & ($p >> 7);
        if ($m & ($m >> 14)) {
            return true;
        }
        $m = $p & ($p >> 6);
        if ($m & ($m >> 12)) {
            return true;
        }
        $m = $p & ($p >> 8);
        if ($m & ($m >> 16)) {
            return true;
        }
        $m = $p & ($p >> 1);
        return (bool) ($m & ($m >> 2));
    }

    private static function windows(): array
    {
        if (self::$windows) {
            return self::$windows;
        }
        foreach ([[1, 0], [0, 1], [1, 1], [1, -1]] as [$dc, $dr]) {
            for ($c = 0; $c < self::COLS; $c++) {
                for ($r = 0; $r < self::ROWS; $r++) {
                    $ec = $c + 3 * $dc;
                    $er = $r + 3 * $dr;
                    if ($ec < 0 || $ec >= self::COLS || $er < 0 || $er >= self::ROWS) {
                        continue;
                    }
                    $w = 0;
                    for ($k = 0; $k < 4; $k++) {
                        $w |= 1 << (($c + $k * $dc) * 7 + $r + $k * $dr);
                    }
                    self::$windows[] = $w;
                }
            }
        }
        return self::$windows;
    }

    private static function evaluate(int $pos, int $mask): int
    {
        $opp   = $pos ^ $mask;
        $score = 3 * (self::popc(($pos >> 21) & 63) - self::popc(($opp >> 21) & 63));
        foreach (self::windows() as $w) {
            $a = $w & $pos;
            $b = $w & $opp;
            if ($a && !$b) {
                $n      = self::popc($a);
                $score += $n === 3 ? 5 : ($n === 2 ? 2 : 0);
            } elseif ($b && !$a) {
                $n      = self::popc($b);
                $score -= $n === 3 ? 5 : ($n === 2 ? 2 : 0);
            }
        }
        return $score;
    }

    private static function negamax(int $pos, int $mask, int $moves, int $depth, int $alpha, int $beta): int
    {
        if ((++self::$nodes & 1023) === 0 && microtime(true) > self::$deadline) {
            self::$timeout = true;
        }
        if (self::$timeout) {
            return 0;
        }
        if ($moves >= self::ROWS * self::COLS) {
            return 0;
        }
        $cols = [];
        foreach (self::ORDER as $c) {
            $top = 1 << ($c * 7 + 5);
            if ($mask & $top) {
                continue;
            }
            $drop = ($mask + (1 << ($c * 7))) & (63 << ($c * 7));
            if (self::four($pos | $drop)) {
                return 1000 - $moves;
            }
            $cols[] = $c;
        }
        if (!$cols) {
            return 0;
        }
        if ($depth <= 0) {
            return self::evaluate($pos, $mask);
        }
        $key       = $pos + $mask;
        $alphaOrig = $alpha;
        if (isset(self::$tt[$key])) {
            [$d, $v, $f] = self::$tt[$key];
            if ($d >= $depth) {
                if ($f === 0) {
                    return $v;
                }
                if ($f === 1) {
                    $alpha = max($alpha, $v);
                } else {
                    $beta = min($beta, $v);
                }
                if ($alpha >= $beta) {
                    return $v;
                }
            }
        }
        $best = -100000;
        foreach ($cols as $c) {
            $v = -self::negamax($pos ^ $mask, $mask | ($mask + (1 << ($c * 7))), $moves + 1, $depth - 1, -$beta, -$alpha);
            if (self::$timeout) {
                return 0;
            }
            if ($v > $best) {
                $best = $v;
            }
            if ($v > $alpha) {
                $alpha = $v;
            }
            if ($alpha >= $beta) {
                break;
            }
        }
        if (count(self::$tt) > 200000) {
            self::$tt = [];
        }
        self::$tt[$key] = [$depth, $best, $best <= $alphaOrig ? 2 : ($best >= $beta ? 1 : 0)];
        return $best;
    }

    private static function botMove(array $b): int
    {
        $bot  = 0;
        $hum  = 0;
        $used = 0;
        foreach ($b as $i => $m) {
            if ($m === '') {
                continue;
            }
            $bit   = 1 << (($i % self::COLS) * 7 + (self::ROWS - 1 - intdiv($i, self::COLS)));
            $used |= $bit;
            if ($m === 'Y') {
                $bot |= $bit;
            } else {
                $hum |= $bit;
            }
        }
        $cols  = self::validCols($b);
        $moves = self::popc($used);
        $must  = false;
        foreach ($cols as $c) {
            $drop = ($used + (1 << ($c * 7))) & (63 << ($c * 7));
            if (self::four($bot | $drop)) {
                return $c;
            }
            if (self::four($hum | $drop)) {
                $must = true;
            }
        }
        if (!$must && random_int(1, 100) <= self::SLIP) {
            return $cols[array_rand($cols)];
        }

        self::$tt       = [];
        self::$nodes    = 0;
        self::$timeout  = false;
        self::$deadline = microtime(true) + random_int(self::BOT_THINK[0], self::BOT_THINK[1]) / 1000;
        $pick           = $cols[0];
        $order          = array_values(array_intersect(self::ORDER, $cols));
        for ($depth = 1; $depth <= self::ROWS * self::COLS - $moves; $depth++) {
            $alpha = -100000;
            $top   = $order[0];
            foreach ($order as $c) {
                $v = -self::negamax($hum, $used | ($used + (1 << ($c * 7))), $moves + 1, $depth - 1, -100000, -$alpha);
                if (self::$timeout) {
                    break 2;
                }
                if ($v > $alpha) {
                    $alpha = $v;
                    $top   = $c;
                }
            }
            $pick  = $top;
            $order = array_values(array_unique(array_merge([$top], $order)));
            if (abs($alpha) >= 900) {
                break;
            }
        }
        return $pick;
    }

    private static function board(array $b, bool $active, array $s = []): array
    {
        [, $win] = self::winner($b);
        $rows    = [];
        for ($r = 0; $r < self::ROWS; $r++) {
            $row = [];
            for ($c = 0; $c < self::COLS; $c++) {
                $i     = $r * self::COLS + $c;
                $row[] = btn(self::DISC[$b[$i]], $active ? self::P . ":col:{$c}" : 'noop', in_array($i, $win, true) ? 'success' : null);
            }
            $rows[] = $row;
        }
        $rows[] = $active ? GameKit::controlRow($s, self::P) : [btn(L('🔁 بازی دوباره', '🔁 Play again'), self::P . ':replay', 'success')];
        return ikb($rows);
    }

    private static function header(array $s): string
    {
        return '<b>' . L('🔴 دوز سکه‌ای', '🔴 Connect Four') . '</b> · ' . ($s['mode'] === 'bot' ? L('با ربات', 'Vs bot') : L('دو نفره', 'Two players')) . "\n" . divider() . "\n"
            . '🔴 ' . GameKit::name(GameKit::pieceP($s, 1), L('❔ منتظر حریف', '❔ Waiting for opponent')) . '  vs  🟡 ' . GameKit::name(GameKit::pieceP($s, 2), L('❔ منتظر حریف', '❔ Waiting for opponent')) . "\n" . divider() . "\n";
    }

    private static function thinking(): string
    {
        return L('🤖 نالین داره فکر می‌کنه...', '🤖 Nullin is thinking...');
    }

    private static function render(string $imid, array $s, ?string $note = null): void
    {
        $tg = App::tg();
        if ($s['status'] === 'over') {
            [$w] = self::winner($s['board']);
            $end = !empty($s['resigned']) ? GameKit::resignLine($s)
                : ($w === 'draw' ? L('🤝 <b>بازی مساوی شد!</b>', '🤝 <b>It’s a draw!</b>') : '🏆 <b>' . GameKit::name(GameKit::pieceP($s, $w === 'R' ? 1 : 2)) . L(' برد!</b>', ' wins!</b>'));
            GameKit::edit($imid, self::header($s) . $end, self::board($s['board'], false));
            return;
        }
        $ts   = $s['turn'] === 'R' ? 1 : 2;
        $turn = ($ts === 1 ? '🔴 ' : '🟡 ') . GameKit::name(GameKit::pieceP($s, $ts), L('هر کی اول بزنه', 'Whoever taps first'));
        GameKit::edit($imid, self::header($s) . ($note ?? L("👉 نوبت: {$turn}\n<i>روی هر خونه‌ی یه ستون بزنی،\nسکه میفته اون ستون.</i>", "👉 Turn: {$turn}\n<i>Tap any cell in a column\nand the disc drops into that column.</i>")) . GameKit::resignNote($s), self::board($s['board'], true, $s));
    }

    /** The bot plays whichever disc it was dealt (red when sides are swapped, otherwise yellow). */
    private static function botTurn(string $imid, array $s, ?array $cq): void
    {
        $tg  = App::tg();
        $bot = GameKit::botPiece($s) === 1 ? 'R' : 'Y';
        $hum = $bot === 'R' ? 'Y' : 'R';
        $s['turn'] = $bot;
        GameKit::save($imid, $s);
        self::render($imid, $s, self::thinking());
        if ($cq !== null) {
            $tg->answer($cq);
        }
        $t0   = microtime(true);
        $view = $bot === 'Y' ? $s['board'] : GameKit::mirror($s['board'], 'R', 'Y');
        $bc   = self::botMove($view);
        $left = random_int(self::BOT_THINK[0], self::BOT_THINK[1]) / 1000 - (microtime(true) - $t0);
        if ($left > 0) {
            usleep((int) ($left * 1000000));
        }
        $s = GameKit::load($imid);
        if ($s === null || ($s['status'] ?? '') !== 'playing') {
            return;
        }
        $s['board'][self::drop($s['board'], $bc) * self::COLS + $bc] = $bot;
        $s['turn'] = $hum;
        if (self::winner($s['board'])[0] !== null) {
            $s['status'] = 'over';
        }
        GameKit::save($imid, $s);
        self::render($imid, $s);
    }

    public static function onCallback(array $cq, string $data, string $imid): void
    {
        $tg   = App::tg();
        $from = $cq['from'];
        $s    = GameKit::ensure($imid, self::P, $from);

        $handled = GameKit::common($s, $cq, $data, self::P,
            function (string $mode) use (&$s, $imid) {
                $s['mode']   = $mode === 'bot' ? 'bot' : 'pvp';
                $s['status'] = 'playing';
                $s['board']  = array_fill(0, self::ROWS * self::COLS, '');
                $s['turn']   = 'R';
                $s['swap']   = GameKit::roll();
                if ($s['swap']) {
                    $s['turn'] = 'Y'; // creator holds yellow but still drops first
                }
                $s['p2']     = $s['mode'] === 'bot' ? ['id' => 0, 'name' => L('🤖 نالین', '🤖 Nullin')] : null;
                GameKit::save($imid, $s);
                self::render($imid, $s);
            },
            function () use (&$s, $imid, $tg) {
                $s = GameKit::fresh(self::P, $s['p1']);
                GameKit::save($imid, $s);
                GameKit::edit($imid, self::intro(), self::modeKeyboard());
            },
            function (string $by) use (&$s, $imid, $tg) {
                GameKit::save($imid, $s);
                GameKit::edit($imid, self::header($s) . L("✖️ بازی توسط {$by} لغو شد.", "✖️ Game cancelled by {$by}."), self::board($s['board'], false));
            },
            function () use (&$s, $imid) {
                GameKit::save($imid, $s);
                self::render($imid, $s);
            }
        );
        if ($handled) {
            return;
        }

        if (!str_starts_with($data, self::P . ':col:') || ($s['status'] ?? '') !== 'playing') {
            $tg->answer($cq, L('⌛️ این بازی تموم شده', '⌛️ This game is over'));
            return;
        }
        $col = (int) substr($data, strlen(self::P . ':col:'));
        if ($col < 0 || $col >= self::COLS) {
            $tg->answer($cq);
            return;
        }

        $turnSeat = GameKit::who($s, $s['turn'] === 'R' ? 1 : 2);
        if ($s['mode'] === 'bot') {
            if (!GameKit::isCreator($s, (int) $from['id'])) {
                $tg->alert($cq, L('🚫 این بازی مال یکی دیگه‌ست؛' . "\n" . 'خودت از منو یکی بساز!', '🚫 This game belongs to someone else;' . "\n" . 'start your own from the menu!'));
                return;
            }
        } else {
            $seat = GameKit::seat($s, $from, $turnSeat);
            if ($seat === 0) {
                $tg->alert($cq, L('🚫 این بازی دو نفره پر شده.', '🚫 This two-player game is full.'));
                return;
            }
            if ($seat !== $turnSeat) {
                $tg->answer($cq, L('⏳ نوبت تو نیست', '⏳ It’s not your turn'));
                return;
            }
        }

        if ($s['mode'] === 'bot' && $turnSeat !== 1) {
            $tg->answer($cq, L('⏳ نوبت تو نیست', '⏳ It’s not your turn'));
            return;
        }

        $row = self::drop($s['board'], $col);
        if ($row === null) {
            $tg->answer($cq, L('🈵 این ستون پره', '🈵 This column is full'));
            return;
        }
        $s['board'][$row * self::COLS + $col] = $s['turn'];
        unset($s['resign_ask']);

        if ($s['mode'] === 'bot' && self::winner($s['board'])[0] === null) {
            self::botTurn($imid, $s, $cq);
            return;
        }
        if (self::winner($s['board'])[0] === null) {
            $s['turn'] = $s['turn'] === 'R' ? 'Y' : 'R';
        }
        if (self::winner($s['board'])[0] !== null) {
            $s['status'] = 'over';
        }
        GameKit::save($imid, $s);
        self::render($imid, $s);
        $tg->answer($cq);
    }
}
