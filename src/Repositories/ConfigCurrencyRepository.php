<?php

namespace Alifaraun\Wallet\Repositories;

use Alifaraun\Wallet\Contracts\CurrencyRepository;
use Alifaraun\Wallet\Exceptions\UnknownCurrencyException;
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
        return (int) $this->get($code)['decimals'];
    }

    public function symbol(string $code): string
    {
        return (string) $this->get($code)['symbol'];
    }

    /**
     * @return array{decimals: int, symbol: string}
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
     * @return array<string, array{decimals: int, symbol: string}>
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
