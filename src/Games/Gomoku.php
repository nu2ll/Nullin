<?php

final class Gomoku
{
    private const P    = 'gmk';
    private const SIZE = 8;
    private const WIN  = 5;
    private const MARK = ['X' => '⚫', 'O' => '⚪', '' => '➕'];
    private const DIRS = [[0, 1], [1, 0], [1, 1], [1, -1]];
    private const SLIP = 15;
    private const BOT_THINK = [1200, 2200];

    public static function intro(): string
    {
        return titled(L("<b>⚫ گوموکو</b>\n\nپنج‌تا مهره‌ی هم‌رنگ پشت سر هم بچین!\n(افقی، عمودی یا مورب)\n\nحالت بازی رو انتخاب کن:", "<b>⚫ Gomoku</b>\n\nLine up five stones of your color!\n(horizontal, vertical or diagonal)\n\nPick a game mode:"));
    }

    public static function modeKeyboard(): array
    {
        return GameKit::modeKeyboard(self::P);
    }

    private static function winner(array $b): array
    {
        $n = self::SIZE;
        foreach (self::DIRS as [$dr, $dc]) {
            for ($r = 0; $r < $n; $r++) {
                for ($c = 0; $c < $n; $c++) {
                    $m = $b[$r * $n + $c];
                    if ($m === '') {
                        continue;
                    }
                    $cells = [$r * $n + $c];
                    for ($k = 1; $k < self::WIN; $k++) {
                        $rr = $r + $dr * $k;
                        $cc = $c + $dc * $k;
                        if ($rr < 0 || $rr >= $n || $cc < 0 || $cc >= $n || $b[$rr * $n + $cc] !== $m) {
                            continue 2;
                        }
                        $cells[] = $rr * $n + $cc;
                    }
                    return [$m, $cells];
                }
            }
        }
        return [in_array('', $b, true) ? null : 'draw', []];
    }

    private static function lineScore(int $count, int $open): int
    {
        if ($count >= self::WIN) {
            return 100000;
        }
        if ($count === 4) {
            return $open === 2 ? 10000 : ($open === 1 ? 1500 : 0);
        }
        if ($count === 3) {
            return $open === 2 ? 1200 : ($open === 1 ? 150 : 0);
        }
        if ($count === 2) {
            return $open === 2 ? 100 : ($open === 1 ? 10 : 0);
        }
        return $open === 2 ? 5 : 1;
    }

    private static function potential(array $b, int $i, string $m): int
    {
        $n   = self::SIZE;
        $r   = intdiv($i, $n);
        $c   = $i % $n;
        $sum = 0;
        foreach (self::DIRS as [$dr, $dc]) {
            $count = 1;
            $open  = 0;
            foreach ([1, -1] as $sg) {
                $rr = $r + $dr * $sg;
                $cc = $c + $dc * $sg;
                while ($rr >= 0 && $rr < $n && $cc >= 0 && $cc < $n && $b[$rr * $n + $cc] === $m) {
                    $count++;
                    $rr += $dr * $sg;
                    $cc += $dc * $sg;
                }
                if ($rr >= 0 && $rr < $n && $cc >= 0 && $cc < $n && $b[$rr * $n + $cc] === '') {
                    $open++;
                }
            }
            $sum += self::lineScore($count, $open);
        }
        return $sum;
    }

    private static function botMove(array $b): int
    {
        $n      = self::SIZE;
        $mid    = ($n - 1) / 2;
        $empty  = array_keys($b, '', true);
        $scored = [];
        $force  = false;
        foreach ($empty as $i) {
            $att = self::potential($b, $i, 'O');
            $def = self::potential($b, $i, 'X');
            if ($att >= 100000 || $def >= 100000) {
                $force = true;
            }
            $center     = 8 - (int) (abs(intdiv($i, $n) - $mid) + abs($i % $n - $mid));
            $scored[$i] = $att + (int) ($def * 0.9) + $center;
        }
        arsort($scored);
        if (!$force && random_int(1, 100) <= self::SLIP) {
            $top = array_slice(array_keys($scored), 0, 4);
            return $top[array_rand($top)];
        }
        $best = reset($scored);
        $ties = array_keys($scored, $best, true);
        return $ties[array_rand($ties)];
    }

    private static function board(array $b, bool $active, array $s = []): array
    {
        [, $win] = self::winner($b);
        $last    = (int) ($s['last'] ?? -1);
        $rows    = [];
        for ($r = 0; $r < self::SIZE; $r++) {
            $row = [];
            for ($c = 0; $c < self::SIZE; $c++) {
                $i     = $r * self::SIZE + $c;
                $style = in_array($i, $win, true) ? 'success' : ($i === $last ? 'primary' : null);
                $row[] = btn(self::MARK[$b[$i]], $active ? self::P . ":cell:{$i}" : 'noop', $style);
            }
            $rows[] = $row;
        }
        $rows[] = $active ? GameKit::controlRow($s, self::P) : [btn(L('🔁 بازی دوباره', '🔁 Play again'), self::P . ':replay', 'success')];
        return ikb($rows);
    }

    private static function header(array $s): string
    {
        return '<b>' . L('⚫ گوموکو', '⚫ Gomoku') . '</b> · ' . ($s['mode'] === 'bot' ? L('با ربات', 'Vs bot') : L('دو نفره', 'Two players')) . "\n" . divider() . "\n"
            . '⚫ ' . GameKit::name($s['p1']) . '  vs  ⚪ ' . GameKit::name($s['p2'] ?? null, L('❔ منتظر حریف', '❔ Waiting for opponent')) . "\n" . divider() . "\n";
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
                : ($w === 'draw' ? L('🤝 <b>بازی مساوی شد!</b>', '🤝 <b>It’s a draw!</b>') : '🏆 <b>' . GameKit::name($w === 'X' ? $s['p1'] : $s['p2']) . L(' برد!</b>', ' wins!</b>'));
            GameKit::edit($imid, self::header($s) . $end, self::board($s['board'], false, $s));
            return;
        }
        $turn = $s['turn'] === 'X' ? '⚫ ' . GameKit::name($s['p1']) : '⚪ ' . GameKit::name($s['p2'] ?? null, L('هر کی اول بزنه', 'Whoever taps first'));
        GameKit::edit($imid, self::header($s) . ($note ?? L("👉 نوبت: {$turn}", "👉 Turn: {$turn}")) . GameKit::resignNote($s), self::board($s['board'], true, $s));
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
                $s['board']  = array_fill(0, self::SIZE * self::SIZE, '');
                $s['turn']   = 'X';
                $s['last']   = -1;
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
                GameKit::edit($imid, self::header($s) . L("✖️ بازی توسط {$by} لغو شد.", "✖️ Game cancelled by {$by}."), self::board($s['board'], false, $s));
            },
            function () use (&$s, $imid) {
                GameKit::save($imid, $s);
                self::render($imid, $s);
            }
        );
        if ($handled) {
            return;
        }

        if (!str_starts_with($data, self::P . ':cell:') || ($s['status'] ?? '') !== 'playing') {
            $tg->answer($cq, L('⌛️ این بازی تموم شده', '⌛️ This game is over'));
            return;
        }
        $i = (int) substr($data, strlen(self::P . ':cell:'));
        if ($i < 0 || $i >= self::SIZE * self::SIZE) {
            $tg->answer($cq);
            return;
        }

        $turnSeat = $s['turn'] === 'X' ? 1 : 2;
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
        if ($s['mode'] === 'bot' && $s['turn'] !== 'X') {
            $tg->answer($cq, L('⏳ نوبت تو نیست', '⏳ It’s not your turn'));
            return;
        }
        if ($s['board'][$i] !== '') {
            $tg->answer($cq, L('🈵 این خونه پره', '🈵 This cell is taken'));
            return;
        }

        $s['board'][$i] = $s['turn'];
        $s['last']      = $i;
        unset($s['resign_ask']);

        if ($s['mode'] === 'bot' && self::winner($s['board'])[0] === null) {
            $s['turn'] = 'O';
            GameKit::save($imid, $s);
            self::render($imid, $s, self::thinking());
            $tg->answer($cq);
            $t0   = microtime(true);
            $mv   = self::botMove($s['board']);
            $left = random_int(self::BOT_THINK[0], self::BOT_THINK[1]) / 1000 - (microtime(true) - $t0);
            if ($left > 0) {
                usleep((int) ($left * 1000000));
            }
            $s = GameKit::load($imid);
            if ($s === null || ($s['status'] ?? '') !== 'playing') {
                return;
            }
            $s['board'][$mv] = 'O';
            $s['last']       = $mv;
            $s['turn']       = 'X';
            if (self::winner($s['board'])[0] !== null) {
                $s['status'] = 'over';
            }
            GameKit::save($imid, $s);
            self::render($imid, $s);
            return;
        }
        if (self::winner($s['board'])[0] === null) {
            $s['turn'] = $s['turn'] === 'X' ? 'O' : 'X';
        }
        if (self::winner($s['board'])[0] !== null) {
            $s['status'] = 'over';
        }
        GameKit::save($imid, $s);
        self::render($imid, $s);
        $tg->answer($cq);
    }
}
