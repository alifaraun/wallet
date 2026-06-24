<?php

namespace Alifaraun\Wallet\Tests\Unit;

use Alifaraun\Wallet\Exceptions\DuplicateWalletLimitException;
use Alifaraun\Wallet\Models\WalletLimit;
use Alifaraun\Wallet\Tests\Fixtures\TestHolder;
use Alifaraun\Wallet\Tests\TestCase;

class WalletLimitUniquenessTest extends TestCase
{
    public function test_duplicate_global_rule_is_rejected(): void
    {
        WalletLimit::create(['currency' => 'USD', 'max_amount' => 1000.00]);

        $this->expectException(DuplicateWalletLimitException::class);
        WalletLimit::create(['currency' => 'USD', 'max_amount' => 2000.00]);
    }

    public function test_duplicate_holder_type_rule_is_rejected(): void
    {
        WalletLimit::create(['holder_type' => TestHolder::class, 'currency' => 'USD', 'max_amount' => 1000.00]);

        $this->expectException(DuplicateWalletLimitException::class);
        WalletLimit::create(['holder_type' => TestHolder::class, 'currency' => 'USD', 'max_amount' => 2000.00]);
    }

    public function test_duplicate_wallet_specific_rule_is_rejected(): void
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');

        WalletLimit::create(['wallet_id' => $wallet->getKey(), 'currency' => 'USD', 'max_amount' => 1000.00]);

        $this->expectException(DuplicateWalletLimitException::class);
        WalletLimit::create(['wallet_id' => $wallet->getKey(), 'currency' => 'USD', 'max_amount' => 2000.00]);
    }

    public function test_different_currency_is_not_a_duplicate(): void
    {
        WalletLimit::create(['currency' => 'USD', 'max_amount' => 1000.00]);

        $limit = WalletLimit::create(['currency' => 'EUR', 'max_amount' => 2000.00]);

        $this->assertNotNull($limit->getKey());
    }

    public function test_an_inactive_existing_row_still_blocks_a_second_row_for_the_same_scope(): void
    {
        WalletLimit::create(['currency' => 'USD', 'max_amount' => 1000.00, 'is_active' => false]);

        $this->expectException(DuplicateWalletLimitException::class);
        WalletLimit::create(['currency' => 'USD', 'max_amount' => 2000.00]);
    }

    public function test_creating_an_inactive_row_is_itself_blocked_by_an_existing_active_row(): void
    {
        WalletLimit::create(['currency' => 'USD', 'max_amount' => 1000.00]);

        $this->expectException(DuplicateWalletLimitException::class);
        WalletLimit::create(['currency' => 'USD', 'max_amount' => 2000.00, 'is_active' => false]);
    }

    public function test_can_create_an_inactive_row_when_no_existing_row_for_that_scope(): void
    {
        $limit = WalletLimit::create(['currency' => 'USD', 'max_amount' => 1000.00, 'is_active' => false]);

        $this->assertNotNull($limit->getKey());
    }

    public function test_toggling_the_only_row_for_a_scope_is_allowed(): void
    {
        $limit = WalletLimit::create(['currency' => 'USD', 'max_amount' => 1000.00, 'is_active' => false]);

        $limit->update(['is_active' => true]);

        $this->assertTrue($limit->is_active);
    }

    public function test_updating_a_rule_in_place_does_not_conflict_with_itself(): void
    {
        $limit = WalletLimit::create(['currency' => 'USD', 'max_amount' => 1000.00]);

        $limit->update(['max_amount' => 1500.00]);

        $this->assertSame(150000, $limit->minor('max_amount'));
    }
}
