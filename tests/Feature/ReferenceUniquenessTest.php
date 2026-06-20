<?php

namespace Alifaraun\Wallet\Tests\Feature;

use Alifaraun\Wallet\Exceptions\DuplicateReferenceException;
use Alifaraun\Wallet\Models\WalletTransaction;
use Alifaraun\Wallet\Tests\TestCase;

class ReferenceUniquenessTest extends TestCase
{
    public function test_reusing_a_reference_on_the_same_wallet_throws(): void
    {
        $causer = $this->makeHolder('causer');
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');

        $first = $this->manager()->credit($wallet, 50.00, 'topup', causer: $causer, reference: 'ref-1');

        try {
            $this->manager()->credit($wallet, 50.00, 'topup', causer: $causer, reference: 'ref-1');
            $this->fail('Expected DuplicateReferenceException');
        } catch (DuplicateReferenceException $e) {
            $this->assertSame('ref-1', $e->getReference());
            $this->assertSame($wallet->getKey(), $e->getWallet()?->getKey());
        }

        // The rejected movement left nothing behind: one transaction, credited once.
        $this->assertSame(1, WalletTransaction::count());
        $this->assertSame($first->getKey(), WalletTransaction::first()->getKey());
        $this->assertSame(50.0, $wallet->refresh()->balance);
    }

    public function test_duplicate_reference_throws_regardless_of_causer(): void
    {
        // The reference is unique per wallet, so reusing it — even by a different
        // causer — is rejected rather than moving money twice.
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');
        $causerA = $this->makeHolder('A');
        $causerB = $this->makeHolder('B');

        $this->manager()->credit($wallet, 10.00, causer: $causerA, reference: 'shared');

        try {
            $this->manager()->credit($wallet, 10.00, causer: $causerB, reference: 'shared');
            $this->fail('Expected DuplicateReferenceException');
        } catch (DuplicateReferenceException $e) {
            $this->assertSame('shared', $e->getReference());
        }

        $this->assertSame(1, WalletTransaction::count());
        $this->assertSame(10.0, $wallet->refresh()->balance);
    }

    public function test_same_reference_on_different_wallets_is_allowed(): void
    {
        // Uniqueness is scoped to the wallet: reusing a reference on another wallet
        // moves money there independently rather than colliding.
        $causer = $this->makeHolder('causer');
        $holder = $this->makeHolder('holder');
        $usd = $this->manager()->createWallet($holder, 'USD');
        $eur = $this->manager()->createWallet($holder, 'EUR');

        $a = $this->manager()->credit($usd, 10.00, causer: $causer, reference: 'pay_x');
        $b = $this->manager()->credit($eur, 10.00, causer: $causer, reference: 'pay_x');

        $this->assertFalse($a->is($b));
        $this->assertSame($usd->getKey(), $a->wallet_id);
        $this->assertSame($eur->getKey(), $b->wallet_id);

        $this->assertSame(10.0, $usd->refresh()->balance);
        $this->assertSame(10.0, $eur->refresh()->balance);
    }

    public function test_movements_without_a_reference_get_unique_auto_references(): void
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');

        $a = $this->manager()->credit($wallet, 10.00);
        $b = $this->manager()->credit($wallet, 10.00);

        // Two distinct transactions, each with a non-null, unique reference.
        $this->assertSame(2, WalletTransaction::count());
        $this->assertNotEmpty($a->reference);
        $this->assertNotEmpty($b->reference);
        $this->assertNotSame($a->reference, $b->reference);

        $this->assertSame(20.0, $wallet->refresh()->balance);
    }
}
