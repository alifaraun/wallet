<?php

namespace Alifaraun\Wallet\Events;

use Alifaraun\Wallet\Exceptions\WalletException;
use Alifaraun\Wallet\Models\Wallet;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired synchronously right before a limit exception propagates (observability
 * hook). NOT after-commit: the surrounding transaction is about to roll back.
 */
class LimitBreached
{
    use Dispatchable;

    public function __construct(public readonly Wallet $wallet, public readonly WalletException $exception) {}
}
