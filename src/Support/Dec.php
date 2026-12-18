<?php

declare(strict_types=1);

namespace TaxBridge\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Exact decimal helpers. Money is never held as a float.
 * Values move around the app as plain decimal strings ("1234.50") and are
 * turned into BigDecimal only for arithmetic.
 */
final class Dec
{
    public static function of(string|int|null $v): BigDecimal
    {
        if ($v === null || $v === '') {
            return BigDecimal::zero();
        }
        return BigDecimal::of((string) $v);
    }

    /** Parse user input such as "AED 1,200.50", "5%", " 12 " into a decimal string, or null if not a number. */
    public static function parse(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }
        if (is_int($v)) {
            return (string) $v;
        }
        if (is_float($v)) {
            // Spreadsheet cells come back as floats; keep up to 10 places then trim.
            $s = rtrim(rtrim(number_format($v, 10, '.', ''), '0'), '.');
            return $s === '-0' ? '0' : $s;
        }
        $s = trim((string) $v);
        if ($s === '') {
            return null;
        }
        $neg = false;
        if (preg_match('/^\((.*)\)$/', $s, $m)) { // accounting negative (123.00)
            $s = $m[1];
            $neg = true;
        }
        $s = preg_replace('/[A-Za-z%\s\x{00A0}]/u', '', $s) ?? '';
        $s = str_replace(',', '', $s);
        if (!preg_match('/^-?\d+(\.\d+)?$|^-?\.\d+$/', $s)) {
            return null;
        }
        if (str_starts_with($s, '.') || str_starts_with($s, '-.')) {
            $s = str_replace('.', '0.', $s);
        }
        $d = BigDecimal::of($s);
        if ($neg) {
            $d = $d->negated();
        }
        return (string) $d->stripTrailingZeros()->toScale(max(0, $d->stripTrailingZeros()->getScale()));
    }

    public static function round2(BigDecimal $d): BigDecimal
    {
        return $d->toScale(2, RoundingMode::HALF_UP);
    }

    public static function money(string|int|BigDecimal|null $v): string
    {
        $d = $v instanceof BigDecimal ? $v : self::of($v);
        return (string) self::round2($d);
    }

    public static function eq(string|null $a, string|null $b): bool
    {
        return self::of($a)->isEqualTo(self::of($b));
    }

    public static function scale(string $v): int
    {
        $p = strpos($v, '.');
        return $p === false ? 0 : strlen($v) - $p - 1;
    }

    /** Format for display: 1,234.50 */
    public static function fmt(string|null $v, int $places = 2): string
    {
        if ($v === null || $v === '') {
            return '';
        }
        $d = self::of($v)->toScale($places, RoundingMode::HALF_UP);
        $neg = $d->isNegative();
        $s = (string) $d->abs();
        [$int, $frac] = array_pad(explode('.', $s), 2, '');
        $int = strrev(implode(',', str_split(strrev($int), 3)));
        return ($neg ? '-' : '') . $int . ($places > 0 ? '.' . $frac : '');
    }
}
