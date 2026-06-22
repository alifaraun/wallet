<?php

namespace Alifaraun\Wallet\Support;

use Alifaraun\Wallet\Contracts\DailyUsageTracker;
use Alifaraun\Wallet\Models\Wallet;
use Alifaraun\Wallet\Models\WalletDailyUsage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * O(1) daily totals via the wallet_daily_usage table. One running counter per
 * (wallet, day, direction), maintained inside the wallet's FOR UPDATE
 * transaction via a lock-protected read-modify-write (portable across
 * MySQL/MariaDB/Postgres — no DB-specific upsert syntax).
 */
class CounterTableUsage implements DailyUsageTracker
{
    public function total(Wallet $wallet, bool $debit): int
    {
        $row = $this->rowQuery($wallet, $debit)->first();

        return (int) ($row?->getRawOriginal('total') ?? 0);
    }

    public function record(Wallet $wallet, bool $debit, int $minorAmount): void
    {
        $model = $this->model();

        $model::scopedMutation(function () use ($model, $wallet, $debit, $minorAmount): void {
            /** @var WalletDailyUsage|null $row */
            $row = $this->rowQuery($wallet, $debit)
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                /** @var WalletDailyUsage $row */
                $row = new $model;
                $row->forceFill([
                    'wallet_id' => $wallet->getKey(),
                    'usage_date' => $this->today(),
                    'direction' => $this->direction($debit),
                    'total' => 0,
                ]);
            }

            $row->total += $minorAmount;
            $row->save();
        });
    }

    /**
     * Base query for this wallet's counter row for today, in the given direction.
     * Shared by total() (read) and record() (locked read-modify-write).
     *
     * @return Builder<WalletDailyUsage>
     */
    protected function rowQuery(Wallet $wallet, bool $debit): Builder
    {
        return $this->model()::query()
            ->where('wallet_id', $wallet->getKey())
            ->where('usage_date', $this->today())
            ->where('direction', $this->direction($debit));
    }

    protected function direction(bool $debit): string
    {
        return $debit ? 'debit' : 'credit';
    }

    protected function today(): string
    {
        $tz = config('wallet.daily_window_timezone') ?: config('app.timezone', 'UTC');

        return Carbon::now($tz)->toDateString();
    }

    /**
     * @return class-string<WalletDailyUsage>
     */
    protected function model(): string
    {
        return config('wallet.models.daily_usage', WalletDailyUsage::class);
    }
}
