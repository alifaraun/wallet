<?php

namespace Alifaraun\Wallet\Tests\Concurrency;

/**
 * Concrete instantiation point for worker.php: it only needs createApplication()
 * (booting the same WalletServiceProvider against the same MySQL connection the
 * parent test migrated), never an actual PHPUnit run, so this has no test methods.
 */
class ConcurrencyWorkerHarness extends ConcurrencyTestCase {}
