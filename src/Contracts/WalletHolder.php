<?php

namespace Alifaraun\Wallet\Contracts;

use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Marker contract for any model that can own wallets. Implement this and
 * `use Alifaraun\Wallet\Concerns\HasWallets` on the host model.
 */
interface WalletHolder
{
    public function wallets(): MorphMany;
}
