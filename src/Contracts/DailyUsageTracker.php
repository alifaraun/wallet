<?php

namespace Alifaraun\Wallet\Contracts;

use Alifaraun\Wallet\Models\Wallet;

/**
 * Answers "how much has this wallet moved today, in this direction?" and records
 * new movement. All amounts are positive magnitudes in minor units.
 *
 * Implementations are always called inside the wallet's FOR UPDATE transaction,
 * so they do not need their own locking.
 */
interface DailyUsageTracker
{
    /**
     * Sum of today's movement magnitude for the given direction (minor units).
     */
    public function total(Wallet $wallet, bool $debit): int;

    /**
     * Record a movement magnitude for today (minor units).
     */
    public function record(Wallet $wallet, bool $debit, int $minorAmount): void;
}
