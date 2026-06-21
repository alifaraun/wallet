<?php

namespace Alifaraun\Wallet\Support;

use Alifaraun\Wallet\Contracts\CurrencyRepository;
use Alifaraun\Wallet\Exceptions\InvalidAmountException;

/**
 * Converts between major units (what callers use, e.g. 12.50) and integer minor
 * units (how everything is stored/computed, e.g. 1250). All arithmetic in the
 * package happens on the integer side; this is the only boundary that touches
 * floats, and it rounds rather than truncates.
 */
class Money
{
    /**
     * Optional explicit override (e.g. for use outside a Laravel container).
     * When null, the bound CurrencyRepository is resolved from the container on
     * each call so runtime re-binds (and tests) are always respected.
     */
    private static ?CurrencyRepository $override = null;

    public static function useRepository(?CurrencyRepository $repository): void
    {
        self::$override = $repository;
    }

    public static function repository(): CurrencyRepository
    {
        return self::$override ?? app(CurrencyRepository::class);
    }

    public static function decimals(string $currency): int
    {
        return self::repository()->decimals($currency);
    }

    /**
     * Major units -> integer minor units. Accepts string to avoid float input
     * imprecision. Rounds to the nearest minor unit.
     */
    public static function toMinor(int|float|string $amount, string $currency): int
    {
        $decimals = self::decimals($currency);
        $factor = 10 ** $decimals;

        // Normalize to a string-safe numeric, then multiply and round.
        $value = is_string($amount) ? (float) $amount : $amount;

        $scaled = round($value * $factor);

        // Guard the float->int boundary: casting a value outside the integer range
        // to int is platform-defined (and would silently wrap/zero), so reject it
        // instead of storing a corrupted balance. Compared against 2**63 (a float)
        // rather than PHP_INT_MAX: PHP_INT_MAX promotes to 2**63 as a float, so a
        // ">" check would let the exact boundary slip through to an unsafe cast.
        // -2**63 == PHP_INT_MIN is exactly representable, so it stays allowed. Note
        // that float only represents integers exactly up to ~2^53, so keep
        // individual amounts well below that.
        $limit = 2 ** 63;
        if (!is_finite($scaled) || $scaled >= $limit || $scaled < -$limit) {
            throw InvalidAmountException::overflow((float) $value);
        }

        return (int) $scaled;
    }

    /**
     * Integer minor units -> major-unit float.
     */
    public static function toMajor(int $minor, string $currency): float
    {
        $decimals = self::decimals($currency);
        $factor = 10 ** $decimals;

        return $minor / $factor;
    }
}
