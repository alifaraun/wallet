<?php

namespace Alifaraun\Wallet\Events;

use Alifaraun\Wallet\Models\Wallet;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class WalletCreated implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly Wallet $wallet) {}
}
