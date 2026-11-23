<?php

namespace App\Services;

/**
 * Pure-PHP ISO/IEC 18004 QR Code SVG generator (Byte mode, EC Level L, Versions 1-6).
 * Zero external dependencies and requires neither GD nor Imagick.
 */
class QrSvgGenerator
{
    /**
     * Spec table for Versions 1..6 at EC Level L:
     * [version => [size, totalDataCodewords, ecPerBlock, blocks, alignmentCenter]]
     *
     * @var array<int, array{0: int, 1: int, 2: int, 3: int, 4: int|null}>
     */
    private const VERSIONS = [
        1 => [21, 19, 7, 1, null],
        2 => [25, 34, 10, 1, 18],
        3 => [29, 55, 15, 1, 22],
        4 => [33, 80, 20, 1, 26],
        5 => [37, 108, 26, 1, 30],
        6 => [41, 136, 18, 2, 34],
    ];

    /**
     * Generate a clean SVG string encoding the given UTF-8 payload.
     */
    public static function svg(string $payload, int $pixelSize = 148): string
    {
        $bytes = array_values(unpack('C*', $payload) ?: []);
        $len = count($bytes);

        $version = self::pickVersion($len);
        if ($version === null) {
            // Fallback: truncate safely if payload exceeds Version 6 (134 bytes)
            $bytes = array_slice($bytes, 0, 134);
            $len = count($bytes);
            $version = 6;
        }

        [$size, $dataCapacity, $ecPerBlock, $blockCount, $alignCenter] = self::VERSIONS[$version];

        $dataCodewords = self::encodeByteMode($bytes, $dataCapacity);
        $finalCodewords = self::buildInterleavedCodewords($dataCodewords, $ecPerBlock, $blockCount);

        [$matrix, $isFunction] = self::createBaseMatrix($size, $alignCenter);
        self::placeDataBits($matrix, $isFunction, $finalCodewords, $size);

        $bestMask = 0;
        $bestScore = PHP_INT_MAX;
        $bestMatrix = $matrix;

        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = self::applyMask($matrix, $isFunction, $mask, $size);
            self::writeFormatBits($candidate, $mask, $size);
            $score = self::penaltyScore($candidate, $size);
            if ($score < $bestScore) {
                $bestScore = $score;
                $bestMask = $mask;
                $bestMatrix = $candidate;
            }
        }

        unset($bestMask);

        return self::renderSvg($bestMatrix, $size, $pixelSize);
    }

    /**
     * Return a base64 SVG data URI suitable for <img> tags and DomPDF.
     */
    public static function dataUri(string $payload, int $pixelSize = 148): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(self::svg($payload, $pixelSize));
    }

    private static function pickVersion(int $byteLength): ?int
    {
        foreach (self::VERSIONS as $ver => $spec) {
            // 4-bit mode + 8-bit length + payload bytes <= totalDataCodewords * 8
            if ($byteLength + 2 <= $spec[1]) {
                return $ver;
            }
        }

        return null;
    }

    /**
     * @param  array<int, int>  $bytes
     * @return array<int, int>
     */
    private static function encodeByteMode(array $bytes, int $dataCapacity): array
    {
        $bits = [];
        // Mode indicator: Byte (0100)
        self::appendBits($bits, 0b0100, 4);
        // Character count indicator (8 bits for versions 1-9)
        self::appendBits($bits, count($bytes), 8);

        foreach ($bytes as $b) {
            self::appendBits($bits, $b, 8);
        }

        $maxBits = $dataCapacity * 8;
        $terminator = min(4, $maxBits - count($bits));
        self::appendBits($bits, 0, $terminator);

        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }

        $codewords = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $val = 0;
            for ($j = 0; $j < 8; $j++) {
                $val = ($val << 1) | $bits[$i + $j];
            }
            $codewords[] = $val;
        }

        $padBytes = [0xEC, 0x11];
        $padIdx = 0;
        while (count($codewords) < $dataCapacity) {
            $codewords[] = $padBytes[$padIdx % 2];
            $padIdx++;
        }

        return $codewords;
    }

    /**
     * @param  array<int, int>  $bits
     */
    private static function appendBits(array &$bits, int $value, int $length): void
    {
        for ($i = $length - 1; $i >= 0; $i--) {
            $bits[] = ($value >> $i) & 1;
        }
    }

    /**
     * @param  array<int, int>  $dataCodewords
     * @return array<int, int>
     */
    private static function buildInterleavedCodewords(array $dataCodewords, int $ecPerBlock, int $blockCount): array
    {
        $blockDataSize = intdiv(count($dataCodewords), $blockCount);
        $dataBlocks = [];
        $ecBlocks = [];

        $generator = self::rsGenerator($ecPerBlock);

        for ($b = 0; $b < $blockCount; $b++) {
            $slice = array_slice($dataCodewords, $b * $blockDataSize, $blockDataSize);
            $dataBlocks[] = $slice;
            $ecBlocks[] = self::rsRemainder($slice, $generator);
        }

        $result = [];
        for ($i = 0; $i < $blockDataSize; $i++) {
            for ($b = 0; $b < $blockCount; $b++) {
                $result[] = $dataBlocks[$b][$i];
            }
        }
        for ($i = 0; $i < $ecPerBlock; $i++) {
            for ($b = 0; $b < $blockCount; $b++) {
                $result[] = $ecBlocks[$b][$i];
            }
        }

        return $result;
    }

    /**
     * @return array<int, int>
     */
    private static function rsGenerator(int $degree): array
    {
        $poly = [1];
        $root = 1;

        for ($i = 0; $i < $degree; $i++) {
            $next = array_fill(0, count($poly) + 1, 0);
            for ($j = 0; $j < count($poly); $j++) {
                $next[$j] ^= $poly[$j];
                $next[$j + 1] ^= self::gfMul($poly[$j], $root);
            }
            $poly = $next;
            $root = self::gfMul($root, 2);
        }

        return array_slice($poly, 1);
    }

    /**
     * @param  array<int, int>  $data
     * @param  array<int, int>  $generator
     * @return array<int, int>
     */
    private static function rsRemainder(array $data, array $generator): array
    {
        $degree = count($generator);
        $rem = array_fill(0, $degree, 0);

        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($rem);
            $rem[] = 0;
            for ($i = 0; $i < $degree; $i++) {
                $rem[$i] ^= self::gfMul($generator[$i], $factor);
            }
        }

        return $rem;
    }

    private static function gfMul(int $a, int $b): int
    {
        $res = 0;
        for ($i = 0; $i < 8; $i++) {
            if (($b & 1) !== 0) {
                $res ^= $a;
            }
            $carry = ($a & 0x80) !== 0;
            $a = ($a << 1) & 0xFF;
            if ($carry) {
                $a ^= 0x1D;
            }
            $b >>= 1;
        }

        return $res;
    }

    /**
     * @return array{0: array<int, array<int, bool>>, 1: array<int, array<int, bool>>}
     */
    private static function createBaseMatrix(int $size, ?int $alignCenter): array
    {
        $matrix = array_fill(0, $size, array_fill(0, $size, false));
        $isFunction = array_fill(0, $size, array_fill(0, $size, false));

        // Finder patterns + separators
        self::drawFinder($matrix, $isFunction, 0, 0, $size);
        self::drawFinder($matrix, $isFunction, 0, $size - 7, $size);
        self::drawFinder($matrix, $isFunction, $size - 7, 0, $size);

        // Timing patterns
        for ($i = 8; $i < $size - 8; $i++) {
            $dark = ($i % 2) === 0;
            $matrix[6][$i] = $dark;
            $isFunction[6][$i] = true;
            $matrix[$i][6] = $dark;
            $isFunction[$i][6] = true;
        }

        // Alignment pattern (Versions 2..6 have single center at (alignCenter, alignCenter))
        if ($alignCenter !== null) {
            for ($dr = -2; $dr <= 2; $dr++) {
                for ($dc = -2; $dc <= 2; $dc++) {
                    $dist = max(abs($dr), abs($dc));
                    $matrix[$alignCenter + $dr][$alignCenter + $dc] = ($dist !== 1);
                    $isFunction[$alignCenter + $dr][$alignCenter + $dc] = true;
                }
            }
        }

        // Reserve format info areas & dark module
        for ($i = 0; $i <= 8; $i++) {
            if ($i !== 6) {
                $isFunction[8][$i] = true;
                $isFunction[$i][8] = true;
            }
        }
        for ($i = $size - 8; $i < $size; $i++) {
            $isFunction[8][$i] = true;
            $isFunction[$i][8] = true;
        }
        $matrix[$size - 8][8] = true;
        $isFunction[$size - 8][8] = true;

        return [$matrix, $isFunction];
    }

    /**
     * @param  array<int, array<int, bool>>  $matrix
     * @param  array<int, array<int, bool>>  $isFunction
     */
    private static function drawFinder(array &$matrix, array &$isFunction, int $row, int $col, int $size): void
    {
        for ($dr = -1; $dr <= 7; $dr++) {
            for ($dc = -1; $dc <= 7; $dc++) {
                $r = $row + $dr;
                $c = $col + $dc;
                if ($r < 0 || $r >= $size || $c < 0 || $c >= $size) {
                    continue;
                }
                $dist = max(abs($dr - 3), abs($dc - 3));
                $matrix[$r][$c] = ($dr >= 0 && $dr <= 6 && $dc >= 0 && $dc <= 6) && ($dist !== 2);
                $isFunction[$r][$c] = true;
            }
        }
    }

    /**
     * @param  array<int, array<int, bool>>  $matrix
     * @param  array<int, array<int, bool>>  $isFunction
     * @param  array<int, int>  $codewords
     */
    private static function placeDataBits(array &$matrix, array $isFunction, array $codewords, int $size): void
    {
        $bitIdx = 0;
        $totalBits = count($codewords) * 8;
        $upward = true;

        for ($col = $size - 1; $col >= 1; $col -= 2) {
            if ($col === 6) {
                $col = 5;
            }

            for ($step = 0; $step < $size; $step++) {
                $r = $upward ? ($size - 1 - $step) : $step;
                for ($offset = 0; $offset < 2; $offset++) {
                    $c = $col - $offset;
                    if (! $isFunction[$r][$c]) {
                        $dark = false;
                        if ($bitIdx < $totalBits) {
                            $byte = $codewords[intdiv($bitIdx, 8)];
                            $dark = (($byte >> (7 - ($bitIdx % 8))) & 1) === 1;
                            $bitIdx++;
                        }
                        $matrix[$r][$c] = $dark;
                    }
                }
            }

            $upward = ! $upward;
        }
    }

    /**
     * @param  array<int, array<int, bool>>  $matrix
     * @param  array<int, array<int, bool>>  $isFunction
     * @return array<int, array<int, bool>>
     */
    private static function applyMask(array $matrix, array $isFunction, int $mask, int $size): array
    {
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                if ($isFunction[$r][$c]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => (($r + $c) % 2) === 0,
                    1 => ($r % 2) === 0,
                    2 => ($c % 3) === 0,
                    3 => (($r + $c) % 3) === 0,
                    4 => ((intdiv($r, 2) + intdiv($c, 3)) % 2) === 0,
                    5 => ((($r * $c) % 2) + (($r * $c) % 3)) === 0,
                    6 => (((($r * $c) % 2) + (($r * $c) % 3)) % 2) === 0,
                    7 => (((($r + $c) % 2) + (($r * $c) % 3)) % 2) === 0,
                    default => false,
                };
                if ($invert) {
                    $matrix[$r][$c] = ! $matrix[$r][$c];
                }
            }
        }

        return $matrix;
    }

    /**
     * @param  array<int, array<int, bool>>  $matrix
     */
    private static function writeFormatBits(array &$matrix, int $mask, int $size): void
    {
        // EC Level L = 01
        $data = (0b01 << 3) | ($mask & 0b111);
        $rem = $data << 10;
        for ($i = 4; $i >= 0; $i--) {
            if (($rem & (1 << ($i + 10))) !== 0) {
                $rem ^= (0x537 << $i);
            }
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;

        // Around top-left finder
        $topLeftCols = [0, 1, 2, 3, 4, 5, 7, 8];
        for ($i = 0; $i < 8; $i++) {
            $matrix[8][$topLeftCols[$i]] = (($bits >> (14 - $i)) & 1) === 1;
        }
        $topLeftRows = [7, 5, 4, 3, 2, 1, 0];
        for ($i = 0; $i < 7; $i++) {
            $matrix[$topLeftRows[$i]][8] = (($bits >> (6 - $i)) & 1) === 1;
        }

        // Bottom-left and top-right copies
        for ($i = 0; $i < 7; $i++) {
            $matrix[$size - 1 - $i][8] = (($bits >> (14 - $i)) & 1) === 1;
        }
        for ($i = 0; $i < 8; $i++) {
            $matrix[8][$size - 8 + $i] = (($bits >> (7 - $i)) & 1) === 1;
        }
    }

    /**
     * @param  array<int, array<int, bool>>  $matrix
     */
    private static function penaltyScore(array $matrix, int $size): int
    {
        $penalty = 0;

        // Horizontal and vertical runs of >= 5 identical modules
        for ($r = 0; $r < $size; $r++) {
            $runH = 1;
            $runV = 1;
            for ($c = 1; $c < $size; $c++) {
                if ($matrix[$r][$c] === $matrix[$r][$c - 1]) {
                    $runH++;
                } else {
                    if ($runH >= 5) {
                        $penalty += $runH - 2;
                    }
                    $runH = 1;
                }

                if ($matrix[$c][$r] === $matrix[$c - 1][$r]) {
                    $runV++;
                } else {
                    if ($runV >= 5) {
                        $penalty += $runV - 2;
                    }
                    $runV = 1;
                }
            }
            if ($runH >= 5) {
                $penalty += $runH - 2;
            }
            if ($runV >= 5) {
                $penalty += $runV - 2;
            }
        }

        // 2x2 blocks of same color
        for ($r = 0; $r < $size - 1; $r++) {
            for ($c = 0; $c < $size - 1; $c++) {
                $color = $matrix[$r][$c];
                if ($color === $matrix[$r][$c + 1] && $color === $matrix[$r + 1][$c] && $color === $matrix[$r + 1][$c + 1]) {
                    $penalty += 3;
                }
            }
        }

        return $penalty;
    }

    /**
     * @param  array<int, array<int, bool>>  $matrix
     */
    private static function renderSvg(array $matrix, int $size, int $pixelSize): string
    {
        $quiet = 4;
        $dim = $size + ($quiet * 2);
        $path = '';

        for ($r = 0; $r < $size; $r++) {
            $y = $r + $quiet;
            for ($c = 0; $c < $size; $c++) {
                if ($matrix[$r][$c]) {
                    $x = $c + $quiet;
                    $path .= "M{$x} {$y}h1v1h-1z";
                }
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" width="'.$pixelSize.'" height="'.$pixelSize.'" viewBox="0 0 '.$dim.' '.$dim.'" shape-rendering="crispEdges" role="img" aria-label="QR Code Tiket">'
            .'<rect width="100%" height="100%" fill="#ffffff"/>'
            .'<path d="'.$path.'" fill="#0f172a"/>'
            .'</svg>';
    }
}
