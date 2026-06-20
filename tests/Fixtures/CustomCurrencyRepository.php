<?php

namespace Alifaraun\Wallet\Tests\Fixtures;

use Alifaraun\Wallet\Contracts\CurrencyRepository;
use Alifaraun\Wallet\Exceptions\UnknownCurrencyException;
use Illuminate\Support\Str;

/**
 * Simulates a host that already has its own currency source. Backed by an
 * in-memory array, bound in place of the package default to prove the swap.
 */
class CustomCurrencyRepository implements CurrencyRepository
{
    /** @var array<string, array{decimals: int, symbol: string}> */
    public array $currencies = [
        'USD' => ['decimals' => 2, 'symbol' => '$'],
        'KWD' => ['decimals' => 3, 'symbol' => 'د.ك'],
    ];

    public function exists(string $code): bool
    {
        return array_key_exists(Str::upper($code), $this->currencies);
    }

    public function decimals(string $code): int
    {
        return $this->get($code)['decimals'];
    }

    public function symbol(string $code): string
    {
        return $this->get($code)['symbol'];
    }

    private function get(string $code): array
    {
        $code = Str::upper($code);

        return $this->currencies[$code] ?? throw UnknownCurrencyException::code($code);
    }
}
