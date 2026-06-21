<?php

namespace Alifaraun\Wallet\Casts;

use Alifaraun\Wallet\Exceptions\MissingCurrencyContextException;
use Alifaraun\Wallet\Support\Money;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Casts an integer minor-unit DB column to/from a major-unit float, using the
 * model's own `currency` attribute to determine the decimal precision.
 *
 * Reads `currency` from the raw $attributes array, so it is independent of
 * attribute hydration order. If `currency` is absent on either get() or set(),
 * the precision is unknowable, so it throws MissingCurrencyContextException
 * rather than guessing — e.g. partially selecting a money column without its
 * currency. (The WalletManager writes integer columns directly via setMoneyMinor
 * /setBalanceMinor and never relies on this cast for its own writes.)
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
            throw MissingCurrencyContextException::forModel($model, $key, $this->currencyKey);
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
            throw MissingCurrencyContextException::forModel($model, $key, $this->currencyKey);
        }

        return [$key => Money::toMinor($value, $currency)];
    }
}
