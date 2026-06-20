<?php

namespace Alifaraun\Wallet\Casts;

use Alifaraun\Wallet\Support\Money;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Casts an integer minor-unit DB column to/from a major-unit float, using the
 * model's own `currency` attribute to determine the decimal precision.
 *
 * Reads `currency` from the raw $attributes array, so it is independent of
 * attribute hydration order on get(). On set(), it tolerates currency not yet
 * being present (returns the raw integer untouched in that edge case — the
 * WalletManager writes integer columns directly and never relies on this path).
 *
 * @implements CastsAttributes<float|null, float|int|string|null>
 */
class MoneyCast implements CastsAttributes
{
    public function __construct(protected string $currencyKey = 'currency') {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?float
    {
        if ($value === null) {
            return null;
        }

        $currency = $attributes[$this->currencyKey] ?? null;

        if ($currency === null) {
            return (float) $value;
        }

        return Money::toMajor((int) $value, $currency);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, int|null>
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): array
    {
        if ($value === null) {
            return [$key => null];
        }

        $currency = $attributes[$this->currencyKey] ?? $model->getAttribute($this->currencyKey);

        if ($currency === null) {
            // No currency context yet; store the value as-is (already minor units).
            return [$key => (int) $value];
        }

        return [$key => Money::toMinor($value, $currency)];
    }
}
