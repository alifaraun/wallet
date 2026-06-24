<?php

namespace Alifaraun\Wallet\Tests\Feature;

use Alifaraun\Wallet\Exceptions\ImmutableModelException;
use Alifaraun\Wallet\Exceptions\InvalidOperationException;
use Alifaraun\Wallet\Models\Wallet;
use Alifaraun\Wallet\Models\WalletDailyUsage;
use Alifaraun\Wallet\Models\WalletTransaction;
use Alifaraun\Wallet\Tests\TestCase;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class ModelSafetyTest extends TestCase
{
    public function test_same_wallet_transfer_is_rejected(): void
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');
        $this->manager()->credit($wallet, 100.00);

        $this->expectException(InvalidOperationException::class);
        $this->manager()->transfer($wallet, $wallet, 10.00);
    }

    public function test_transactions_cannot_be_created_directly(): void
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');

        $this->expectException(MassAssignmentException::class);

        WalletTransaction::create([
            'wallet_id' => $wallet->getKey(),
            'currency' => 'USD',
            'amount' => 1000,
            'fee' => 0,
            'net_amount' => 1000,
            'balance_before' => 0,
            'balance_after' => 1000,
            'type' => 'manual',
            'debit' => false,
            'reference' => 'manual_ref',
        ]);
    }

    public function test_transactions_cannot_be_updated_directly(): void
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');
        $txn = $this->manager()->credit($wallet, 10.00);

        $this->expectException(ImmutableModelException::class);

        $txn->description = 'changed';
        $txn->save();
    }

    public function test_daily_usage_rows_cannot_be_created_directly(): void
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');

        $this->expectException(MassAssignmentException::class);

        WalletDailyUsage::create([
            'wallet_id' => $wallet->getKey(),
            'usage_date' => now()->toDateString(),
            'direction' => 'credit',
            'total' => 1000,
        ]);
    }

    public function test_wallet_editable_fields_can_be_updated_after_creation(): void
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD', minBalance: 0.0);

        $wallet->update([
            'name' => 'Renamed',
            'min_balance' => -50.00,
            'is_active' => false,
            'extra' => ['note' => 'updated'],
        ]);

        $wallet->refresh();
        $this->assertSame('Renamed', $wallet->name);
        $this->assertSame(-50.0, $wallet->min_balance);
        $this->assertFalse($wallet->is_active);
        $this->assertSame(['note' => 'updated'], $wallet->extra);
    }

    public function test_wallet_identity_fields_are_not_mass_assignable(): void
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');
        $this->manager()->credit($wallet, 25.00);

        $originalRef = $wallet->ref;

        $wallet->update([
            'ref' => 'tampered-ref',
            'currency' => 'EUR',
            'balance' => 999.99,
        ]);

        $wallet->refresh();
        $this->assertSame($originalRef, $wallet->ref);
        $this->assertSame('USD', $wallet->currency);
        $this->assertSame(25.0, $wallet->balance);
    }

    public function test_deleting_a_wallet_with_history_is_refused_by_the_database(): void
    {
        // A raw/bulk wallet delete bypasses the model immutability guard, but the
        // RESTRICT foreign key must refuse to orphan (silently wipe) the ledger.
        // The suite's in-memory SQLite doesn't enforce FKs by default, so turn it
        // on for this assertion.
        DB::statement('PRAGMA foreign_keys = ON');

        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');
        $this->manager()->credit($wallet, 10.00);

        $this->expectException(QueryException::class);

        Wallet::query()->whereKey($wallet->getKey())->delete();
    }
}
