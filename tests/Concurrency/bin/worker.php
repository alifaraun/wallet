<?php

/**
 * Standalone worker invoked as a child process by ConcurrencyTestCase::runWorkers().
 * Boots its own Laravel/Testbench application against the same MySQL database the
 * parent test already migrated, performs exactly one WalletManager operation, and
 * writes a single JSON result line to stdout. Never thrown by the parent process:
 * exceptions here are an expected outcome being measured (e.g. half the workers in
 * a balance race are *supposed* to lose), so they're caught and reported, not let
 * propagate.
 */

use Alifaraun\Wallet\Events\LowBalanceWarning;
use Alifaraun\Wallet\Models\Wallet;
use Alifaraun\Wallet\Tests\Concurrency\ConcurrencyWorkerHarness;
use Alifaraun\Wallet\WalletManager;
use Illuminate\Support\Facades\Event;

require __DIR__.'/../../../vendor/autoload.php';

$payload = json_decode(file_get_contents('php://stdin'), true);

if (!is_array($payload) || !isset($payload['action'])) {
    fwrite(STDOUT, json_encode(['ok' => false, 'exception' => 'InvalidPayload', 'message' => 'Worker received no usable JSON payload on stdin.']));
    exit(0);
}

$harness = new ConcurrencyWorkerHarness('boot');
$app = $harness->createApplication();

/** @var WalletManager $manager */
$manager = $app->make(WalletManager::class);

// Jitter after the (slow, variable-latency) app boot but before the actual
// movement, so workers that finished booting at different times still land
// their DB calls close together and genuinely contend for the same row.
usleep(random_int(0, 20_000));

try {
    $result = match ($payload['action']) {
        'credit' => runCredit($manager, $payload),
        'debit' => runDebit($manager, $payload),
        'transfer' => runTransfer($manager, $payload),
        'low_balance_debit' => runLowBalanceDebit($manager, $payload),
        default => throw new InvalidArgumentException("Unknown worker action: {$payload['action']}"),
    };

    fwrite(STDOUT, json_encode(['ok' => true] + $result));
} catch (Throwable $e) {
    fwrite(STDOUT, json_encode([
        'ok' => false,
        'exception' => (new ReflectionClass($e))->getShortName(),
        'exception_class' => $e::class,
        'message' => $e->getMessage(),
    ]));
}

exit(0);

function runCredit(WalletManager $manager, array $payload): array
{
    $wallet = Wallet::query()->findOrFail($payload['wallet_id']);
    $txn = $manager->credit($wallet, (float) $payload['amount'], reference: $payload['reference'] ?? null);

    return ['transaction_id' => $txn->getKey()];
}

function runDebit(WalletManager $manager, array $payload): array
{
    $wallet = Wallet::query()->findOrFail($payload['wallet_id']);
    $txn = $manager->debit($wallet, (float) $payload['amount'], reference: $payload['reference'] ?? null);

    return ['transaction_id' => $txn->getKey()];
}

function runTransfer(WalletManager $manager, array $payload): array
{
    $from = Wallet::query()->findOrFail($payload['from_wallet_id']);
    $to = Wallet::query()->findOrFail($payload['to_wallet_id']);

    [$debit, $credit] = $manager->transfer($from, $to, (float) $payload['amount'], reference: $payload['reference'] ?? null);

    return ['debit_transaction_id' => $debit->getKey(), 'credit_transaction_id' => $credit->getKey()];
}

/**
 * Same as runDebit(), but also counts how many times LowBalanceWarning fired
 * for this worker's own debit — observed in-process via Event::listen(), since
 * the event never crosses the OS-process boundary back to the parent test.
 */
function runLowBalanceDebit(WalletManager $manager, array $payload): array
{
    $fired = 0;
    Event::listen(LowBalanceWarning::class, function () use (&$fired) {
        $fired++;
    });

    $wallet = Wallet::query()->findOrFail($payload['wallet_id']);
    $txn = $manager->debit($wallet, (float) $payload['amount'], reference: $payload['reference'] ?? null);

    return ['transaction_id' => $txn->getKey(), 'low_balance_fired' => $fired];
}
