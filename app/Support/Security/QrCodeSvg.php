<?php

namespace App\Support\Security;

/**
 * Pure-PHP ISO/IEC 18004 QR Code SVG Generator (Byte Mode, ECC Level L, Versions 1-10).
 * Generates scannable 2FA QR codes 100% locally on the server — NEVER leaks secrets to external QR APIs.
 */
class QrCodeSvg
{
    /**
     * Version => [totalDataCodewords, ecCodewordsPerBlock, numBlocks, alignmentCenters]
     * Standard ISO/IEC 18004 ECC Level L tables for versions 1 through 10 (up to 271 bytes).
     *
     * @var array<int, array{0: int, 1: int, 2: int, 3: list<int>}>
     */
    private const VERSION_SPEC = [
        1 => [19, 7, 1, []],
        2 => [34, 10, 1, [6, 18]],
        3 => [55, 15, 1, [6, 22]],
        4 => [80, 20, 1, [6, 26]],
        5 => [108, 26, 1, [6, 30]],
        6 => [136, 18, 2, [6, 34]],
        7 => [156, 20, 2, [6, 22, 38]],
        8 => [194, 24, 2, [6, 24, 42]],
        9 => [232, 30, 2, [6, 26, 46]],
        10 => [274, 18, 4, [6, 28, 50]],
    ];

    /**
     * Render a crisp, scannable inline SVG QR code for the given payload string.
     */
    public static function render(string $text, int $size = 196): string
    {
        $matrix = self::encodeMatrix($text);
        if ($matrix === null) {
            return '';
        }

        $dim = count($matrix);
        $quiet = 4;
        $viewDim = $dim + ($quiet * 2);

        $paths = [];
        for ($y = 0; $y < $dim; $y++) {
            for ($x = 0; $x < $dim; $x++) {
                if ($matrix[$y][$x]) {
                    $px = $x + $quiet;
                    $py = $y + $quiet;
                    $paths[] = "M{$px},{$py}h1v1h-1z";
                }
            }
        }

        $d = implode('', $paths);

        return '<svg xmlns="http://www.w3.org/2000/svg" width="'.$size.'" height="'.$size.'" viewBox="0 0 '.$viewDim.' '.$viewDim.'" shape-rendering="crispEdges" role="img" aria-label="2FA QR Code">'
            .'<rect width="100%" height="100%" fill="#ffffff"/>'
            .'<path d="'.$d.'" fill="#0f172a"/>'
            .'</svg>';
    }

    /**
     * @return list<list<bool>>|null
     */
    public static function encodeMatrix(string $text): ?array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $len = count($bytes);

        // Select smallest version that fits Byte mode header (4 + 8/16 bits) + payload
        $version = null;
        foreach (self::VERSION_SPEC as $v => $spec) {
            $ccBits = $v <= 9 ? 8 : 16;
            $capacityBits = $spec[0] * 8;
            if ((4 + $ccBits + ($len * 8)) <= $capacityBits) {
                $version = $v;
                break;
            }
        }

        if ($version === null) {
            return null;
        }

        [$totalDataCw, $ecPerBlock, $numBlocks, $alignCenters] = self::VERSION_SPEC[$version];

        // 1. Build bit stream: Mode 0100 (Byte), Char count, Data bytes, Terminator, Pad to byte, Pad codewords
        $bits = [0, 1, 0, 0];
        $ccBits = $version <= 9 ? 8 : 16;
        self::appendBits($bits, $len, $ccBits);
        foreach ($bytes as $b) {
            self::appendBits($bits, $b, 8);
        }

        $capBits = $totalDataCw * 8;
        $termLen = min(4, $capBits - count($bits));
        for ($i = 0; $i < $termLen; $i++) {
            $bits[] = 0;
        }
        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }

        $dataCodewords = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $val = 0;
            for ($j = 0; $j < 8; $j++) {
                $val = ($val << 1) | $bits[$i + $j];
            }
            $dataCodewords[] = $val;
        }

        $padBytes = [0xEC, 0x11];
        $padIdx = 0;
        while (count($dataCodewords) < $totalDataCw) {
            $dataCodewords[] = $padBytes[$padIdx % 2];
            $padIdx++;
        }

        // 2. Split into RS blocks (for versions 1-10 ECC L, some versions have Group 2 with +1 data cw)
        $shortBlockLen = intdiv($totalDataCw, $numBlocks);
        $numLongBlocks = $totalDataCw % $numBlocks;
        $numShortBlocks = $numBlocks - $numLongBlocks;

        $dataBlocks = [];
        $ecBlocks = [];
        $offset = 0;
        $genPoly = self::rsGeneratorPoly($ecPerBlock);

        for ($b = 0; $b < $numBlocks; $b++) {
            $bLen = $shortBlockLen + ($b >= $numShortBlocks ? 1 : 0);
            $block = array_slice($dataCodewords, $offset, $bLen);
            $offset += $bLen;
            $dataBlocks[] = $block;
            $ecBlocks[] = self::rsComputeRemainder($block, $genPoly);
        }

        // 3. Interleave data + EC codewords
        $allCodewords = [];
        $maxBlockLen = $shortBlockLen + ($numLongBlocks > 0 ? 1 : 0);
        for ($i = 0; $i < $maxBlockLen; $i++) {
            for ($b = 0; $b < $numBlocks; $b++) {
                if (isset($dataBlocks[$b][$i])) {
                    $allCodewords[] = $dataBlocks[$b][$i];
                }
            }
        }
        for ($i = 0; $i < $ecPerBlock; $i++) {
            for ($b = 0; $b < $numBlocks; $b++) {
                $allCodewords[] = $ecBlocks[$b][$i];
            }
        }

        // 4. Construct module grid + function patterns
        $dim = ($version * 4) + 17;
        $modules = array_fill(0, $dim, array_fill(0, $dim, false));
        $isFunction = array_fill(0, $dim, array_fill(0, $dim, false));

        // Finder patterns + separators
        self::drawFinder($modules, $isFunction, 0, 0, $dim);
        self::drawFinder($modules, $isFunction, $dim - 7, 0, $dim);
        self::drawFinder($modules, $isFunction, 0, $dim - 7, $dim);

        // Timing patterns
        for ($i = 0; $i < $dim; $i++) {
            if (! $isFunction[6][$i]) {
                $modules[6][$i] = ($i % 2 === 0);
                $isFunction[6][$i] = true;
            }
            if (! $isFunction[$i][6]) {
                $modules[$i][6] = ($i % 2 === 0);
                $isFunction[$i][6] = true;
            }
        }

        // Alignment patterns
        $acCount = count($alignCenters);
        for ($i = 0; $i < $acCount; $i++) {
            for ($j = 0; $j < $acCount; $j++) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $acCount - 1) || ($i === $acCount - 1 && $j === 0)) {
                    continue;
                }
                self::drawAlignment($modules, $isFunction, $alignCenters[$i], $alignCenters[$j]);
            }
        }

        // Reserve format info areas + Dark module
        for ($i = 0; $i <= 8; $i++) {
            if ($i !== 6) {
                $isFunction[8][$i] = true;
                $isFunction[$i][8] = true;
            }
        }
        for ($i = 0; $i < 8; $i++) {
            $isFunction[8][$dim - 1 - $i] = true;
        }
        for ($i = 0; $i < 7; $i++) {
            $isFunction[$dim - 1 - $i][8] = true;
        }
        $modules[$dim - 8][8] = true;
        $isFunction[$dim - 8][8] = true;

        // Reserve version info areas for version >= 7
        if ($version >= 7) {
            self::drawVersionInfo($modules, $isFunction, $version, $dim);
        }

        // 5. Place data bits in zigzag columns
        $allBits = [];
        foreach ($allCodewords as $cw) {
            self::appendBits($allBits, $cw, 8);
        }

        $bitIdx = 0;
        $totalBits = count($allBits);
        $upward = true;
        for ($right = $dim - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $dim; $vert++) {
                $y = $upward ? ($dim - 1 - $vert) : $vert;
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    if (! $isFunction[$y][$x]) {
                        $modules[$y][$x] = $bitIdx < $totalBits && $allBits[$bitIdx] === 1;
                        $bitIdx++;
                    }
                }
            }
            $upward = ! $upward;
        }

        // 6. Apply Mask 0 ((x + y) % 2 === 0) & write ECC-L Mask-0 format bits (0x77C4)
        $maskPattern = 0;
        for ($y = 0; $y < $dim; $y++) {
            for ($x = 0; $x < $dim; $x++) {
                if (! $isFunction[$y][$x] && (($x + $y) % 2 === 0)) {
                    $modules[$y][$x] = ! $modules[$y][$x];
                }
            }
        }

        self::drawFormatBits($modules, $dim, $maskPattern);

        return $modules;
    }

    /**
     * @param  list<int>  $bits
     */
    private static function appendBits(array &$bits, int $val, int $len): void
    {
        for ($i = $len - 1; $i >= 0; $i--) {
            $bits[] = ($val >> $i) & 1;
        }
    }

    /**
     * @param  list<list<bool>>  $modules
     * @param  list<list<bool>>  $isFunction
     */
    private static function drawFinder(array &$modules, array &$isFunction, int $cx, int $cy, int $dim): void
    {
        for ($dy = -1; $dy <= 7; $dy++) {
            for ($dx = -1; $dx <= 7; $dx++) {
                $x = $cx + $dx;
                $y = $cy + $dy;
                if ($x < 0 || $y < 0 || $x >= $dim || $y >= $dim) {
                    continue;
                }
                $dist = max(abs($dx - 3), abs($dy - 3));
                $modules[$y][$x] = ($dist !== 2 && $dist !== 4);
                $isFunction[$y][$x] = true;
            }
        }
    }

    /**
     * @param  list<list<bool>>  $modules
     * @param  list<list<bool>>  $isFunction
     */
    private static function drawAlignment(array &$modules, array &$isFunction, int $cx, int $cy): void
    {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $dist = max(abs($dx), abs($dy));
                $modules[$cy + $dy][$cx + $dx] = ($dist !== 1);
                $isFunction[$cy + $dy][$cx + $dx] = true;
            }
        }
    }

    /**
     * Write 18-bit BCH version info for Versions 7-10.
     *
     * @param  list<list<bool>>  $modules
     * @param  list<list<bool>>  $isFunction
     */
    private static function drawVersionInfo(array &$modules, array &$isFunction, int $version, int $dim): void
    {
        $rem = $version;
        for ($i = 0; $i < 12; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
        }
        $bits = ($version << 12) | $rem;

        for ($i = 0; $i < 18; $i++) {
            $bit = (($bits >> $i) & 1) === 1;
            $a = $dim - 11 + ($i % 3);
            $b = intdiv($i, 3);
            $modules[$a][$b] = $bit;
            $isFunction[$a][$b] = true;
            $modules[$b][$a] = $bit;
            $isFunction[$b][$a] = true;
        }
    }

    /**
     * Write 15-bit BCH format info for ECC Level L (01) + mask pattern.
     *
     * @param  list<list<bool>>  $modules
     */
    private static function drawFormatBits(array &$modules, int $dim, int $mask): void
    {
        $data = (1 << 3) | $mask; // ECC Level L = 01
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;

        // Top-left horizontal & vertical
        for ($i = 0; $i <= 5; $i++) {
            $modules[8][$i] = (($bits >> (14 - $i)) & 1) === 1;
        }
        $modules[8][7] = (($bits >> 8) & 1) === 1;
        $modules[8][8] = (($bits >> 7) & 1) === 1;
        $modules[7][8] = (($bits >> 6) & 1) === 1;
        for ($i = 9; $i < 15; $i++) {
            $modules[14 - $i][8] = (($bits >> (14 - $i)) & 1) === 1;
        }

        // Bottom-left vertical & top-right horizontal
        for ($i = 0; $i < 7; $i++) {
            $modules[$dim - 1 - $i][8] = (($bits >> (14 - $i)) & 1) === 1;
        }
        for ($i = 0; $i < 8; $i++) {
            $modules[8][$dim - 8 + $i] = (($bits >> (7 - $i)) & 1) === 1;
        }
    }

    /**
     * @return list<int>
     */
    private static function rsGeneratorPoly(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;

        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::gfMul($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::gfMul($root, 0x02);
        }

        return $result;
    }

    /**
     * @param  list<int>  $data
     * @param  list<int>  $genPoly
     * @return list<int>
     */
    private static function rsComputeRemainder(array $data, array $genPoly): array
    {
        $degree = count($genPoly);
        $result = array_fill(0, $degree, 0);

        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($result);
            $result[] = 0;
            for ($i = 0; $i < $degree; $i++) {
                $result[$i] ^= self::gfMul($genPoly[$i], $factor);
            }
        }

        return $result;
    }

    private static function gfMul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }

        return $z;
    }
}
