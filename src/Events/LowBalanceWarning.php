<?php

namespace Alifaraun\Wallet\Events;

use Alifaraun\Wallet\Enums\LowBalanceMode;
use Alifaraun\Wallet\Models\Wallet;
use Alifaraun\Wallet\Models\WalletTransaction;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired after a balance-decreasing movement commits and leaves the wallet at
 * or below its low_balance_threshold. Never fires for a movement that gets
 * rolled back (dispatched after commit, same guarantee as TransactionRecorded).
 */
class LowBalanceWarning implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly Wallet $wallet,
        public readonly WalletTransaction $transaction,
        public readonly float $threshold,
        public readonly float $balanceBefore,
        public readonly float $balanceAfter,
        public readonly LowBalanceMode $mode,
    ) {}
}
