<?php

namespace Alifaraun\Wallet\Tests\Unit;

use Alifaraun\Wallet\Contracts\DailyUsageTracker;
use Alifaraun\Wallet\Exceptions\DailyLimitExceededException;
use Alifaraun\Wallet\Models\Wallet;
use Alifaraun\Wallet\Models\WalletDailyUsage;
use Alifaraun\Wallet\Models\WalletLimit;
use Alifaraun\Wallet\Support\CounterTableUsage;
use Alifaraun\Wallet\Support\LedgerSumUsage;
use Alifaraun\Wallet\Tests\TestCase;
use Illuminate\Support\Carbon;

class DailyUsageTrackerTest extends TestCase
{
    private function wallet(): Wallet
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');
        $this->manager()->credit($wallet, 1000.00);

        return $wallet;
    }

    public function test_counter_records_and_reads_totals(): void
    {
        $tracker = new CounterTableUsage;
        // Bare wallet (no funding credit) so the credit counter starts at zero.
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');

        $tracker->record($wallet, true, 1500);
        $tracker->record($wallet, true, 500);

        $this->assertSame(2000, $tracker->total($wallet, true));
        $this->assertSame(0, $tracker->total($wallet, false));
    }

    public function test_counter_honors_the_passed_instant_so_read_and_write_share_a_day(): void
    {
        // The manager captures one instant per movement and passes it to both
        // total() (enforcement read) and record() (usage write), so a midnight tick
        // mid-transaction can't split them across two days. A record() pinned to
        // "yesterday" must be invisible to a default ("today") read, and visible to
        // a read pinned to that same instant.
        $tracker = new CounterTableUsage;
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');

        $yesterday = Carbon::now()->subDay();
        $tracker->record($wallet, true, 1234, $yesterday);

        $this->assertSame(1234, $tracker->total($wallet, true, $yesterday)); // same instant
        $this->assertSame(0, $tracker->total($wallet, true));                // today: separate window
    }

    public function test_manager_maintains_the_counter_table(): void
    {
        $wallet = $this->wallet();
        $this->manager()->debit($wallet, 40.00);

        $row = WalletDailyUsage::where('wallet_id', $wallet->getKey())
            ->where('direction', 'debit')
            ->first();

        $this->assertNotNull($row);
        $this->assertSame(4000, (int) $row->total); // 40.00 in cents
    }

    public function test_failed_movement_does_not_increment_the_counter(): void
    {
        $wallet = $this->wallet();

        try {
            $this->manager()->debit($wallet, 5000.00); // over balance
        } catch (\Throwable $e) {
            // expected
        }

        // The funding credit created a 'credit' counter row; the failed debit must
        // not have created a 'debit' one.
        $this->assertSame(0, (int) WalletDailyUsage::where('wallet_id', $wallet->getKey())
            ->where('direction', 'debit')
            ->count());
    }

    public function test_ledger_sum_tracker_enforces_the_same_daily_limit(): void
    {
        $this->app->instance(DailyUsageTracker::class, new LedgerSumUsage);

        $wallet = $this->wallet();
        WalletLimit::create([
            'wallet_id' => $wallet->getKey(),
            'currency' => 'USD',
            'daily_max_amount' => 100.00,
        ]);

        $this->manager()->debit($wallet, 80.00);

        $this->expectException(DailyLimitExceededException::class);
        $this->manager()->debit($wallet, 30.00); // 110 > 100, summed from the ledger
    }

    public function test_ledger_sum_counts_early_day_movements_under_a_non_utc_timezone(): void
    {
        // Regression: the daily window must align with how `created_at` is stored
        // (the app timezone), not UTC. Under a negative-offset zone a movement made
        // in the early hours used to fall outside a UTC-shifted window and be
        // miscounted as 0, letting daily limits be bypassed near midnight.
        $originalTz = date_default_timezone_get();

        try {
            config(['app.timezone' => 'America/New_York']);
            config(['wallet.daily_window_timezone' => 'America/New_York']);
            date_default_timezone_set('America/New_York');

            // 02:00 New York — early in the local calendar day.
            Carbon::setTestNow(Carbon::create(2026, 6, 21, 2, 0, 0, 'America/New_York'));

            $this->app->instance(DailyUsageTracker::class, new LedgerSumUsage);

            $wallet = $this->wallet();
            $this->manager()->debit($wallet, 30.00);

            $tracker = $this->app->make(DailyUsageTracker::class);
            $this->assertSame(3000, $tracker->total($wallet->refresh(), true));
        } finally {
            Carbon::setTestNow();
            date_default_timezone_set($originalTz);
        }
    }
}
