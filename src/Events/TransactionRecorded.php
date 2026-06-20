<?php

namespace Alifaraun\Wallet\Events;

use Alifaraun\Wallet\Models\Wallet;
use Alifaraun\Wallet\Models\WalletTransaction;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class TransactionRecorded implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly WalletTransaction $transaction, public readonly Wallet $wallet) {}
}
