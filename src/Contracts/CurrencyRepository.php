<?php

namespace Alifaraun\Wallet\Contracts;

interface CurrencyRepository
{
    /**
     * Whether the given currency code is known/usable.
     */
    public function exists(string $code): bool;

    /**
     * Number of minor-unit decimal places for the currency (e.g. 2 for USD, 8 for BTC).
     */
    public function decimals(string $code): int;

    /**
     * Display symbol for the currency.
     */
    public function symbol(string $code): string;
}
