<?php

final class TicTacToe
{
    private const P     = 'ttt';
    private const LINES = [[0, 1, 2], [3, 4, 5], [6, 7, 8], [0, 3, 6], [1, 4, 7], [2, 5, 8], [0, 4, 8], [2, 4, 6]];
    private const MARK  = ['X' => '❌', 'O' => '⭕', '' => '⬜'];

    public static function intro(): string
    {
        return titled(L("<b>⭕ دوز</b>\n\nسه‌تا پشت سر هم ببر!\n\nحالت بازی رو انتخاب کن:", "<b>⭕ Tic-Tac-Toe</b>\n\nGet three in a row!\n\nPick a game mode:"));
    }

    public static function modeKeyboard(): array
    {
        return GameKit::modeKeyboard(self::P);
    }

    public static function winner(array $b): ?string
    {
        foreach (self::LINES as [$x, $y, $z]) {
            if ($b[$x] !== '' && $b[$x] === $b[$y] && $b[$y] === $b[$z]) {
                return $b[$x];
            }
        }
        return in_array('', $b, true) ? null : 'draw';
    }

    private static function winLine(array $b): array
    {
        foreach (self::LINES as $line) {
            [$x, $y, $z] = $line;
            if ($b[$x] !== '' && $b[$x] === $b[$y] && $b[$y] === $b[$z]) {
                return $line;
            }
        }
        return [];
    }

    private const SLIP = 25;
    private const BOT_THINK = [1200, 2200];

    private static function score(array $b, string $turn, int $depth): int
    {
        $w = self::winner($b);
        if ($w === 'O') {
            return 10 - $depth;
        }
        if ($w === 'X') {
            return $depth - 10;
        }
        if ($w === 'draw') {
            return 0;
        }
        $best = $turn === 'O' ? -100 : 100;
        foreach (array_keys($b, '', true) as $c) {
            $b[$c] = $turn;
            $v     = self::score($b, $turn === 'O' ? 'X' : 'O', $depth + 1);
            $b[$c] = '';
            $best  = $turn === 'O' ? max($best, $v) : min($best, $v);
        }
        return $best;
    }

    private static function botMove(array $b): int
    {
        $empty = array_keys($b, '', true);
        $best  = [];
        $top   = -100;
        foreach ($empty as $c) {
            $copy     = $b;
            $copy[$c] = 'O';
            $v        = self::score($copy, 'X', 1);
            if ($v > $top) {
                $top  = $v;
                $best = [$c];
            } elseif ($v === $top) {
                $best[] = $c;
            }
        }
        $must = false;
        foreach ($empty as $c) {
            $copy     = $b;
            $copy[$c] = 'X';
            if (self::winner($copy) === 'X') {
                $must = true;
                break;
            }
        }
        if ($top < 9 && !$must && random_int(1, 100) <= self::SLIP) {
            return $empty[array_rand($empty)];
        }
        return $best[array_rand($best)];
    }

    private static function board(array $b, bool $active, array $s = []): array
    {
        $win  = self::winLine($b);
        $rows = [];
        for ($r = 0; $r < 3; $r++) {
            $row = [];
            for ($c = 0; $c < 3; $c++) {
                $i     = $r * 3 + $c;
                $style = in_array($i, $win, true) ? 'success' : ($b[$i] === 'X' ? 'danger' : ($b[$i] === 'O' ? 'primary' : null));
                $row[] = btn(self::MARK[$b[$i]], $active ? self::P . ":cell:{$i}" : 'noop', $style);
            }
            $rows[] = $row;
        }
        $rows[] = $active ? GameKit::controlRow($s, self::P) : [btn(L('🔁 بازی دوباره', '🔁 Play again'), self::P . ':replay', 'success')];
        return ikb($rows);
    }

    private static function header(array $s): string
    {
        return '<b>' . L('⭕ دوز', '⭕ Tic-Tac-Toe') . '</b> · ' . ($s['mode'] === 'bot' ? L('با ربات', 'Vs bot') : L('دو نفره', 'Two players')) . "\n" . divider() . "\n"
            . '❌ ' . GameKit::name(GameKit::pieceP($s, 1), L('❔ منتظر حریف', '❔ Waiting for opponent')) . '  vs  ⭕ ' . GameKit::name(GameKit::pieceP($s, 2), L('❔ منتظر حریف', '❔ Waiting for opponent')) . "\n" . divider() . "\n";
    }

    private static function thinking(): string
    {
        return L('🤖 نالین داره فکر می‌کنه...', '🤖 Nullin is thinking...');
    }

    private static function render(string $imid, array $s, ?string $note = null): void
    {
        $tg = App::tg();
        if ($s['status'] === 'over') {
            $w   = self::winner($s['board']);
            $end = !empty($s['resigned']) ? GameKit::resignLine($s)
                : ($w === 'draw' ? L('🤝 <b>بازی مساوی شد!</b>', '🤝 <b>It’s a draw!</b>') : '🏆 <b>' . GameKit::name(GameKit::pieceP($s, $w === 'X' ? 1 : 2)) . L(' برد!</b>', ' wins!</b>'));
            GameKit::edit($imid, self::header($s) . $end, self::board($s['board'], false));
            return;
        }
        $ts   = $s['turn'] === 'X' ? 1 : 2;
        $turn = ($ts === 1 ? '❌ ' : '⭕ ') . GameKit::name(GameKit::pieceP($s, $ts), L('هر کی اول بزنه', 'Whoever taps first'));
        GameKit::edit($imid, self::header($s) . ($note ?? L("👉 نوبت: {$turn}", "👉 Turn: {$turn}")) . GameKit::resignNote($s), self::board($s['board'], true, $s));
    }

    /** The bot plays whichever mark it was dealt (X when sides are swapped, otherwise O). */
    private static function botTurn(string $imid, array $s, ?array $cq): void
    {
        $tg  = App::tg();
        $bot = GameKit::botPiece($s) === 1 ? 'X' : 'O';
        $hum = $bot === 'X' ? 'O' : 'X';
        $s['turn'] = $bot;
        GameKit::save($imid, $s);
        self::render($imid, $s, self::thinking());
        if ($cq !== null) {
            $tg->answer($cq);
        }
        $t0   = microtime(true);
        $view = $bot === 'O' ? $s['board'] : GameKit::mirror($s['board'], 'X', 'O');
        $mv   = self::botMove($view);
        $left = random_int(self::BOT_THINK[0], self::BOT_THINK[1]) / 1000 - (microtime(true) - $t0);
        if ($left > 0) {
            usleep((int) ($left * 1000000));
        }
        $s = GameKit::load($imid);
        if ($s === null || ($s['status'] ?? '') !== 'playing') {
            return;
        }
        $s['board'][$mv] = $bot;
        $s['turn']       = $hum;
        if (self::winner($s['board']) !== null) {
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
                $s['board']  = array_fill(0, 9, '');
                $s['turn']   = 'X';
                $s['swap']   = GameKit::roll();
                if ($s['swap']) {
                    $s['turn'] = 'O'; // creator holds O but still clicks first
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

        if (!str_starts_with($data, self::P . ':cell:') || ($s['status'] ?? '') !== 'playing') {
            $tg->answer($cq, L('⌛️ این بازی تموم شده', '⌛️ This game is over'));
            return;
        }
        $i = (int) substr($data, strlen(self::P . ':cell:'));
        if ($i < 0 || $i > 8) {
            $tg->answer($cq);
            return;
        }

        $turnSeat = GameKit::who($s, $s['turn'] === 'X' ? 1 : 2);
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
        if ($s['board'][$i] !== '') {
            $tg->answer($cq, L('🈵 این خونه پره', '🈵 This cell is taken'));
            return;
        }

        $s['board'][$i] = $s['turn'];
        unset($s['resign_ask']);
        if ($s['mode'] === 'bot' && self::winner($s['board']) === null) {
            self::botTurn($imid, $s, $cq);
            return;
        }
        if (self::winner($s['board']) === null) {
            $s['turn'] = $s['turn'] === 'X' ? 'O' : 'X';
        }
        if (self::winner($s['board']) !== null) {
            $s['status'] = 'over';
        }
        GameKit::save($imid, $s);
        self::render($imid, $s);
        $tg->answer($cq);
    }
}
