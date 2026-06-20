<?php

namespace Alifaraun\Wallet\Contracts;

use Alifaraun\Wallet\Models\Wallet;
use Alifaraun\Wallet\Support\LimitResolution;

interface LimitResolver
{
    /**
     * Resolve the effective debit limits for a wallet + transaction type.
     */
    public function resolve(Wallet $wallet, string $currency, string|\BackedEnum|null $type): LimitResolution;
}
