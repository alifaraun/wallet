<?php

namespace Alifaraun\Wallet\Tests\Feature;

use Alifaraun\Wallet\Exceptions\InvalidAttributeException;
use Alifaraun\Wallet\Models\Wallet;
use Alifaraun\Wallet\Tests\TestCase;
use Alifaraun\Wallet\WalletManager;

class AttributeLengthTest extends TestCase
{
    private function fundedWallet(): Wallet
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');
        $this->manager()->credit($wallet, 1000.00);

        return $wallet;
    }

    public function test_overlong_reference_throws_typed_exception_not_db_error(): void
    {
        $wallet = $this->fundedWallet();

        try {
            $this->manager()->credit($wallet, 10.00, reference: str_repeat('x', WalletManager::REFERENCE_MAX_LENGTH + 1));
            $this->fail('Expected InvalidAttributeException');
        } catch (InvalidAttributeException $e) {
            $this->assertSame('reference', $e->getAttribute());
            $this->assertSame(WalletManager::REFERENCE_MAX_LENGTH, $e->getMaxLength());
        }
    }

    public function test_reference_at_the_limit_is_accepted(): void
    {
        $wallet = $this->fundedWallet();

        $txn = $this->manager()->credit($wallet, 10.00, reference: str_repeat('x', WalletManager::REFERENCE_MAX_LENGTH));

        $this->assertSame(WalletManager::REFERENCE_MAX_LENGTH, mb_strlen($txn->reference));
    }

    public function test_overlong_type_throws_typed_exception(): void
    {
        $wallet = $this->fundedWallet();

        $this->expectException(InvalidAttributeException::class);
        $this->manager()->debit($wallet, 10.00, type: str_repeat('t', WalletManager::TYPE_MAX_LENGTH + 1));
    }

    public function test_overlong_description_throws_typed_exception(): void
    {
        $wallet = $this->fundedWallet();

        try {
            $this->manager()->debit($wallet, 10.00, description: str_repeat('d', WalletManager::DESCRIPTION_MAX_LENGTH + 1));
            $this->fail('Expected InvalidAttributeException');
        } catch (InvalidAttributeException $e) {
            $this->assertSame('description', $e->getAttribute());
        }
    }

    public function test_overlong_wallet_name_throws_typed_exception(): void
    {
        try {
            $this->manager()->createWallet($this->makeHolder(), 'USD', name: str_repeat('n', WalletManager::WALLET_NAME_MAX_LENGTH + 1));
            $this->fail('Expected InvalidAttributeException');
        } catch (InvalidAttributeException $e) {
            $this->assertSame('name', $e->getAttribute());
        }
    }

    public function test_overlong_currency_throws_typed_exception_not_db_error(): void
    {
        try {
            $this->manager()->createWallet($this->makeHolder(), str_repeat('X', WalletManager::CURRENCY_MAX_LENGTH + 1));
            $this->fail('Expected InvalidAttributeException');
        } catch (InvalidAttributeException $e) {
            $this->assertSame('currency', $e->getAttribute());
            $this->assertSame(WalletManager::CURRENCY_MAX_LENGTH, $e->getMaxLength());
        }
    }
}
