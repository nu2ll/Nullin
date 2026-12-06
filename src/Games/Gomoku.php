<?php

final class Gomoku
{
    private const P    = 'gmk';
    private const SIZE = 8;
    private const WIN  = 5;
    private const MARK = ['X' => '⚫', 'O' => '⚪', '' => '➕'];
    private const DIRS = [[0, 1], [1, 0], [1, 1], [1, -1]];
    private const SLIP = 40;
    private const BOT_THINK = [1200, 2200];
    private const BIG  = 2000000;
    private const MATE = 1000000;
    private const T    = [0, 1, 10, 120, 1500, 100000];
    private const H    = [1, 8, 60, 500, 5000];

    private static array $wins     = [];
    private static array $cellWins = [];
    private static array $near     = [];
    private static array $zob      = [];
    private static array $bd       = [];
    private static array $cnt      = [[], []];
    private static array $nb       = [];
    private static array $tt       = [];
    private static array $hist     = [];
    private static array $kill     = [];
    private static array $n3       = [0, 0];
    private static int $score      = 0;
    private static int $hash       = 0;
    private static int $filled     = 0;
    private static int $nodes      = 0;
    private static float $deadline = 0.0;
    private static bool $timeout   = false;

    private static function wv(int $a, int $b): int
    {
        return $b === 0 ? self::T[$a] : ($a === 0 ? -self::T[$b] : 0);
    }

    private static function init(): void
    {
        if (self::$wins) {
            return;
        }
        $n = self::SIZE;
        foreach (self::DIRS as [$dr, $dc]) {
            for ($r = 0; $r < $n; $r++) {
                for ($c = 0; $c < $n; $c++) {
                    $er = $r + $dr * (self::WIN - 1);
                    $ec = $c + $dc * (self::WIN - 1);
                    if ($er < 0 || $er >= $n || $ec < 0 || $ec >= $n) {
                        continue;
                    }
                    $w = [];
                    for ($k = 0; $k < self::WIN; $k++) {
                        $w[] = ($r + $dr * $k) * $n + $c + $dc * $k;
                    }
                    self::$wins[] = $w;
                }
            }
        }
        for ($i = 0; $i < $n * $n; $i++) {
            self::$cellWins[$i]    = [];
            self::$near[$i]        = [];
            self::$zob[$i * 2]     = (mt_rand() << 31) ^ mt_rand();
            self::$zob[$i * 2 + 1] = (mt_rand() << 31) ^ mt_rand();
        }
        foreach (self::$wins as $id => $w) {
            foreach ($w as $cell) {
                self::$cellWins[$cell][] = $id;
            }
        }
        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                for ($dr = -2; $dr <= 2; $dr++) {
                    for ($dc = -2; $dc <= 2; $dc++) {
                        $rr = $r + $dr;
                        $cc = $c + $dc;
                        if (($dr === 0 && $dc === 0) || $rr < 0 || $rr >= $n || $cc < 0 || $cc >= $n) {
                            continue;
                        }
                        self::$near[$r * $n + $c][] = $rr * $n + $cc;
                    }
                }
            }
        }
    }

    private static function play(int $i, int $p): void
    {
        self::$bd[$i] = $p;
        self::$hash  ^= self::$zob[$i * 2 + $p];
        self::$filled++;
        foreach (self::$cellWins[$i] as $w) {
            $c0 = self::$cnt[0][$w];
            $c1 = self::$cnt[1][$w];
            $old = self::wv($c0, $c1);
            $b0  = $c0 === 3 && $c1 === 0 ? 1 : 0;
            $b1  = $c1 === 3 && $c0 === 0 ? 1 : 0;
            if ($p === 0) {
                $c0++;
            } else {
                $c1++;
            }
            self::$score += self::wv($c0, $c1) - $old;
            self::$n3[0] += ($c0 === 3 && $c1 === 0 ? 1 : 0) - $b0;
            self::$n3[1] += ($c1 === 3 && $c0 === 0 ? 1 : 0) - $b1;
            self::$cnt[$p][$w]++;
        }
        foreach (self::$near[$i] as $j) {
            self::$nb[$j]++;
        }
    }

    private static function undo(int $i, int $p): void
    {
        self::$bd[$i] = -1;
        self::$hash  ^= self::$zob[$i * 2 + $p];
        self::$filled--;
        foreach (self::$cellWins[$i] as $w) {
            $c0 = self::$cnt[0][$w];
            $c1 = self::$cnt[1][$w];
            $old = self::wv($c0, $c1);
            $b0  = $c0 === 3 && $c1 === 0 ? 1 : 0;
            $b1  = $c1 === 3 && $c0 === 0 ? 1 : 0;
            if ($p === 0) {
                $c0--;
            } else {
                $c1--;
            }
            self::$score += self::wv($c0, $c1) - $old;
            self::$n3[0] += ($c0 === 3 && $c1 === 0 ? 1 : 0) - $b0;
            self::$n3[1] += ($c1 === 3 && $c0 === 0 ? 1 : 0) - $b1;
            self::$cnt[$p][$w]--;
        }
        foreach (self::$near[$i] as $j) {
            self::$nb[$j]--;
        }
    }

    private static function load(array $b): void
    {
        self::init();
        $n = self::SIZE * self::SIZE;
        $z = array_fill(0, count(self::$wins), 0);
        self::$bd     = array_fill(0, $n, -1);
        self::$nb     = array_fill(0, $n, 0);
        self::$hist   = array_fill(0, $n, 0);
        self::$kill   = [];
        self::$cnt    = [$z, $z];
        self::$n3     = [0, 0];
        self::$score  = 0;
        self::$hash   = 0;
        self::$filled = 0;
        foreach ($b as $i => $m) {
            if ($m !== '') {
                self::play((int) $i, $m === 'O' ? 0 : 1);
            }
        }
    }

    private static function threats(int $p): array
    {
        $o   = 1 - $p;
        $out = [];
        foreach (self::$wins as $id => $w) {
            if (self::$cnt[$p][$id] === 4 && self::$cnt[$o][$id] === 0) {
                foreach ($w as $cell) {
                    if (self::$bd[$cell] === -1) {
                        $out[$cell] = true;
                    }
                }
            }
        }
        return array_keys($out);
    }

    private static function pure(int $p, int $k): array
    {
        $o   = 1 - $p;
        $out = [];
        foreach (self::$wins as $id => $w) {
            if (self::$cnt[$p][$id] === $k && self::$cnt[$o][$id] === 0) {
                foreach ($w as $cell) {
                    if (self::$bd[$cell] === -1) {
                        $out[$cell] = true;
                    }
                }
            }
        }
        return array_keys($out);
    }

    private static function doubleThreat(int $p): bool
    {
        foreach (self::pure($p, 3) as $x) {
            self::play($x, $p);
            $n = count(self::threats($p));
            self::undo($x, $p);
            if ($n >= 2) {
                return true;
            }
        }
        return false;
    }

    private static function evaluate(int $m): int
    {
        return ($m === 0 ? 1 : -1) * (self::$score + 3 * (self::$n3[0] * self::$n3[0] - self::$n3[1] * self::$n3[1]));
    }

    private static function candidates(int $m, int $limit): array
    {
        $o  = 1 - $m;
        $sc = [];
        foreach (self::$bd as $i => $v) {
            if ($v !== -1 || self::$nb[$i] === 0) {
                continue;
            }
            $s = min(intdiv(self::$hist[$i], 8), 300);
            foreach (self::$cellWins[$i] as $w) {
                $cm = self::$cnt[$m][$w];
                $co = self::$cnt[$o][$w];
                if ($co === 0) {
                    $s += self::H[$cm];
                }
                if ($cm === 0) {
                    $s += intdiv(self::H[$co] * 9, 10);
                }
            }
            $sc[$i] = $s;
        }
        if (!$sc) {
            $mid = intdiv(self::SIZE - 1, 2) * self::SIZE + intdiv(self::SIZE - 1, 2);
            return self::$filled === 0 ? [$mid] : array_slice(array_keys(self::$bd, -1, true), 0, $limit);
        }
        arsort($sc);
        return array_slice(array_keys($sc), 0, $limit);
    }

    private static function negamax(int $m, int $depth, int $alpha, int $beta, int $ply): int
    {
        if ((++self::$nodes & 127) === 0 && microtime(true) > self::$deadline) {
            self::$timeout = true;
        }
        if (self::$timeout) {
            return 0;
        }
        if (self::threats($m)) {
            return self::MATE - $ply;
        }
        $to  = self::threats(1 - $m);
        $cnt = count($to);
        if ($cnt > 1) {
            return $ply + 1 - self::MATE;
        }
        if (self::$filled >= self::SIZE * self::SIZE) {
            return 0;
        }
        $forced = $cnt === 1;
        if (($depth <= 0 && !$forced) || $ply > 40) {
            return self::evaluate($m);
        }
        $key       = self::$hash;
        $ttMove    = -1;
        $alphaOrig = $alpha;
        if (isset(self::$tt[$key])) {
            [$d, $v, $f, $mv] = self::$tt[$key];
            $ttMove = $mv;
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
        $cands = $forced ? [$to[0]] : self::candidates($m, $depth >= 4 ? 8 : ($depth >= 2 ? 10 : 12));
        if (!$forced) {
            $first = [];
            foreach ([$ttMove, self::$kill[$ply][0] ?? -1, self::$kill[$ply][1] ?? -1] as $p0) {
                if ($p0 >= 0 && !in_array($p0, $first, true) && in_array($p0, $cands, true)) {
                    $first[] = $p0;
                }
            }
            if ($first) {
                $cands = array_values(array_unique(array_merge($first, $cands)));
            }
        }
        $best     = -self::BIG;
        $bestMove = $cands[array_key_first($cands)];
        $next     = $forced ? $depth : $depth - 1;
        foreach ($cands as $c) {
            self::play($c, $m);
            $v = -self::negamax(1 - $m, $next, -$beta, -$alpha, $ply + 1);
            self::undo($c, $m);
            if (self::$timeout) {
                return 0;
            }
            if ($v > $best) {
                $best     = $v;
                $bestMove = $c;
            }
            if ($v > $alpha) {
                $alpha = $v;
            }
            if ($alpha >= $beta) {
                self::$hist[$c] += max(1, $depth) * max(1, $depth);
                if ((self::$kill[$ply][0] ?? -1) !== $c) {
                    self::$kill[$ply][1] = self::$kill[$ply][0] ?? -1;
                    self::$kill[$ply][0] = $c;
                }
                break;
            }
        }
        if (abs($best) < self::MATE - 1000) {
            if (count(self::$tt) > 200000) {
                self::$tt = [];
            }
            self::$tt[$key] = [$depth, $best, $best <= $alphaOrig ? 2 : ($best >= $beta ? 1 : 0), $bestMove];
        }
        return $best;
    }

    private static function chase(int $a, int $d, bool $three): ?int
    {
        if ((++self::$nodes & 63) === 0 && microtime(true) > self::$deadline) {
            self::$timeout = true;
        }
        if (self::$timeout) {
            return null;
        }
        $o  = 1 - $a;
        $tw = self::threats($a);
        if ($tw) {
            return $tw[0];
        }
        if ($d <= 0) {
            return null;
        }
        $to = self::threats($o);
        if (count($to) > 1) {
            return null;
        }
        if ($to) {
            $cands = [$to[0]];
        } else {
            $cands = self::pure($a, 3);
            if ($three) {
                $cands = array_values(array_unique(array_merge($cands, self::pure($a, 2))));
            }
        }
        foreach ($cands as $c) {
            self::play($c, $a);
            $ta = self::threats($a);
            $n  = count($ta);
            if ($n > 1) {
                self::undo($c, $a);
                return $c;
            }
            if ($n === 1) {
                self::play($ta[0], $o);
                $r = self::chase($a, $d - 1, $three);
                self::undo($ta[0], $o);
                self::undo($c, $a);
                if (self::$timeout) {
                    return null;
                }
                if ($r !== null) {
                    return $c;
                }
                continue;
            }
            if ($three && self::doubleThreat($a)) {
                $answers = array_values(array_unique(array_merge(self::pure($a, 3), self::pure($o, 3))));
                $all     = true;
                foreach ($answers as $x) {
                    self::play($x, $o);
                    $r = self::chase($a, $d - 1, true);
                    self::undo($x, $o);
                    if (self::$timeout) {
                        self::undo($c, $a);
                        return null;
                    }
                    if ($r === null) {
                        $all = false;
                        break;
                    }
                }
                if ($all) {
                    self::undo($c, $a);
                    return $c;
                }
            }
            self::undo($c, $a);
        }
        return null;
    }

    private static function budget(float $t): void
    {
        self::$timeout  = false;
        self::$deadline = microtime(true) + $t;
    }

    private static function attack(int $a, int $vcf, int $vct, float $think, float $share): ?int
    {
        self::budget($think * $share * 0.4);
        $r = self::chase($a, $vcf, false);
        if ($r !== null && !self::$timeout) {
            return $r;
        }
        self::budget($think * $share * 0.6);
        $r = self::chase($a, $vct, true);
        return $r !== null && !self::$timeout ? $r : null;
    }

    private static function book(array $b): ?int
    {
        $stone = array_search('X', $b, true);
        if ($stone === false) {
            return null;
        }
        $n       = self::SIZE;
        $lo      = intdiv($n - 1, 2);
        $centers = [$lo * $n + $lo, $lo * $n + $lo + 1, ($lo + 1) * $n + $lo, ($lo + 1) * $n + $lo + 1];
        $opts    = array_values(array_diff($centers, [$stone]));
        if (!in_array($stone, $centers, true)) {
            $r    = intdiv($stone, $n);
            $c    = $stone % $n;
            $dist = [];
            foreach ($opts as $k => $cell) {
                $dist[$k] = abs(intdiv($cell, $n) - $r) + abs($cell % $n - $c);
            }
            $min  = min($dist);
            $opts = array_values(array_intersect_key($opts, array_filter($dist, static fn($d) => $d === $min)));
        }
        return $opts[array_rand($opts)];
    }

    private static function botMove(array $b): int
    {
        self::load($b);
        $now = self::threats(0);
        if ($now) {
            return $now[0];
        }
        $block = self::threats(1);
        if ($block) {
            return $block[0];
        }
        if (self::$filled === 1) {
            $bk = self::book($b);
            if ($bk !== null) {
                return $bk;
            }
        }
        if (random_int(1, 100) <= self::SLIP) {
            $top = self::candidates(0, 6);
            return $top[array_rand($top)];
        }

        $think       = random_int(self::BOT_THINK[0], self::BOT_THINK[1]) / 1000;
        self::$tt    = [];
        self::$nodes = 0;
        $win         = self::attack(0, 10, 6, $think, 0.25);
        if ($win !== null) {
            return $win;
        }

        $cands  = self::candidates(0, 16);
        $danger = self::attack(1, 8, 6, $think, 0.25) !== null;
        if ($danger) {
            self::budget($think * 0.2);
            $safe = [];
            foreach ($cands as $c) {
                self::play($c, 0);
                $r = self::chase(1, 8, false);
                if ($r === null && !self::$timeout) {
                    $r = self::chase(1, 6, true);
                }
                self::undo($c, 0);
                if (self::$timeout) {
                    break;
                }
                if ($r === null) {
                    $safe[] = $c;
                }
            }
            if ($safe) {
                $cands = $safe;
            }
        }

        self::budget($think * 0.3);
        $pick = $cands[0];
        for ($depth = 1; $depth <= 16; $depth++) {
            $alpha = -self::BIG;
            $top   = null;
            foreach ($cands as $c) {
                self::play($c, 0);
                $v = -self::negamax(1, $depth - 1, -self::BIG, -$alpha, 1);
                self::undo($c, 0);
                if (self::$timeout) {
                    break 2;
                }
                if ($top === null || $v > $alpha) {
                    $alpha = $v;
                    $top   = $c;
                }
            }
            $pick  = $top;
            $cands = array_values(array_unique(array_merge([$top], $cands)));
            if (abs($alpha) >= self::MATE - 1000) {
                break;
            }
        }
        return $pick;
    }

    public static function intro(): string
    {
        return titled(L(
            "<b>⚫ گوموکو</b>\n\nپنج‌تا سنگ هم‌رنگ پشت سر هم بچین؛\nافقی، عمودی یا اریب!\n\nحالت بازی رو انتخاب کن:",
            "<b>⚫ Gomoku</b>\n\nLine up five stones of your color;\nhorizontally, vertically or diagonally!\n\nPick a game mode:"
        ));
    }

    public static function modeKeyboard(): array
    {
        return GameKit::modeKeyboard(self::P);
    }

    /** @return array{0: ?string, 1: int[]} [winner mark | 'draw' | null, winning cells] */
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
            . '⚫ ' . GameKit::name(GameKit::pieceP($s, 1), L('❔ منتظر حریف', '❔ Waiting for opponent')) . '  vs  ⚪ ' . GameKit::name(GameKit::pieceP($s, 2), L('❔ منتظر حریف', '❔ Waiting for opponent')) . "\n" . divider() . "\n";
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
                : ($w === 'draw' ? L('🤝 <b>بازی مساوی شد!</b>', '🤝 <b>It’s a draw!</b>') : '🏆 <b>' . GameKit::name(GameKit::pieceP($s, $w === 'X' ? 1 : 2)) . L(' برد!</b>', ' wins!</b>'));
            GameKit::edit($imid, self::header($s) . $end, self::board($s['board'], false, $s));
            return;
        }
        $ts   = $s['turn'] === 'X' ? 1 : 2;
        $turn = ($ts === 1 ? '⚫ ' : '⚪ ') . GameKit::name(GameKit::pieceP($s, $ts), L('هر کی اول بزنه', 'Whoever taps first'));
        GameKit::edit($imid, self::header($s) . ($note ?? L("👉 نوبت: {$turn}", "👉 Turn: {$turn}")) . GameKit::resignNote($s), self::board($s['board'], true, $s));
    }

    /** The bot plays whichever stone it was dealt (black when sides are swapped, otherwise white). */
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
        $t0 = microtime(true);
        if (!in_array($bot, $s['board'], true) && !in_array($hum, $s['board'], true)) {
            // Opening move on an empty board: one of the four central points.
            $lo = intdiv(self::SIZE - 1, 2);
            $mv = [$lo * self::SIZE + $lo, $lo * self::SIZE + $lo + 1, ($lo + 1) * self::SIZE + $lo, ($lo + 1) * self::SIZE + $lo + 1][random_int(0, 3)];
        } else {
            $mv = self::botMove($bot === 'O' ? $s['board'] : GameKit::mirror($s['board'], 'X', 'O'));
        }
        $left = random_int(self::BOT_THINK[0], self::BOT_THINK[1]) / 1000 - (microtime(true) - $t0);
        if ($left > 0) {
            usleep((int) ($left * 1000000));
        }
        $s = GameKit::load($imid);
        if ($s === null || ($s['status'] ?? '') !== 'playing') {
            return;
        }
        $s['board'][$mv] = $bot;
        $s['last']       = $mv;
        $s['turn']       = $hum;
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
                $s['board']  = array_fill(0, self::SIZE * self::SIZE, '');
                $s['turn']   = 'X';
                $s['last']   = -1;
                $s['swap']   = GameKit::roll();
                if ($s['swap']) {
                    $s['turn'] = 'O'; // creator holds white but still plays first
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
        $s['last']      = $i;
        unset($s['resign_ask']);

        if ($s['mode'] === 'bot' && self::winner($s['board'])[0] === null) {
            self::botTurn($imid, $s, $cq);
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
