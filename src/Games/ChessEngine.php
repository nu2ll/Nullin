<?php

final class ChessEngine
{
    public const START = 'rnbqkbnrpppppppp................................PPPPPPPPRNBQKBNR';

    private const KNIGHT = [[-2, -1], [-2, 1], [-1, -2], [-1, 2], [1, -2], [1, 2], [2, -1], [2, 1]];
    private const KING   = [[-1, -1], [-1, 0], [-1, 1], [0, -1], [0, 1], [1, -1], [1, 0], [1, 1]];
    private const DIAG   = [[-1, -1], [-1, 1], [1, -1], [1, 1]];
    private const ORTH   = [[-1, 0], [1, 0], [0, -1], [0, 1]];
    private const PROMO  = [1 => 'q', 2 => 'r', 3 => 'b', 4 => 'n'];

    public static function newState(): array
    {
        return ['b' => self::START, 't' => 'w', 'c' => 'KQkq', 'ep' => -1, 'h' => 0, 'f' => 1];
    }

    public static function color(string $p): string
    {
        if ($p === '.') {
            return '';
        }
        return ctype_upper($p) ? 'w' : 'b';
    }

    public static function move(int $from, int $to, int $promo = 0): int
    {
        return $from | ($to << 6) | ($promo << 12);
    }

    public static function from(int $m): int
    {
        return $m & 63;
    }

    public static function to(int $m): int
    {
        return ($m >> 6) & 63;
    }

    public static function promo(int $m): int
    {
        return $m >> 12;
    }

    public static function opp(string $t): string
    {
        return $t === 'w' ? 'b' : 'w';
    }

    public static function attacked(string $b, int $sq, string $by): bool
    {
        $r = intdiv($sq, 8);
        $c = $sq % 8;

        $pr   = $by === 'w' ? $r + 1 : $r - 1;
        $pawn = $by === 'w' ? 'P' : 'p';
        if ($pr >= 0 && $pr < 8) {
            if ($c > 0 && $b[$pr * 8 + $c - 1] === $pawn) {
                return true;
            }
            if ($c < 7 && $b[$pr * 8 + $c + 1] === $pawn) {
                return true;
            }
        }

        $n = $by === 'w' ? 'N' : 'n';
        foreach (self::KNIGHT as [$dr, $dc]) {
            $rr = $r + $dr;
            $cc = $c + $dc;
            if ($rr >= 0 && $rr < 8 && $cc >= 0 && $cc < 8 && $b[$rr * 8 + $cc] === $n) {
                return true;
            }
        }
        $k = $by === 'w' ? 'K' : 'k';
        foreach (self::KING as [$dr, $dc]) {
            $rr = $r + $dr;
            $cc = $c + $dc;
            if ($rr >= 0 && $rr < 8 && $cc >= 0 && $cc < 8 && $b[$rr * 8 + $cc] === $k) {
                return true;
            }
        }

        $bishop = $by === 'w' ? 'B' : 'b';
        $rook   = $by === 'w' ? 'R' : 'r';
        $queen  = $by === 'w' ? 'Q' : 'q';
        foreach ([[self::DIAG, $bishop], [self::ORTH, $rook]] as [$dirs, $slider]) {
            foreach ($dirs as [$dr, $dc]) {
                $rr = $r + $dr;
                $cc = $c + $dc;
                while ($rr >= 0 && $rr < 8 && $cc >= 0 && $cc < 8) {
                    $p = $b[$rr * 8 + $cc];
                    if ($p !== '.') {
                        if ($p === $slider || $p === $queen) {
                            return true;
                        }
                        break;
                    }
                    $rr += $dr;
                    $cc += $dc;
                }
            }
        }
        return false;
    }

    public static function kingSquare(string $b, string $color): int
    {
        $pos = strpos($b, $color === 'w' ? 'K' : 'k');
        return $pos === false ? -1 : $pos;
    }

    public static function inCheck(array $s, ?string $color = null): bool
    {
        $color ??= $s['t'];
        $k = self::kingSquare($s['b'], $color);
        return $k >= 0 && self::attacked($s['b'], $k, self::opp($color));
    }

    public static function pseudo(array $s, bool $capturesOnly = false): array
    {
        $b   = $s['b'];
        $t   = $s['t'];
        $opp = self::opp($t);
        $mv  = [];

        for ($sq = 0; $sq < 64; $sq++) {
            $p = $b[$sq];
            if ($p === '.' || self::color($p) !== $t) {
                continue;
            }
            $r = intdiv($sq, 8);
            $c = $sq % 8;
            $u = strtoupper($p);

            if ($u === 'P') {
                $d     = $t === 'w' ? -1 : 1;
                $start = $t === 'w' ? 6 : 1;
                $last  = $t === 'w' ? 0 : 7;
                $rr    = $r + $d;
                if ($rr < 0 || $rr > 7) {
                    continue;
                }
                $to = $rr * 8 + $c;
                if ($b[$to] === '.' && (!$capturesOnly || $rr === $last)) {
                    if ($rr === $last) {
                        for ($pr = 1; $pr <= 4; $pr++) {
                            $mv[] = self::move($sq, $to, $pr);
                        }
                    } else {
                        $mv[] = self::move($sq, $to);
                        $two  = ($r + 2 * $d) * 8 + $c;
                        if (!$capturesOnly && $r === $start && $b[$two] === '.') {
                            $mv[] = self::move($sq, $two);
                        }
                    }
                }
                foreach ([-1, 1] as $dc) {
                    $cc = $c + $dc;
                    if ($cc < 0 || $cc > 7) {
                        continue;
                    }
                    $to = $rr * 8 + $cc;
                    $q  = $b[$to];
                    if (($q !== '.' && self::color($q) === $opp) || $to === $s['ep']) {
                        if ($rr === $last) {
                            for ($pr = 1; $pr <= 4; $pr++) {
                                $mv[] = self::move($sq, $to, $pr);
                            }
                        } else {
                            $mv[] = self::move($sq, $to);
                        }
                    }
                }
                continue;
            }

            if ($u === 'N' || $u === 'K') {
                foreach ($u === 'N' ? self::KNIGHT : self::KING as [$dr, $dc]) {
                    $rr = $r + $dr;
                    $cc = $c + $dc;
                    if ($rr >= 0 && $rr < 8 && $cc >= 0 && $cc < 8) {
                        $q = $b[$rr * 8 + $cc];
                        if ($q === '.' ? !$capturesOnly : self::color($q) === $opp) {
                            $mv[] = self::move($sq, $rr * 8 + $cc);
                        }
                    }
                }
                if ($u === 'K' && !$capturesOnly) {
                    $cr = $s['c'];
                    if ($t === 'w' && $sq === 60) {
                        if (str_contains($cr, 'K') && $b[61] === '.' && $b[62] === '.' && $b[63] === 'R'
                            && !self::attacked($b, 60, $opp) && !self::attacked($b, 61, $opp) && !self::attacked($b, 62, $opp)) {
                            $mv[] = self::move(60, 62);
                        }
                        if (str_contains($cr, 'Q') && $b[59] === '.' && $b[58] === '.' && $b[57] === '.' && $b[56] === 'R'
                            && !self::attacked($b, 60, $opp) && !self::attacked($b, 59, $opp) && !self::attacked($b, 58, $opp)) {
                            $mv[] = self::move(60, 58);
                        }
                    } elseif ($t === 'b' && $sq === 4) {
                        if (str_contains($cr, 'k') && $b[5] === '.' && $b[6] === '.' && $b[7] === 'r'
                            && !self::attacked($b, 4, $opp) && !self::attacked($b, 5, $opp) && !self::attacked($b, 6, $opp)) {
                            $mv[] = self::move(4, 6);
                        }
                        if (str_contains($cr, 'q') && $b[3] === '.' && $b[2] === '.' && $b[1] === '.' && $b[0] === 'r'
                            && !self::attacked($b, 4, $opp) && !self::attacked($b, 3, $opp) && !self::attacked($b, 2, $opp)) {
                            $mv[] = self::move(4, 2);
                        }
                    }
                }
                continue;
            }

            $dirs = $u === 'B' ? self::DIAG : ($u === 'R' ? self::ORTH : array_merge(self::DIAG, self::ORTH));
            foreach ($dirs as [$dr, $dc]) {
                $rr = $r + $dr;
                $cc = $c + $dc;
                while ($rr >= 0 && $rr < 8 && $cc >= 0 && $cc < 8) {
                    $q = $b[$rr * 8 + $cc];
                    if ($q === '.') {
                        if (!$capturesOnly) {
                            $mv[] = self::move($sq, $rr * 8 + $cc);
                        }
                    } else {
                        if (self::color($q) === $opp) {
                            $mv[] = self::move($sq, $rr * 8 + $cc);
                        }
                        break;
                    }
                    $rr += $dr;
                    $cc += $dc;
                }
            }
        }
        return $mv;
    }

    public static function make(array $s, int $m): array
    {
        $from = $m & 63;
        $to   = ($m >> 6) & 63;
        $pr   = $m >> 12;
        $b    = $s['b'];
        $t    = $s['t'];
        $p    = $b[$from];
        $cap  = $b[$to];

        $b[$from] = '.';
        if (($p === 'P' || $p === 'p') && $to === $s['ep'] && $cap === '.') {
            $b[$t === 'w' ? $to + 8 : $to - 8] = '.';
            $cap = $t === 'w' ? 'p' : 'P';
        }
        $b[$to] = $pr ? ($t === 'w' ? strtoupper(self::PROMO[$pr]) : self::PROMO[$pr]) : $p;

        if ($p === 'K' && $from === 60) {
            if ($to === 62) {
                $b[63] = '.';
                $b[61] = 'R';
            } elseif ($to === 58) {
                $b[56] = '.';
                $b[59] = 'R';
            }
        } elseif ($p === 'k' && $from === 4) {
            if ($to === 6) {
                $b[7] = '.';
                $b[5] = 'r';
            } elseif ($to === 2) {
                $b[0] = '.';
                $b[3] = 'r';
            }
        }

        $cr = $s['c'];
        if ($cr !== '') {
            if ($p === 'K') {
                $cr = str_replace(['K', 'Q'], '', $cr);
            } elseif ($p === 'k') {
                $cr = str_replace(['k', 'q'], '', $cr);
            }
            foreach ([63 => 'K', 56 => 'Q', 7 => 'k', 0 => 'q'] as $sq => $right) {
                if ($from === $sq || $to === $sq) {
                    $cr = str_replace($right, '', $cr);
                }
            }
        }

        $pawn = $p === 'P' || $p === 'p';
        return [
            'b'  => $b,
            't'  => self::opp($t),
            'c'  => $cr,
            'ep' => ($pawn && abs($to - $from) === 16) ? intdiv($from + $to, 2) : -1,
            'h'  => ($pawn || $cap !== '.') ? 0 : $s['h'] + 1,
            'f'  => $t === 'b' ? $s['f'] + 1 : $s['f'],
        ];
    }

    public static function legal(array $s): array
    {
        $out = [];
        foreach (self::pseudo($s) as $m) {
            $n = self::make($s, $m);
            if (!self::inCheck($n, $s['t'])) {
                $out[] = $m;
            }
        }
        return $out;
    }

    public static function legalFrom(array $s, int $from): array
    {
        return array_values(array_filter(self::legal($s), static fn($m) => ($m & 63) === $from));
    }

    public static function key(array $s): string
    {
        return $s['b'] . $s['t'] . $s['c'] . $s['ep'];
    }

    public static function insufficient(string $b): bool
    {
        $pieces = preg_replace('/[.Kk]/', '', $b);
        if ($pieces === '') {
            return true;
        }
        if (strlen($pieces) === 1 && strpbrk($pieces, 'NBnb') !== false) {
            return true;
        }
        $shade = [];
        for ($i = 0; $i < 64; $i++) {
            $p = $b[$i];
            if ($p === '.' || $p === 'K' || $p === 'k') {
                continue;
            }
            if ($p !== 'B' && $p !== 'b') {
                return false;
            }
            $shade[(intdiv($i, 8) + $i % 8) % 2] = true;
        }
        return count($shade) === 1;
    }

    public static function outcome(array $s, array $repetitions = []): ?string
    {
        if (!self::legal($s)) {
            return self::inCheck($s) ? 'mate' : 'stalemate';
        }
        if (self::insufficient($s['b'])) {
            return 'material';
        }
        if ($s['h'] >= 100) {
            return 'fifty';
        }
        if (($repetitions[self::key($s)] ?? 0) >= 3) {
            return 'repetition';
        }
        return null;
    }

    public static function square(int $sq): string
    {
        return chr(97 + $sq % 8) . (8 - intdiv($sq, 8));
    }

    public static function san(array $s, int $m): string
    {
        $from = $m & 63;
        $to   = ($m >> 6) & 63;
        $pr   = $m >> 12;
        $p    = strtoupper($s['b'][$from]);
        $cap  = $s['b'][$to] !== '.' || ($p === 'P' && $to === $s['ep']);

        if ($p === 'K' && abs($to - $from) === 2) {
            $san = $to > $from ? 'O-O' : 'O-O-O';
        } elseif ($p === 'P') {
            $san = ($cap ? self::square($from)[0] . 'x' : '') . self::square($to) . ($pr ? '=' . strtoupper(self::PROMO[$pr]) : '');
        } else {
            $amb  = '';
            $same = array_filter(self::legal($s), static fn($o) => $o !== $m && (($o >> 6) & 63) === $to && strtoupper($s['b'][$o & 63]) === $p);
            if ($same) {
                $fileClash = false;
                $rankClash = false;
                foreach ($same as $o) {
                    $fileClash = $fileClash || (($o & 63) % 8 === $from % 8);
                    $rankClash = $rankClash || (intdiv($o & 63, 8) === intdiv($from, 8));
                }
                $sqName = self::square($from);
                $amb    = !$fileClash ? $sqName[0] : (!$rankClash ? $sqName[1] : $sqName);
            }
            $san = $p . $amb . ($cap ? 'x' : '') . self::square($to);
        }

        $n = self::make($s, $m);
        if (self::inCheck($n)) {
            $san .= self::legal($n) ? '+' : '#';
        }
        return $san;
    }

    private const VALUE = ['P' => 100, 'N' => 320, 'B' => 330, 'R' => 500, 'Q' => 900, 'K' => 0];

    private const PST = [
        'P' => [0, 0, 0, 0, 0, 0, 0, 0, 50, 50, 50, 50, 50, 50, 50, 50, 10, 10, 20, 30, 30, 20, 10, 10, 5, 5, 10, 25, 25, 10, 5, 5, 0, 0, 0, 20, 20, 0, 0, 0, 5, -5, -10, 0, 0, -10, -5, 5, 5, 10, 10, -20, -20, 10, 10, 5, 0, 0, 0, 0, 0, 0, 0, 0],
        'N' => [-50, -40, -30, -30, -30, -30, -40, -50, -40, -20, 0, 0, 0, 0, -20, -40, -30, 0, 10, 15, 15, 10, 0, -30, -30, 5, 15, 20, 20, 15, 5, -30, -30, 0, 15, 20, 20, 15, 0, -30, -30, 5, 10, 15, 15, 10, 5, -30, -40, -20, 0, 5, 5, 0, -20, -40, -50, -40, -30, -30, -30, -30, -40, -50],
        'B' => [-20, -10, -10, -10, -10, -10, -10, -20, -10, 0, 0, 0, 0, 0, 0, -10, -10, 0, 5, 10, 10, 5, 0, -10, -10, 5, 5, 10, 10, 5, 5, -10, -10, 0, 10, 10, 10, 10, 0, -10, -10, 10, 10, 10, 10, 10, 10, -10, -10, 5, 0, 0, 0, 0, 5, -10, -20, -10, -10, -10, -10, -10, -10, -20],
        'R' => [0, 0, 0, 0, 0, 0, 0, 0, 5, 10, 10, 10, 10, 10, 10, 5, -5, 0, 0, 0, 0, 0, 0, -5, -5, 0, 0, 0, 0, 0, 0, -5, -5, 0, 0, 0, 0, 0, 0, -5, -5, 0, 0, 0, 0, 0, 0, -5, -5, 0, 0, 0, 0, 0, 0, -5, 0, 0, 0, 5, 5, 0, 0, 0],
        'Q' => [-20, -10, -10, -5, -5, -10, -10, -20, -10, 0, 0, 0, 0, 0, 0, -10, -10, 0, 5, 5, 5, 5, 0, -10, -5, 0, 5, 5, 5, 5, 0, -5, 0, 0, 5, 5, 5, 5, 0, -5, -10, 5, 5, 5, 5, 5, 0, -10, -10, 0, 5, 0, 0, 0, 0, -10, -20, -10, -10, -5, -5, -10, -10, -20],
        'K' => [-30, -40, -40, -50, -50, -40, -40, -30, -30, -40, -40, -50, -50, -40, -40, -30, -30, -40, -40, -50, -50, -40, -40, -30, -30, -40, -40, -50, -50, -40, -40, -30, -20, -30, -30, -40, -40, -30, -30, -20, -10, -20, -20, -20, -20, -20, -20, -10, 20, 20, 0, 0, 0, 0, 20, 20, 20, 30, 10, 0, 0, 10, 30, 20],
        'E' => [-50, -40, -30, -20, -20, -30, -40, -50, -30, -20, -10, 0, 0, -10, -20, -30, -30, -10, 20, 30, 30, 20, -10, -30, -30, -10, 30, 40, 40, 30, -10, -30, -30, -10, 30, 40, 40, 30, -10, -30, -30, -10, 20, 30, 30, 20, -10, -30, -30, -30, 0, 0, 0, 0, -30, -30, -50, -30, -30, -30, -30, -30, -30, -50],
    ];

    private const MATE = 100000;
    private const BOOK = [
        'e2e4 e7e5 g1f3 b8c6 f1b5 a7a6 b5a4 g8f6 e1g1 f8e7 f1e1 b7b5 a4b3 d7d6 c2c3 e8g8',
        'e2e4 e7e5 g1f3 b8c6 f1c4 f8c5 c2c3 g8f6 d2d4 e5d4 c3d4 c5b4',
        'e2e4 e7e5 g1f3 b8c6 f1c4 g8f6 d2d3 f8c5 c2c3 d7d6',
        'e2e4 e7e5 g1f3 g8f6 f3e5 d7d6 e5f3 f6e4 d2d4 d6d5 f1d3 f8e7 e1g1 b8c6',
        'e2e4 e7e5 g1f3 b8c6 d2d4 e5d4 f3d4 g8f6 d4c6 b7c6 e4e5 d8e7 d1e2 f6d5 c2c4',
        'e2e4 e7e5 g1f3 b8c6 b1c3 g8f6 f1b5 f8b4 e1g1 e8g8 d2d3 d7d6 c1g5 b4c3 b2c3 d8e7',
        'e2e4 e7e5 g1f3 d7d6 d2d4 e5d4 f3d4 g8f6 b1c3 f8e7 f1e2 e8g8 e1g1',
        'e2e4 c7c5 g1f3 d7d6 d2d4 c5d4 f3d4 g8f6 b1c3 a7a6 c1e3 e7e5 d4b3 c8e6 f2f3 f8e7 d1d2 e8g8 e1c1 b8d7',
        'e2e4 c7c5 g1f3 d7d6 d2d4 c5d4 f3d4 g8f6 b1c3 g7g6 c1e3 f8g7 f2f3 e8g8 d1d2 b8c6',
        'e2e4 c7c5 g1f3 b8c6 d2d4 c5d4 f3d4 g8f6 b1c3 e7e5 d4b5 d7d6 c1g5 a7a6 b5a3 b7b5',
        'e2e4 c7c5 c2c3 g8f6 e4e5 f6d5 d2d4 c5d4 g1f3 b8c6 c3d4 d7d6',
        'e2e4 e7e6 d2d4 d7d5 b1c3 g8f6 c1g5 f8e7 e4e5 f6d7 g5e7 d8e7',
        'e2e4 e7e6 d2d4 d7d5 b1d2 c7c5 e4d5 e6d5 g1f3 b8c6 f1b5 f8d6',
        'e2e4 c7c6 d2d4 d7d5 b1c3 d5e4 c3e4 c8f5 e4g3 f5g6 h2h4 h7h6 g1f3 b8d7 h4h5 g6h7 f1d3 h7d3 d1d3',
        'e2e4 c7c6 d2d4 d7d5 e4e5 c8f5 g1f3 e7e6 f1e2 c6c5 e1g1 b8c6',
        'e2e4 d7d5 e4d5 d8d5 b1c3 d5a5 d2d4 g8f6 g1f3 c7c6 f1c4 c8f5',
        'e2e4 d7d6 d2d4 g8f6 b1c3 g7g6 f2f4 f8g7 g1f3 e8g8 f1d3 b8a6',
        'd2d4 d7d5 c2c4 e7e6 b1c3 g8f6 c1g5 f8e7 e2e3 e8g8 g1f3 h7h6 g5h4 b7b6',
        'd2d4 d7d5 c2c4 d5c4 g1f3 g8f6 e2e3 e7e6 f1c4 c7c5 e1g1 a7a6',
        'd2d4 d7d5 c2c4 c7c6 g1f3 g8f6 b1c3 d5c4 a2a4 c8f5 e2e3 e7e6 f1c4 f8b4 e1g1',
        'd2d4 d7d5 c2c4 c7c6 g1f3 g8f6 b1c3 e7e6 e2e3 b8d7 f1d3 d5c4 d3c4 b7b5 c4d3 a7a6',
        'd2d4 g8f6 c2c4 g7g6 b1c3 f8g7 e2e4 d7d6 g1f3 e8g8 f1e2 e7e5 e1g1 b8c6 d4d5 c6e7',
        'd2d4 g8f6 c2c4 e7e6 b1c3 f8b4 e2e3 e8g8 f1d3 d7d5 g1f3 c7c5 e1g1 b8c6',
        'd2d4 g8f6 c2c4 e7e6 g1f3 b7b6 g2g3 c8b7 f1g2 f8e7 e1g1 e8g8 b1c3 f6e4',
        'd2d4 g8f6 c2c4 g7g6 b1c3 d7d5 c4d5 f6d5 e2e4 d5c3 b2c3 f8g7 f1c4 c7c5 g1e2 b8c6',
        'd2d4 d7d5 g1f3 g8f6 c1f4 e7e6 e2e3 c7c5 c2c3 b8c6 b1d2 f8d6 f4g3 e8g8',
        'd2d4 g8f6 g1f3 g7g6 c1f4 f8g7 e2e3 d7d6 h2h3 e8g8 f1e2 b8d7',
        'c2c4 e7e5 b1c3 g8f6 g1f3 b8c6 g2g3 d7d5 c4d5 f6d5 f1g2 d5b6 e1g1 f8e7',
        'c2c4 c7c5 g1f3 g8f6 b1c3 b8c6 g2g3 g7g6 f1g2 f8g7 e1g1 e8g8',
        'g1f3 d7d5 g2g3 g8f6 f1g2 e7e6 e1g1 f8e7 d2d3 e8g8 b1d2 c7c5',
        'd2d4 g8f6 c2c4 e7e6 g2g3 d7d5 f1g2 f8e7 g1f3 e8g8 e1g1 d5c4 d1c2 a7a6',
        'd2d4 f7f5 g2g3 g8f6 f1g2 e7e6 g1f3 f8e7 e1g1 e8g8 c2c4 d7d6',
        'b2b3 e7e5 c1b2 b8c6 e2e3 d7d5 f1b5 f8d6 g1f3 d8e7',
        'f2f4 d7d5 g1f3 g8f6 e2e3 g7g6 f1e2 f8g7 e1g1 e8g8',
        'b1c3 d7d5 e2e4 d5e4 c3e4 g8f6 e4f6 e7f6',
        'g2g3 d7d5 f1g2 g8f6 g1f3 c7c6 e1g1 c8g4 d2d3 b8d7',
        'e2e4 g7g6 d2d4 f8g7 b1c3 d7d6 c1e3 c7c6 d1d2 b7b5',
        'e2e4 g8f6 e4e5 f6d5 d2d4 d7d6 g1f3 c8g4 f1e2 e7e6 e1g1 f8e7',
        'd2d4 d7d5 c2c4 e7e6 b1c3 c7c6 e2e3 g8f6 g1f3 b8d7 d1c2 f8d6',
        'd2d4 g8f6 c2c4 c7c5 d4d5 e7e6 b1c3 e6d5 c4d5 d7d6 e2e4 g7g6 g1f3 f8g7 f1e2 e8g8',
        'e2e4 e7e5 f2f4 e5f4 g1f3 g7g5 h2h4 g5g4 f3e5 g8f6 d2d4 d7d6 e5d3 f6e4',
        'e2e4 e7e5 g1f3 b8c6 f1b5 g8f6 e1g1 f6e4 d2d4 e4d6 b5c6 d7c6 d4e5 d6f5 d1d8 e8d8',
    ];


    private static float $deadline = 0.0;
    private static int $nodes = 0;
    private static bool $stop = false;
    private static array $tt   = [];
    private static array $hist = [];
    private static array $kill = [];
    private static array $reps = [];
    private static array $path = [];
    private static ?array $book = null;

    public static function evaluate(array $s): int
    {
        $b   = $s['b'];
        $mat = 0;
        for ($i = 0; $i < 64; $i++) {
            $p = $b[$i];
            if ($p !== '.' && $p !== 'P' && $p !== 'p' && $p !== 'K' && $p !== 'k') {
                $mat += self::VALUE[strtoupper($p)];
            }
        }
        $endgame = $mat <= 1300;
        $score   = 0;
        $wk      = -1;
        $bk      = -1;
        $wm      = 0;
        $bm      = 0;
        for ($i = 0; $i < 64; $i++) {
            $p = $b[$i];
            if ($p === '.') {
                continue;
            }
            $u     = strtoupper($p);
            if ($u === 'K') {
                $p === 'K' ? $wk = $i : $bk = $i;
            } elseif ($p === $u) {
                $wm += self::VALUE[$u];
            } else {
                $bm += self::VALUE[$u];
            }
            $table = ($u === 'K' && $endgame) ? 'E' : $u;
            if ($p === $u) {
                $score += self::VALUE[$u] + self::PST[$table][$i];
            } else {
                $score -= self::VALUE[$u] + self::PST[$table][(7 - intdiv($i, 8)) * 8 + $i % 8];
            }
        }
        if ($endgame && $wk >= 0 && $bk >= 0 && abs($wm - $bm) >= 300) {
            $lose = $wm > $bm ? $bk : $wk;
            $win  = $wm > $bm ? $wk : $bk;
            $lr   = intdiv($lose, 8);
            $lc   = $lose % 8;
            $edge = 3 - min($lr, 7 - $lr, $lc, 7 - $lc);
            $near = 14 - (abs(intdiv($lose, 8) - intdiv($win, 8)) + abs($lose % 8 - $win % 8));
            $bonus = 10 * $edge + 4 * $near;
            $score += $wm > $bm ? $bonus : -$bonus;
        }
        return $s['t'] === 'w' ? $score : -$score;
    }

    private static function order(array $s, array $moves, int $first = 0, int $ply = -1): array
    {
        $b      = $s['b'];
        $scored = [];
        foreach ($moves as $m) {
            $v   = 0;
            $cap = $b[($m >> 6) & 63];
            if ($cap !== '.') {
                $v = 10000 + 10 * self::VALUE[strtoupper($cap)] - self::VALUE[strtoupper($b[$m & 63])];
            } elseif ($ply >= 0 && !($m >> 12)) {
                $v = in_array($m, self::$kill[$ply] ?? [], true) ? 5000 : min(self::$hist[$m] ?? 0, 4000);
            }
            if ($m >> 12) {
                $v += 8000;
            }
            if ($m === $first) {
                $v = PHP_INT_MAX;
            }
            $scored[] = [$v, $m];
        }
        usort($scored, static fn($x, $y) => $y[0] <=> $x[0]);
        return array_column($scored, 1);
    }

    private static function quiesce(array $s, int $alpha, int $beta, int $depth): int
    {
        self::$nodes++;
        $stand = self::evaluate($s);
        if ($stand >= $beta) {
            return $beta;
        }
        if ($stand > $alpha) {
            $alpha = $stand;
        }
        if ($depth >= 4) {
            return $alpha;
        }
        foreach (self::order($s, self::pseudo($s, true)) as $m) {
            $n = self::make($s, $m);
            if (self::inCheck($n, $s['t'])) {
                continue;
            }
            $v = -self::quiesce($n, -$beta, -$alpha, $depth + 1);
            if ($v >= $beta) {
                return $beta;
            }
            if ($v > $alpha) {
                $alpha = $v;
            }
        }
        return $alpha;
    }

    private static function negamax(array $s, int $depth, int $alpha, int $beta, int $ply): int
    {
        if ((++self::$nodes & 511) === 0 && microtime(true) > self::$deadline) {
            self::$stop = true;
        }
        if (self::$stop) {
            return 0;
        }
        $key = self::key($s);
        if (isset(self::$path[$key]) || isset(self::$reps[$key])) {
            return 0;
        }
        if ($depth <= 0) {
            return self::quiesce($s, $alpha, $beta, 0);
        }
        $alphaOrig = $alpha;
        $ttMove    = 0;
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
        $moves = self::legal($s);
        if (!$moves) {
            return self::inCheck($s) ? -self::MATE + $ply : 0;
        }
        if ($s['h'] >= 100) {
            return 0;
        }
        $best     = -PHP_INT_MAX;
        $bestMove = $moves[0];
        self::$path[$key] = true;
        foreach (self::order($s, $moves, $ttMove, $ply) as $m) {
            $v = -self::negamax(self::make($s, $m), $depth - 1, -$beta, -$alpha, $ply + 1);
            if (self::$stop) {
                unset(self::$path[$key]);
                return 0;
            }
            if ($v > $best) {
                $best     = $v;
                $bestMove = $m;
            }
            if ($v > $alpha) {
                $alpha = $v;
            }
            if ($alpha >= $beta) {
                if ($s['b'][($m >> 6) & 63] === '.' && !($m >> 12)) {
                    self::$hist[$m] = (self::$hist[$m] ?? 0) + $depth * $depth;
                    $k              = self::$kill[$ply] ?? [];
                    if (($k[0] ?? -1) !== $m) {
                        self::$kill[$ply] = [$m, $k[0] ?? -1];
                    }
                }
                break;
            }
        }
        unset(self::$path[$key]);
        if (abs($best) < self::MATE - 1000) {
            if (count(self::$tt) > 300000) {
                self::$tt = [];
            }
            self::$tt[$key] = [$depth, $best, $best <= $alphaOrig ? 2 : ($best >= $beta ? 1 : 0), $bestMove];
        }
        return $best;
    }

    private static function buildBook(): array
    {
        $book = [];
        foreach (self::BOOK as $line) {
            $s = self::newState();
            foreach (explode(' ', $line) as $mv) {
                $from  = (8 - (int) $mv[1]) * 8 + ord($mv[0]) - 97;
                $to    = (8 - (int) $mv[3]) * 8 + ord($mv[2]) - 97;
                $found = null;
                foreach (self::legal($s) as $m) {
                    if (($m & 63) === $from && (($m >> 6) & 63) === $to && ($m >> 12) === 0) {
                        $found = $m;
                        break;
                    }
                }
                if ($found === null) {
                    break;
                }
                $key = self::key($s);
                if (!in_array($found, $book[$key] ?? [], true)) {
                    $book[$key][] = $found;
                }
                $s = self::make($s, $found);
            }
        }
        return $book;
    }

    private static function bookMove(array $s, array $moves): ?int
    {
        self::$book ??= self::buildBook();
        $c = array_values(array_intersect(self::$book[self::key($s)] ?? [], $moves));
        return $c ? $c[array_rand($c)] : null;
    }

    public static function bestMove(array $s, int $level, array $reps = []): ?int
    {
        $moves = self::legal($s);
        if (!$moves) {
            return null;
        }

        [$maxDepth, $seconds] = match ($level) {
            1       => [2, 1.2],
            2       => [4, 2.0],
            default => [6, 4.0],
        };

        $bk = self::bookMove($s, $moves);
        if ($bk !== null) {
            return $bk;
        }
        self::$tt   = [];
        self::$hist = [];
        self::$kill = [];
        self::$reps = $reps;
        self::$path = [];

        self::$deadline = microtime(true) + $seconds;
        self::$nodes    = 0;
        self::$stop     = false;

        $ordered = self::order($s, $moves);
        $best    = $ordered[0];

        for ($depth = 1; $depth <= $maxDepth; $depth++) {
            $alpha     = -PHP_INT_MAX;
            $iterBest  = null;
            foreach ($ordered as $m) {
                $v = -self::negamax(self::make($s, $m), $depth - 1, -PHP_INT_MAX, -$alpha, 1);
                if (self::$stop) {
                    break;
                }
                if ($iterBest === null || $v > $alpha) {
                    $alpha    = $v;
                    $iterBest = $m;
                }
            }
            if ($iterBest !== null && !self::$stop) {
                $best = $iterBest;
                if ($alpha >= self::MATE - 100) {
                    break;
                }
            }
            if (self::$stop) {
                break;
            }
            $ordered = self::order($s, $moves, $best);
        }
        return $best;
    }
}
