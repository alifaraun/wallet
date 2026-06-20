<?php

namespace Alifaraun\Wallet\Support;

use Alifaraun\Wallet\Models\WalletLimit;

/**
 * The effective debit limits for a wallet + type, after walking the override
 * hierarchy. All bounds are in minor units; null = unlimited for that bound.
 * The matched rule(s) are carried so exceptions can reference the exact row.
 */
class LimitResolution
{
    public function __construct(public readonly ?int $min = null, public readonly ?int $max = null, public readonly ?int $dailyMin = null, public readonly ?int $dailyMax = null, public readonly ?WalletLimit $minRule = null, public readonly ?WalletLimit $maxRule = null, public readonly ?WalletLimit $dailyMinRule = null, public readonly ?WalletLimit $dailyMaxRule = null) {}

    public static function unlimited(): self
    {
        return new self;
    }
}
