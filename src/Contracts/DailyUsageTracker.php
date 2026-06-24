<?php

namespace Alifaraun\Wallet\Contracts;

use Alifaraun\Wallet\Models\Wallet;
use Carbon\CarbonInterface;

/**
 * Answers "how much has this wallet moved today, in this direction?" and records
 * new movement. All amounts are positive magnitudes in minor units.
 *
 * Implementations are always called inside the wallet's FOR UPDATE transaction,
 * so they do not need their own locking.
 *
 * The optional $at instant is the single point in time the manager captures once
 * per movement and passes to BOTH total() and record(), so the enforcement read
 * and the usage write always resolve to the same calendar day even if the wall
 * clock ticks across midnight mid-transaction. When null, "now" is used.
 */
interface DailyUsageTracker
{
    /**
     * Sum of the day's movement magnitude for the given direction (minor units).
     */
    public function total(Wallet $wallet, bool $debit, ?CarbonInterface $at = null): int;

    /**
     * Record a movement magnitude for the day (minor units).
     */
    public function record(Wallet $wallet, bool $debit, int $minorAmount, ?CarbonInterface $at = null): void;
}
