<?php

namespace Alifaraun\Wallet\Tests\Feature;

use Alifaraun\Wallet\Events\LimitBreached;
use Alifaraun\Wallet\Events\TransactionRecorded;
use Alifaraun\Wallet\Events\WalletCreated;
use Alifaraun\Wallet\Exceptions\TransactionLimitExceededException;
use Alifaraun\Wallet\Exceptions\WalletNotActiveException;
use Alifaraun\Wallet\Tests\TestCase;
use Illuminate\Support\Facades\Event;

class EventsTest extends TestCase
{
    public function test_wallet_created_event_fires(): void
    {
        $counts = ['created' => 0];
        Event::listen(WalletCreated::class, function () use (&$counts) {
            $counts['created']++;
        });

        $this->manager()->createWallet($this->makeHolder(), 'USD');

        $this->assertSame(1, $counts['created']);
    }

    public function test_transaction_recorded_fires_on_success(): void
    {
        $counts = ['recorded' => 0];
        Event::listen(TransactionRecorded::class, function () use (&$counts) {
            $counts['recorded']++;
        });

        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');
        $this->manager()->credit($wallet, 10.00);

        $this->assertSame(1, $counts['recorded']);
    }

    public function test_limit_breached_event_fires_before_the_exception(): void
    {
        config()->set('wallet.limits.credit.USD', ['min' => null, 'max' => 1.00, 'daily_min' => null, 'daily_max' => null]);

        $breaches = 0;
        Event::listen(LimitBreached::class, function () use (&$breaches) {
            $breaches++;
        });

        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');

        try {
            $this->manager()->credit($wallet, 100.00);
        } catch (TransactionLimitExceededException $e) {
            // expected
        }

        $this->assertSame(1, $breaches);
    }

    public function test_transaction_recorded_does_not_fire_for_a_rolled_back_transfer_leg(): void
    {
        $recorded = 0;
        Event::listen(TransactionRecorded::class, function () use (&$recorded) {
            $recorded++;
        });

        $from = $this->manager()->createWallet($this->makeHolder('A'), 'USD');
        $to = $this->manager()->createWallet($this->makeHolder('B'), 'USD');
        $this->manager()->credit($from, 100.00); // 1 recorded
        $to->update(['is_active' => false]);

        try {
            $this->manager()->transfer($from, $to, 40.00);
        } catch (WalletNotActiveException $e) {
            // expected
        }

        // Only the initial credit fired; neither transfer leg did (outer tx rolled back).
        $this->assertSame(1, $recorded);
    }
}
