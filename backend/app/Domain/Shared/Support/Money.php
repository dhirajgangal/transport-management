<?php

namespace App\Domain\Shared\Support;

use InvalidArgumentException;

/**
 * Exact INR money helpers (DECIMAL(14,2) / 2 decimal places).
 *
 * Authoritative arithmetic uses BCMath — never PHP float for financial amounts (T-04 / Phase 4A).
 * API serialization always uses string amounts.
 */
final class Money
{
    public const SCALE = 2;

    /** What a typed amount may look like: it must fit DECIMAL(14,2). */
    public const INPUT_PATTERN = '/^-?\d{1,12}(\.\d{1,2})?$/';

    public static function normalize(string $amount): string
    {
        if (! preg_match('/^-?\d+(\.\d{1,'.self::SCALE.'})?$/', $amount)) {
            throw new InvalidArgumentException('Invalid monetary amount format.');
        }

        return self::format(bcadd($amount, '0', self::SCALE));
    }

    public static function normalizeQuantity(string $quantity, int $scale = 3): string
    {
        if ($scale < 1 || $scale > 6) {
            throw new InvalidArgumentException('Invalid quantity scale.');
        }

        if (! preg_match('/^\d+(\.\d{1,'.$scale.'})?$/', $quantity)) {
            throw new InvalidArgumentException('Invalid quantity format.');
        }

        return bcadd($quantity, '0', $scale);
    }

    public static function toApiString(string|int|float $amount): string
    {
        if (is_float($amount)) {
            // Read-path only for Eloquent decimal casts; never use float for authoritative math.
            $amount = sprintf('%.'.self::SCALE.'F', $amount);
        }

        return self::normalize((string) $amount);
    }

    /**
     * Multiply decimal factors (quantity/rate allowed with extra precision) and round half-up to $scale.
     */
    public static function multiply(string $left, string $right, int $scale = self::SCALE): string
    {
        $leftNorm = self::assertDecimal($left);
        $rightNorm = self::assertDecimal($right);
        $product = bcmul($leftNorm, $rightNorm, $scale + 6);

        return self::roundHalfUp($product, $scale);
    }

    /**
     * Apply a percentage (e.g. "12.00" = 12%) to an amount using BCMath.
     */
    public static function percentOf(string $amount, string $percent, int $scale = self::SCALE): string
    {
        $factor = bcdiv(self::assertDecimal($percent), '100', 12);

        return self::multiply($amount, $factor, $scale);
    }

    public static function divide(string $amount, string $divisor, int $scale = self::SCALE): string
    {
        if (bccomp(self::assertDecimal($divisor), '0', 12) === 0) {
            throw new InvalidArgumentException('Division by zero.');
        }

        $quotient = bcdiv(self::assertDecimal($amount), self::assertDecimal($divisor), $scale + 6);

        return self::roundHalfUp($quotient, $scale);
    }

    public static function add(string ...$amounts): string
    {
        $sum = '0.00';
        foreach ($amounts as $amount) {
            $sum = bcadd($sum, self::normalize($amount), self::SCALE);
        }

        return self::format($sum);
    }

    public static function subtract(string $left, string $right): string
    {
        return self::format(bcsub(self::normalize($left), self::normalize($right), self::SCALE));
    }

    public static function compare(string $left, string $right): int
    {
        return bccomp(self::normalize($left), self::normalize($right), self::SCALE);
    }

    public static function isZero(string $amount): bool
    {
        return self::compare($amount, '0.00') === 0;
    }

    public static function isPositive(string $amount): bool
    {
        return self::compare($amount, '0.00') === 1;
    }

    public static function abs(string $amount): string
    {
        $normalized = self::normalize($amount);

        return str_starts_with($normalized, '-')
            ? substr($normalized, 1)
            : $normalized;
    }

    public static function negate(string $amount): string
    {
        return self::subtract('0.00', self::normalize($amount));
    }

    public static function roundHalfUp(string $amount, int $scale = self::SCALE): string
    {
        $amount = self::assertDecimal($amount);
        $negative = str_starts_with($amount, '-');
        $abs = $negative ? substr($amount, 1) : $amount;

        $factor = bcpow('10', (string) $scale, 0);
        $scaled = bcmul($abs, $factor, $scale + 6);
        $whole = self::integerPart($scaled);
        $fraction = bcsub($scaled, $whole, $scale + 6);

        if (bccomp($fraction, '0.5', $scale + 6) >= 0) {
            $whole = bcadd($whole, '1', 0);
        }

        $rounded = bcdiv($whole, $factor, $scale);
        $formatted = self::formatAtScale($rounded, $scale);

        return $negative && bccomp($formatted, '0', $scale) !== 0
            ? '-'.$formatted
            : $formatted;
    }

    private static function assertDecimal(string $amount): string
    {
        if (! preg_match('/^-?\d+(\.\d+)?$/', $amount)) {
            throw new InvalidArgumentException('Invalid monetary amount format.');
        }

        return $amount;
    }

    private static function format(string $amount): string
    {
        return self::formatAtScale(bcadd($amount, '0', self::SCALE), self::SCALE);
    }

    private static function formatAtScale(string $amount, int $scale): string
    {
        if (! str_contains($amount, '.')) {
            return $amount.'.'.str_repeat('0', $scale);
        }

        [$whole, $fraction] = explode('.', $amount, 2);
        $fraction = str_pad(substr($fraction, 0, $scale), $scale, '0');

        return $whole.'.'.$fraction;
    }

    private static function integerPart(string $amount): string
    {
        if (str_contains($amount, '.')) {
            return explode('.', $amount, 2)[0];
        }

        return $amount;
    }
}
