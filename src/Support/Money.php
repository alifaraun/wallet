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
     * Largest minor-unit magnitude the package will store. Equal to 2**53 — the
     * point up to which every integer is exactly representable as a float, so
     * every amount, fee, net_amount and balance can round-trip through the
     * MoneyCast float boundary without silent precision loss. Amounts (and
     * resulting balances) beyond this are rejected rather than stored imprecisely,
     * even though the BIGINT columns could physically hold more (up to ~2**63).
     */
    public const MAX_SAFE_MINOR = 2 ** 53;

    /**
     * Hard ceiling on a currency's decimal precision. Beyond this, even a tiny
     * major-unit amount scales past MAX_SAFE_MINOR, so the currency cannot be
     * represented exactly by this float-boundary design (an 18-decimal "wei"-style
     * currency, for instance, is fundamentally unsafe here). Currencies declaring
     * more decimals are rejected at definition time with a clear error.
     */
    public const MAX_DECIMALS = 15;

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

        // Guard the float boundary at the exact-integer limit (2**53), not the
        // wider int/BIGINT limit (~2**63). Past 2**53 a float can no longer
        // represent every integer, so both the multiply above and any later
        // MoneyCast read would silently lose precision — a corrupted balance is
        // worse than a rejected amount. Rejecting here keeps every stored minor
        // value exactly representable, so reads round-trip faithfully. (A
        // non-finite $scaled — e.g. from an absurd decimals count making $factor
        // INF — is caught by the same check.)
        if (!is_finite($scaled) || abs($scaled) > self::MAX_SAFE_MINOR) {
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
