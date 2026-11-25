<?php

namespace App\Support;

/**
 * Decimal-safe money helpers (BCMath) with half-up rounding.
 *
 * Currency policy (Phase 5.12.10 — documents existing Phase 5 behaviour):
 * - Document / line money scale: 2
 * - Unit price scale: 4
 * - Percent scale: 2
 * - Rounding mode: half-up away from zero (matches PHP round() default)
 */
final class Money
{
    public const SCALE = 2;

    public const UNIT_SCALE = 4;

    public const PERCENT_SCALE = 2;

    public static function normalize(string|int|float $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value)) {
            // High-precision decimal string without scientific notation.
            return rtrim(rtrim(sprintf('%.12F', $value), '0'), '.') ?: '0';
        }

        $value = trim($value);

        return $value === '' ? '0' : $value;
    }

    /**
     * Round half-up to $scale decimal places; returns float for Eloquent decimal casts.
     */
    public static function round(string|int|float $value, int $scale = self::SCALE): float
    {
        $normalized = self::normalize($value);
        $negative = bccomp($normalized, '0', 12) < 0;
        $abs = $negative ? bcmul($normalized, '-1', 12) : $normalized;

        $factor = bcpow('10', (string) $scale, 0);
        // Extra digits so the half-up decision is stable.
        $scaled = bcmul($abs, $factor, $scale + 6);
        $adjusted = bcadd($scaled, '0.5', $scale + 6);
        $truncated = bcdiv($adjusted, '1', 0);
        $rounded = bcdiv($truncated, $factor, $scale);

        if ($negative && bccomp($rounded, '0', $scale) !== 0) {
            $rounded = bcmul($rounded, '-1', $scale);
        }

        return (float) $rounded;
    }

    public static function mul(string|int|float $a, string|int|float $b, int $scale = 8): string
    {
        return bcmul(self::normalize($a), self::normalize($b), $scale);
    }

    public static function div(string|int|float $a, string|int|float $b, int $scale = 8): string
    {
        return bcdiv(self::normalize($a), self::normalize($b), $scale);
    }

    public static function add(string|int|float $a, string|int|float $b, int $scale = 8): string
    {
        return bcadd(self::normalize($a), self::normalize($b), $scale);
    }

    public static function sub(string|int|float $a, string|int|float $b, int $scale = 8): string
    {
        return bcsub(self::normalize($a), self::normalize($b), $scale);
    }

    /**
     * @return int -1 if $a < $b, 0 if equal, 1 if $a > $b
     */
    public static function compare(string|int|float $a, string|int|float $b, int $scale = self::SCALE): int
    {
        return bccomp(self::normalize($a), self::normalize($b), $scale);
    }

    public static function equal(string|int|float $a, string|int|float $b, int $scale = self::SCALE): bool
    {
        return self::compare($a, $b, $scale) === 0;
    }

    public static function isZero(string|int|float $value, int $scale = self::SCALE): bool
    {
        return self::equal($value, '0', $scale);
    }

    public static function isPositive(string|int|float $value, int $scale = self::SCALE): bool
    {
        return self::compare($value, '0', $scale) > 0;
    }

    public static function isNegative(string|int|float $value, int $scale = self::SCALE): bool
    {
        return self::compare($value, '0', $scale) < 0;
    }

    /** Format as fixed-scale decimal string (no float). */
    public static function format(string|int|float $value, int $scale = self::SCALE): string
    {
        return bcadd(self::normalize($value), '0', $scale);
    }
}
