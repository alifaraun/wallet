<?php

namespace Alifaraun\Wallet\Repositories;

use Alifaraun\Wallet\Contracts\CurrencyRepository;
use Alifaraun\Wallet\Exceptions\UnknownCurrencyException;
use Alifaraun\Wallet\Models\Currency;
use Alifaraun\Wallet\Support\Money;
use Illuminate\Support\Str;

/**
 * Optional DB-backed currency source reading the package's `currencies` table.
 * Bind via config('wallet.currency_repository'). Lookups are memoized on the
 * resolved instance; since the package binds it as a singleton, that means for
 * the lifetime of the container (a request in php-fpm, or until the worker
 * restarts under Octane/queues — flush by re-resolving if you mutate currencies
 * at runtime).
 */
class EloquentCurrencyRepository implements CurrencyRepository
{
    /**
     * @var array<string, Currency|null>
     */
    protected array $cache = [];

    public function exists(string $code): bool
    {
        return $this->find($code) !== null;
    }

    public function decimals(string $code): int
    {
        $decimals = (int) $this->getOrFail($code)->decimals;

        // Reject a precision too high to represent exactly on the float boundary
        // (see Money::MAX_DECIMALS) instead of corrupting amounts later.
        if ($decimals < 0 || $decimals > Money::MAX_DECIMALS) {
            throw new \RuntimeException(sprintf(
                'Currency "%s" is misconfigured: "decimals" must be between 0 and %d, got %d.',
                $this->normalize($code),
                Money::MAX_DECIMALS,
                $decimals
            ));
        }

        return $decimals;
    }

    public function symbol(string $code): string
    {
        return (string) $this->getOrFail($code)->symbol;
    }

    protected function getOrFail(string $code): Currency
    {
        return $this->find($code) ?? throw UnknownCurrencyException::code($this->normalize($code));
    }

    protected function find(string $code): ?Currency
    {
        $code = $this->normalize($code);

        if (!array_key_exists($code, $this->cache)) {
            $this->cache[$code] = Currency::query()
                ->where('code', $code)
                ->where('is_active', true)
                ->first();
        }

        return $this->cache[$code];
    }

    protected function normalize(string $code): string
    {
        return Str::upper($code);
    }
}
