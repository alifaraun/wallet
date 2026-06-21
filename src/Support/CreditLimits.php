<?php

namespace Alifaraun\Wallet\Support;

/**
 * The sole authority for credit limits: a flat, per-currency config block with a
 * 'default' fallback. No DB, no hierarchy. Returns bounds in minor units.
 *
 * A per-currency block REPLACES the 'default' block wholesale — it is selected or
 * not, never merged field-by-field with 'default'. So a per-currency override
 * should list every bound it cares about; any field it omits is treated as null
 * (unlimited), NOT inherited from 'default'.
 */
class CreditLimits
{
    /**
     * @return array{min: ?int, max: ?int, daily_min: ?int, daily_max: ?int}
     */
    public static function for(string $currency): array
    {
        $config = config('wallet.limits.credit', []);

        // Whole-block selection (not a per-field merge): the currency's block if
        // present, else 'default', else nothing.
        $bounds = $config[$currency] ?? $config['default'] ?? [];

        return [
            'min' => self::minor($bounds['min'] ?? null, $currency),
            'max' => self::minor($bounds['max'] ?? null, $currency),
            'daily_min' => self::minor($bounds['daily_min'] ?? null, $currency),
            'daily_max' => self::minor($bounds['daily_max'] ?? null, $currency),
        ];
    }

    private static function minor(int|float|string|null $value, string $currency): ?int
    {
        return $value === null ? null : Money::toMinor($value, $currency);
    }
}
