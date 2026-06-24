<?php

namespace Alifaraun\Wallet\Support;

use Alifaraun\Wallet\Contracts\DailyUsageTracker;
use Alifaraun\Wallet\Models\Wallet;
use Alifaraun\Wallet\Models\WalletDailyUsage;
use Carbon\CarbonInterface;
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
    public function total(Wallet $wallet, bool $debit, ?CarbonInterface $at = null): int
    {
        $row = $this->rowQuery($wallet, $debit, $this->dateFor($at))->first();

        return (int) ($row?->getRawOriginal('total') ?? 0);
    }

    public function record(Wallet $wallet, bool $debit, int $minorAmount, ?CarbonInterface $at = null): void
    {
        $model = $this->model();
        $date = $this->dateFor($at);

        $model::scopedMutation(function () use ($model, $wallet, $debit, $minorAmount, $date): void {
            /** @var WalletDailyUsage|null $row */
            $row = $this->rowQuery($wallet, $debit, $date)
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                /** @var WalletDailyUsage $row */
                $row = new $model;
                $row->forceFill([
                    'wallet_id' => $wallet->getKey(),
                    'usage_date' => $date,
                    'direction' => $this->direction($debit),
                    'total' => 0,
                ]);
            }

            $row->total += $minorAmount;
            $row->save();
        });
    }

    /**
     * Base query for this wallet's counter row for the given day + direction.
     * Shared by total() (read) and record() (locked read-modify-write).
     *
     * @return Builder<WalletDailyUsage>
     */
    protected function rowQuery(Wallet $wallet, bool $debit, string $date): Builder
    {
        return $this->model()::query()
            ->where('wallet_id', $wallet->getKey())
            ->where('usage_date', $date)
            ->where('direction', $this->direction($debit));
    }

    protected function direction(bool $debit): string
    {
        return $debit ? 'debit' : 'credit';
    }

    /**
     * The calendar day (in the configured daily-window timezone) for an instant,
     * defaulting to now. Taking the instant from the caller keeps the enforcement
     * read and the usage write on the same day across a midnight tick.
     */
    protected function dateFor(?CarbonInterface $at): string
    {
        $tz = config('wallet.daily_window_timezone') ?: config('app.timezone', 'UTC');

        return ($at ?? Carbon::now())->copy()->setTimezone($tz)->toDateString();
    }

    /**
     * @return class-string<WalletDailyUsage>
     */
    protected function model(): string
    {
        return config('wallet.models.daily_usage', WalletDailyUsage::class);
    }
}
