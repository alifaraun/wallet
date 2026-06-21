<?php

namespace Alifaraun\Wallet\Support;

use Alifaraun\Wallet\Contracts\DailyUsageTracker;
use Alifaraun\Wallet\Models\Wallet;
use Alifaraun\Wallet\Models\WalletTransaction;
use Illuminate\Support\Carbon;

/**
 * Zero-extra-table daily totals: SUM(net_amount) over today's rows for the
 * wallet + direction. O(n) per call; intended for low/moderate traffic. The
 * record() call is a no-op (nothing to maintain).
 */
class LedgerSumUsage implements DailyUsageTracker
{
    public function total(Wallet $wallet, bool $debit): int
    {
        $tz = config('wallet.daily_window_timezone') ?: config('app.timezone', 'UTC');

        // The calendar-day window is defined in $tz, but `created_at` is stored in
        // the app timezone (Eloquent's freshTimestamp() wall-clock, no conversion).
        // Express the bounds in that same app timezone so the comparison lines up —
        // converting to UTC here would shift the window by the app's UTC offset and
        // misattribute transactions near the day boundary.
        $appTz = config('app.timezone') ?: 'UTC';

        $start = Carbon::now($tz)->startOfDay()->setTimezone($appTz);
        $end = Carbon::now($tz)->endOfDay()->setTimezone($appTz);

        $sum = (int) $this->model()::query()
            ->where('wallet_id', $wallet->getKey())
            ->where('debit', $debit)
            ->whereBetween('created_at', [$start, $end])
            ->sum('net_amount');

        return abs($sum);
    }

    public function record(Wallet $wallet, bool $debit, int $minorAmount): void
    {
        // No-op: totals are derived from the ledger on read.
    }

    /**
     * @return class-string<WalletTransaction>
     */
    protected function model(): string
    {
        return config('wallet.models.transaction', WalletTransaction::class);
    }
}
