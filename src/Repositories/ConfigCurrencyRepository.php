<?php

namespace Alifaraun\Wallet\Repositories;

use Alifaraun\Wallet\Contracts\CurrencyRepository;
use Alifaraun\Wallet\Exceptions\UnknownCurrencyException;
use Alifaraun\Wallet\Support\Money;
use Illuminate\Support\Str;

/**
 * Default zero-table currency source backed by config('wallet.currencies').
 * Keys are expected to be uppercase ISO-4217-style codes.
 */
class ConfigCurrencyRepository implements CurrencyRepository
{
    public function exists(string $code): bool
    {
        return array_key_exists($this->normalize($code), $this->all());
    }

    public function decimals(string $code): int
    {
        $decimals = $this->get($code)['decimals'] ?? null;

        // Fail loudly on a malformed entry rather than letting `(int) null` become
        // 0 (or a negative/float silently flip the minor-unit conversion), which
        // would corrupt every amount in that currency by a factor of 10+. The upper
        // bound (Money::MAX_DECIMALS) rejects precisions too high to represent
        // exactly on the float boundary, instead of letting normal amounts overflow
        // the safe-integer range one transaction at a time.
        if (!is_numeric($decimals) || (int) $decimals != $decimals || (int) $decimals < 0 || (int) $decimals > Money::MAX_DECIMALS) {
            throw new \RuntimeException(sprintf(
                'Currency "%s" is misconfigured: "decimals" must be an integer between 0 and %d, got %s.',
                $this->normalize($code),
                Money::MAX_DECIMALS,
                var_export($decimals, true)
            ));
        }

        return (int) $decimals;
    }

    public function symbol(string $code): string
    {
        return (string) ($this->get($code)['symbol'] ?? '');
    }

    /**
     * The raw, untrusted config entry for a currency. Shape is validated by the
     * callers (decimals()/symbol()), not asserted here — a host can put anything
     * in config('wallet.currencies').
     *
     * @return array<string, mixed>
     */
    protected function get(string $code): array
    {
        $code = $this->normalize($code);
        $all = $this->all();

        if (!array_key_exists($code, $all)) {
            throw UnknownCurrencyException::code($code);
        }

        return $all[$code];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function all(): array
    {
        return config('wallet.currencies', []);
    }

    protected function normalize(string $code): string
    {
        return Str::upper($code);
    }
}
