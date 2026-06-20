<?php

namespace Alifaraun\Wallet\Support;

/**
 * The sole authority for credit limits: a flat, per-currency config block with a
 * 'default' fallback. No DB, no hierarchy. Returns bounds in minor units.
 */
class CreditLimits
{
    /**
     * @return array{min: ?int, max: ?int, daily_min: ?int, daily_max: ?int}
     */
    public static function for(string $currency): array
    {
        $config = config('wallet.limits.credit', []);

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
