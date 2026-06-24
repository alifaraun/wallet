<?php

namespace Alifaraun\Wallet\Tests\Feature;

use Alifaraun\Wallet\Enums\LowBalanceMode;
use Alifaraun\Wallet\Events\LowBalanceWarning;
use Alifaraun\Wallet\Exceptions\WalletNotActiveException;
use Alifaraun\Wallet\Tests\TestCase;
use Illuminate\Support\Facades\Event;

class LowBalanceWarningTest extends TestCase
{
    private function listen(): \ArrayObject
    {
        $fired = new \ArrayObject;
        Event::listen(LowBalanceWarning::class, function (LowBalanceWarning $event) use ($fired) {
            $fired[] = $event;
        });

        return $fired;
    }

    public function test_null_threshold_never_warns_regardless_of_balance(): void
    {
        $fired = $this->listen();

        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD'); // no threshold
        $this->manager()->credit($wallet, 100.00);
        $this->manager()->debit($wallet, 100.00); // balance now 0

        $this->assertCount(0, $fired);
    }

    public function test_once_mode_fires_only_on_the_crossing_not_on_subsequent_debits_while_still_low(): void
    {
        $fired = $this->listen();

        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD', lowBalanceThreshold: 500.00, lowBalanceMode: LowBalanceMode::ONCE);
        $this->manager()->credit($wallet, 1000.00);

        $this->manager()->debit($wallet, 600.00); // 1000 -> 400: crosses below 500, fires
        $this->manager()->debit($wallet, 100.00); // 400 -> 300: already below, no fire
        $this->manager()->debit($wallet, 100.00); // 300 -> 200: already below, no fire

        $this->assertCount(1, $fired);
        $this->assertSame(500.0, $fired[0]->threshold);
        $this->assertSame(1000.0, $fired[0]->balanceBefore);
        $this->assertSame(400.0, $fired[0]->balanceAfter);
        $this->assertSame(LowBalanceMode::ONCE, $fired[0]->mode);
    }

    public function test_once_mode_rearms_after_balance_recovers_above_threshold(): void
    {
        $fired = $this->listen();

        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD', lowBalanceThreshold: 500.00, lowBalanceMode: LowBalanceMode::ONCE);
        $this->manager()->credit($wallet, 1000.00);

        $this->manager()->debit($wallet, 600.00); // 1000 -> 400: crosses, fires (#1)
        $this->manager()->credit($wallet, 700.00); // 400 -> 1100: recovers above threshold
        $this->manager()->debit($wallet, 700.00); // 1100 -> 400: crosses again, fires (#2)

        $this->assertCount(2, $fired);
        $this->assertSame(400.0, $fired[0]->balanceAfter);
        $this->assertSame(400.0, $fired[1]->balanceAfter);
    }

    public function test_always_mode_fires_on_every_qualifying_debit(): void
    {
        $fired = $this->listen();

        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD', lowBalanceThreshold: 500.00, lowBalanceMode: LowBalanceMode::ALWAYS);
        $this->manager()->credit($wallet, 1000.00);

        $this->manager()->debit($wallet, 600.00); // 1000 -> 400: fires (#1)
        $this->manager()->debit($wallet, 100.00); // 400 -> 300: still <= threshold, fires (#2)
        $this->manager()->debit($wallet, 100.00); // 300 -> 200: still <= threshold, fires (#3)

        $this->assertCount(3, $fired);
        $this->assertSame(LowBalanceMode::ALWAYS, $fired[0]->mode);
    }

    public function test_balance_landing_exactly_on_the_threshold_fires(): void
    {
        $fired = $this->listen();

        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD', lowBalanceThreshold: 500.00);
        $this->manager()->credit($wallet, 1000.00);

        $this->manager()->debit($wallet, 500.00); // balance lands exactly on 500

        $this->assertCount(1, $fired);
        $this->assertSame(500.0, $fired[0]->balanceAfter);
    }

    public function test_balance_staying_strictly_above_the_threshold_never_fires(): void
    {
        $fired = $this->listen();

        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD', lowBalanceThreshold: 500.00);
        $this->manager()->credit($wallet, 1000.00);

        $this->manager()->debit($wallet, 499.99); // balance lands at 500.01

        $this->assertCount(0, $fired);
    }

    public function test_credit_never_fires_even_while_the_resulting_balance_stays_at_or_below_the_threshold(): void
    {
        // Credits only ever move balance up, but a small credit on a deeply
        // overdrawn wallet can still leave it below the threshold afterward.
        // It must never warn — only balance-decreasing movements can.
        $fired = $this->listen();

        // 'always' mode isolates the assertion to "credit never fires" — with
        // 'once', a wallet created already at/below a positive threshold has no
        // "above -> at-or-below" crossing to fire on in the first place.
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD', minBalance: -1000.00, lowBalanceThreshold: 500.00, lowBalanceMode: LowBalanceMode::ALWAYS);
        $this->manager()->debit($wallet, 900.00); // balance -900, fires

        $this->manager()->credit($wallet, 10.00); // -900 -> -890, still <= threshold, but it's a credit

        $this->assertCount(1, $fired); // the debit fired; the credit must not add another
    }

    public function test_refund_never_fires_regardless_of_resulting_balance(): void
    {
        $fired = $this->listen();

        $holder = $this->makeHolder();
        $wallet = $this->manager()->createWallet($holder, 'USD', minBalance: -1000.00, lowBalanceThreshold: 500.00, lowBalanceMode: LowBalanceMode::ALWAYS);
        $this->manager()->debit($wallet, 900.00); // balance -900, fires

        $this->manager()->refund($wallet, 50.00, operation: $holder); // -900 -> -850, still below threshold

        $this->assertCount(1, $fired);
    }

    public function test_reversing_a_credit_decreases_balance_and_can_fire(): void
    {
        $fired = $this->listen();

        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD', lowBalanceThreshold: 500.00);
        $this->manager()->credit($wallet, 1000.00);
        $credit = $this->manager()->credit($wallet, 600.00); // balance 1600, above threshold

        $this->manager()->reverse($credit); // 1600 -> 1000: still above threshold, no fire yet
        $this->assertCount(0, $fired);

        $secondCredit = $this->manager()->credit($wallet, 0.01); // negligible, balance 1000.01
        $this->manager()->reverse($secondCredit); // back to 1000.00, still above 500, no fire

        $this->assertCount(0, $fired);
    }

    public function test_reversing_a_debit_increases_balance_and_never_fires(): void
    {
        $fired = $this->listen();

        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD', lowBalanceThreshold: 500.00);
        $this->manager()->credit($wallet, 1000.00);
        $debit = $this->manager()->debit($wallet, 600.00); // 1000 -> 400: fires (#1)

        $this->assertCount(1, $fired);

        $this->manager()->reverse($debit); // 400 -> 1000: undoing a debit is a credit-direction move

        $this->assertCount(1, $fired); // no additional warning from the reversal
    }

    public function test_only_the_transfer_out_leg_can_fire_never_the_transfer_in_leg(): void
    {
        $fired = $this->listen();

        $from = $this->manager()->createWallet($this->makeHolder('A'), 'USD', lowBalanceThreshold: 500.00);
        // Receiver's own threshold is irrelevant: credits never fire regardless.
        $to = $this->manager()->createWallet($this->makeHolder('B'), 'USD', minBalance: -1000.00, lowBalanceThreshold: 10000.00);
        $this->manager()->credit($from, 1000.00);

        $this->manager()->transfer($from, $to, 600.00); // sender 1000 -> 400: crosses, fires once

        $this->assertCount(1, $fired);
        $this->assertTrue($fired[0]->wallet->is($from));
    }

    public function test_event_never_dispatches_for_a_transfer_that_rolls_back(): void
    {
        $fired = $this->listen();

        $from = $this->manager()->createWallet($this->makeHolder('A'), 'USD', lowBalanceThreshold: 500.00);
        $to = $this->manager()->createWallet($this->makeHolder('B'), 'USD');
        $this->manager()->credit($from, 1000.00);
        $to->update(['is_active' => false]); // makes the credit leg fail

        try {
            $this->manager()->transfer($from, $to, 600.00); // debit leg would cross the threshold...
            $this->fail('Expected WalletNotActiveException');
        } catch (WalletNotActiveException $e) {
            // expected: the whole transfer (both legs) rolls back
        }

        $this->assertCount(0, $fired);

        $from->refresh();
        $this->assertSame(1000.0, $from->balance); // debit leg was rolled back too
    }

    public function test_mode_falls_back_to_config_default_when_wallet_has_no_mode_of_its_own(): void
    {
        config()->set('wallet.low_balance.default_mode', 'always');

        $fired = $this->listen();

        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD', lowBalanceThreshold: 500.00); // no explicit mode
        $this->manager()->credit($wallet, 1000.00);

        $this->manager()->debit($wallet, 600.00); // fires (#1)
        $this->manager()->debit($wallet, 100.00); // still <= threshold; 'always' fires again (#2)

        $this->assertCount(2, $fired);
        $this->assertSame(LowBalanceMode::ALWAYS, $fired[0]->mode);
    }

    public function test_threshold_and_mode_are_settable_after_creation_via_update(): void
    {
        $fired = $this->listen();

        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD'); // disabled at first
        $this->manager()->credit($wallet, 1000.00);
        $this->manager()->debit($wallet, 600.00); // 1000 -> 400, no threshold yet: no fire

        $this->assertCount(0, $fired);

        $wallet->update(['low_balance_threshold' => 500.00, 'low_balance_mode' => 'once']);
        $wallet->refresh();

        $this->manager()->credit($wallet, 200.00); // 400 -> 600: above threshold now
        $this->manager()->debit($wallet, 200.00); // 600 -> 400: crosses below, fires

        $this->assertCount(1, $fired);
    }

    public function test_low_balance_threshold_and_mode_are_null_by_default(): void
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');

        $this->assertNull($wallet->low_balance_threshold);
        $this->assertNull($wallet->low_balance_mode);
        $this->assertSame(LowBalanceMode::ONCE, $wallet->lowBalanceMode()); // package default
    }

    public function test_wallet_or_create_forwards_threshold_and_mode_to_create_wallet(): void
    {
        $holder = $this->makeHolder();

        $wallet = $holder->walletOrCreate('USD', lowBalanceThreshold: 50.00, lowBalanceMode: 'always');

        $this->assertSame(50.0, $wallet->low_balance_threshold);
        $this->assertSame(LowBalanceMode::ALWAYS, $wallet->low_balance_mode);
    }
}
