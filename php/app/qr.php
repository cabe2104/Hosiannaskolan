<?php
// QR-koder för Swish. Kodar text i byteläge (UTF-8) med felkorrigering M,
// version 1–10 (räcker gott för Swish-koderna, som är cirka 30 tecken).
// Resultatet blir en SVG-bild som data-URL, så att inga extra bibliotek behövs.

final class QR
{
    // Version => [antal block i grupp 1, dataord per block, antal block i grupp 2, dataord per block, felkorrigeringsord per block]
    private const BLOCKS = [
        1 => [1, 16, 0, 0, 10], 2 => [1, 28, 0, 0, 16], 3 => [1, 44, 0, 0, 26], 4 => [2, 32, 0, 0, 18],
        5 => [2, 43, 0, 0, 24], 6 => [4, 27, 0, 0, 16], 7 => [4, 31, 0, 0, 18], 8 => [2, 38, 2, 39, 22],
        9 => [3, 36, 2, 37, 22], 10 => [4, 43, 1, 44, 26],
    ];
    private const ALIGN = [
        1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34],
        7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50],
    ];

    private int $size;
    private array $m = [];      // [rad][kolumn] => bool (mörk)
    private array $fn = [];     // [rad][kolumn] => bool (fast mönster)

    /** Returnerar matrisen som lista av rader med bool. $mask = null väljer bästa mönster. */
    public static function matrix(string $text, ?int $mask = null): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $version = 0;
        foreach (self::BLOCKS as $v => $b) {
            $cap = ($b[0] * $b[1] + $b[2] * $b[3]) * 8;
            if (4 + ($v < 10 ? 8 : 16) + 8 * count($bytes) <= $cap) { $version = $v; break; }
        }
        if (!$version) throw new RuntimeException('För lång text för QR-koden.');
        $q = new self($version);
        $codewords = $q->addEcc(self::encodeData($bytes, $version));
        $q->drawCodewords($codewords);
        if ($mask === null) {
            $best = null; $bestScore = PHP_INT_MAX;
            for ($k = 0; $k < 8; $k++) {
                $t = clone $q; $t->applyMask($k); $t->drawFormat($k);
                $s = $t->penalty();
                if ($s < $bestScore) { $bestScore = $s; $best = $t; }
            }
            return $best->m;
        }
        $q->applyMask($mask); $q->drawFormat($mask);
        return $q->m;
    }

    /** SVG som data-URL, klar att läggas i <img src>. */
    public static function svgDataUrl(string $text, int $margin = 2): string
    {
        $m = self::matrix($text);
        $n = count($m) + 2 * $margin;
        $d = '';
        foreach ($m as $y => $row) foreach ($row as $x => $dark) if ($dark) $d .= 'M' . ($x + $margin) . ' ' . ($y + $margin) . 'h1v1h-1z';
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $n . ' ' . $n . '" shape-rendering="crispEdges">'
            . '<rect width="100%" height="100%" fill="#fff"/><path fill="#000" d="' . $d . '"/></svg>';
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    private function __construct(private int $version)
    {
        $this->size = $version * 4 + 17;
        $row = array_fill(0, $this->size, false);
        $this->m = array_fill(0, $this->size, $row);
        $this->fn = array_fill(0, $this->size, $row);
        $this->drawFunctionPatterns();
    }

    private static function encodeData(array $bytes, int $version): array
    {
        $b = self::BLOCKS[$version];
        $capBits = ($b[0] * $b[1] + $b[2] * $b[3]) * 8;
        $bits = [];
        $put = function (int $val, int $len) use (&$bits) { for ($i = $len - 1; $i >= 0; $i--) $bits[] = ($val >> $i) & 1; };
        $put(0b0100, 4);
        $put(count($bytes), $version < 10 ? 8 : 16);
        foreach ($bytes as $x) $put($x, 8);
        $put(0, min(4, $capBits - count($bits)));
        while (count($bits) % 8) $bits[] = 0;
        $out = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $v = 0; for ($j = 0; $j < 8; $j++) $v = ($v << 1) | $bits[$i + $j];
            $out[] = $v;
        }
        for ($pad = 0xEC; count($out) < $capBits / 8; $pad ^= 0xEC ^ 0x11) $out[] = $pad;
        return $out;
    }

    // ---------- Reed–Solomon över GF(256) ----------
    private static function gfMul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z & 0xFF;
    }
    private static function rsDivisor(int $degree): array
    {
        $r = array_fill(0, $degree, 0);
        $r[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $r[$j] = self::gfMul($r[$j], $root);
                if ($j + 1 < $degree) $r[$j] ^= $r[$j + 1];
            }
            $root = self::gfMul($root, 0x02);
        }
        return $r;
    }
    private static function rsRemainder(array $data, array $div): array
    {
        $r = array_fill(0, count($div), 0);
        foreach ($data as $b) {
            $factor = $b ^ array_shift($r);
            $r[] = 0;
            foreach ($div as $i => $c) $r[$i] ^= self::gfMul($c, $factor);
        }
        return $r;
    }
    private function addEcc(array $data): array
    {
        [$n1, $k1, $n2, $k2, $ec] = self::BLOCKS[$this->version];
        $div = self::rsDivisor($ec);
        $blocks = []; $eccs = []; $pos = 0;
        for ($i = 0; $i < $n1 + $n2; $i++) {
            $len = $i < $n1 ? $k1 : $k2;
            $blk = array_slice($data, $pos, $len); $pos += $len;
            $blocks[] = $blk; $eccs[] = self::rsRemainder($blk, $div);
        }
        $out = [];
        $maxLen = max($k1, $k2);
        for ($i = 0; $i < $maxLen; $i++) foreach ($blocks as $blk) if (isset($blk[$i])) $out[] = $blk[$i];
        for ($i = 0; $i < $ec; $i++) foreach ($eccs as $e) $out[] = $e[$i];
        return $out;
    }

    // ---------- Fasta mönster ----------
    private function set(int $x, int $y, bool $dark): void { $this->m[$y][$x] = $dark; $this->fn[$y][$x] = true; }

    private function drawFunctionPatterns(): void
    {
        $s = $this->size;
        for ($i = 0; $i < $s; $i++) { $this->set(6, $i, $i % 2 === 0); $this->set($i, 6, $i % 2 === 0); }
        foreach ([[3, 3], [$s - 4, 3], [3, $s - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) for ($dx = -4; $dx <= 4; $dx++) {
                $x = $cx + $dx; $y = $cy + $dy;
                if ($x < 0 || $y < 0 || $x >= $s || $y >= $s) continue;
                $dist = max(abs($dx), abs($dy));
                $this->set($x, $y, $dist !== 2 && $dist !== 4);
            }
        }
        $al = self::ALIGN[$this->version]; $n = count($al);
        for ($i = 0; $i < $n; $i++) for ($j = 0; $j < $n; $j++) {
            if (($i === 0 && $j === 0) || ($i === 0 && $j === $n - 1) || ($i === $n - 1 && $j === 0)) continue;
            for ($dy = -2; $dy <= 2; $dy++) for ($dx = -2; $dx <= 2; $dx++)
                $this->set($al[$i] + $dx, $al[$j] + $dy, max(abs($dx), abs($dy)) !== 1);
        }
        $this->drawFormat(0); // reserverar ytan; ritas om efter maskning
        if ($this->version >= 7) {
            $rem = $this->version;
            for ($i = 0; $i < 12; $i++) $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            $bits = ($this->version << 12) | $rem;
            for ($i = 0; $i < 18; $i++) {
                $bit = (($bits >> $i) & 1) === 1;
                $a = $s - 11 + $i % 3; $b = intdiv($i, 3);
                $this->set($a, $b, $bit); $this->set($b, $a, $bit);
            }
        }
    }

    private function drawFormat(int $mask): void
    {
        $data = (0 << 3) | $mask; // felkorrigering M = 00
        $rem = $data;
        for ($i = 0; $i < 10; $i++) $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        $bits = (($data << 10) | $rem) ^ 0x5412;
        $g = fn($i) => (($bits >> $i) & 1) === 1;
        $s = $this->size;
        for ($i = 0; $i <= 5; $i++) $this->set(8, $i, $g($i));
        $this->set(8, 7, $g(6)); $this->set(8, 8, $g(7)); $this->set(7, 8, $g(8));
        for ($i = 9; $i < 15; $i++) $this->set(14 - $i, 8, $g($i));
        for ($i = 0; $i < 8; $i++) $this->set($s - 1 - $i, 8, $g($i));
        for ($i = 8; $i < 15; $i++) $this->set(8, $s - 15 + $i, $g($i));
        $this->set(8, $s - 8, true);
    }

    private function drawCodewords(array $data): void
    {
        $s = $this->size; $i = 0; $total = count($data) * 8;
        for ($right = $s - 1; $right >= 1; $right -= 2) {
            if ($right === 6) $right = 5;
            for ($vert = 0; $vert < $s; $vert++) for ($j = 0; $j < 2; $j++) {
                $x = $right - $j;
                $up = (($right + 1) & 2) === 0;
                $y = $up ? $s - 1 - $vert : $vert;
                if (!$this->fn[$y][$x] && $i < $total) {
                    $this->m[$y][$x] = (($data[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                    $i++;
                }
            }
        }
    }

    private function applyMask(int $k): void
    {
        $s = $this->size;
        for ($y = 0; $y < $s; $y++) for ($x = 0; $x < $s; $x++) {
            if ($this->fn[$y][$x]) continue;
            $inv = match ($k) {
                0 => ($x + $y) % 2 === 0,
                1 => $y % 2 === 0,
                2 => $x % 3 === 0,
                3 => ($x + $y) % 3 === 0,
                4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                5 => ($x * $y) % 2 + ($x * $y) % 3 === 0,
                6 => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
                7 => (($x + $y) % 2 + ($x * $y) % 3) % 2 === 0,
            };
            if ($inv) $this->m[$y][$x] = !$this->m[$y][$x];
        }
    }

    // Standardens straffpoäng; lägst poäng ger lättast avläst kod.
    private function penalty(): int
    {
        $s = $this->size; $m = $this->m; $score = 0; $dark = 0;
        $lines = [];
        for ($i = 0; $i < $s; $i++) { $lines[] = $m[$i]; $lines[] = array_column($m, $i); }
        foreach ($lines as $line) {
            $run = 1;
            for ($i = 1; $i <= $s; $i++) {
                if ($i < $s && $line[$i] === $line[$i - 1]) { $run++; continue; }
                if ($run >= 5) $score += 3 + $run - 5;
                $run = 1;
            }
            $str = implode('', array_map(fn($b) => $b ? '1' : '0', $line));
            foreach (['10111010000', '00001011101'] as $pat) {
                for ($off = 0; ($p = strpos($str, $pat, $off)) !== false; $off = $p + 1) $score += 40;
            }
        }
        for ($y = 0; $y < $s - 1; $y++) for ($x = 0; $x < $s - 1; $x++) {
            $c = $m[$y][$x];
            if ($c === $m[$y][$x + 1] && $c === $m[$y + 1][$x] && $c === $m[$y + 1][$x + 1]) $score += 3;
        }
        foreach ($m as $row) foreach ($row as $b) if ($b) $dark++;
        $score += intdiv(abs($dark * 20 - $s * $s * 10), $s * $s) * 10;
        return $score;
    }
}
