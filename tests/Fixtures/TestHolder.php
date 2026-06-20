<?php

namespace Alifaraun\Wallet\Tests\Fixtures;

use Alifaraun\Wallet\Concerns\HasWallets;
use Alifaraun\Wallet\Contracts\WalletHolder;
use Illuminate\Database\Eloquent\Model;

/**
 * Stand-in for any host model (Client, User, Reseller…). Proves the polymorphic
 * holder works for an arbitrary model.
 */
class TestHolder extends Model implements WalletHolder
{
    use HasWallets;

    protected $table = 'test_holders';

    protected $guarded = [];

    public $timestamps = true;
}
