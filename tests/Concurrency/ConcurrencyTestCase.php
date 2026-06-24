<?php

namespace Alifaraun\Wallet\Tests\Concurrency;

use Alifaraun\Wallet\Tests\TestCase;
use PDO;
use PDOException;

/**
 * Base for tests that exercise real cross-process row locking. Unlike the rest
 * of the suite (SQLite :memory:, single connection), these spawn separate PHP
 * worker processes that each open their own MySQL connection against the same
 * schema, so lockForUpdate() is actually contended rather than merely called.
 *
 * Connection is configurable via WALLET_CONCURRENCY_DB_* env vars; defaults
 * match a typical local MySQL (127.0.0.1:3306, root/password). Tests skip
 * themselves if that server isn't reachable, so the rest of the suite never
 * depends on MySQL being present.
 */
abstract class ConcurrencyTestCase extends TestCase
{
    public static function connectionConfig(): array
    {
        return [
            'driver' => 'mysql',
            'host' => getenv('WALLET_CONCURRENCY_DB_HOST') ?: '127.0.0.1',
            'port' => getenv('WALLET_CONCURRENCY_DB_PORT') ?: '3306',
            'database' => getenv('WALLET_CONCURRENCY_DB_DATABASE') ?: 'wallet_concurrency_test',
            'username' => getenv('WALLET_CONCURRENCY_DB_USERNAME') ?: 'root',
            'password' => getenv('WALLET_CONCURRENCY_DB_PASSWORD') ?: 'password',
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
        ];
    }

    protected function setUp(): void
    {
        $this->ensureDatabaseExists();

        parent::setUp();
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', static::connectionConfig());

        $app['config']->set('app.timezone', 'UTC');
        $app['config']->set('wallet.default_currency', 'USD');

        // Real lock contention can surface a transient deadlock/lock-wait even
        // when the access pattern is deadlock-free by design; let Laravel's
        // built-in DB::transaction retry absorb that instead of failing the test.
        $app['config']->set('wallet.transaction_attempts', 5);
    }

    /**
     * The schema lives in a real, persistent database (not sqlite :memory:), so
     * unlike the rest of the suite it must exist before Laravel ever tries to
     * connect. Created once per process via a raw PDO connection, outside the
     * container. Skips the test (rather than failing) when no server answers,
     * so contributors without a local MySQL aren't forced to run this suite.
     */
    private function ensureDatabaseExists(): void
    {
        $config = static::connectionConfig();

        try {
            $pdo = new PDO(
                "mysql:host={$config['host']};port={$config['port']};charset=utf8mb4",
                $config['username'],
                $config['password']
            );
            $pdo->exec(sprintf(
                'CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
                str_replace('`', '', $config['database'])
            ));
        } catch (PDOException $e) {
            $this->markTestSkipped(sprintf(
                'Real-concurrency tests need a reachable MySQL server at %s:%s (set WALLET_CONCURRENCY_DB_* to override): %s',
                $config['host'],
                $config['port'],
                $e->getMessage()
            ));
        }
    }

    /**
     * Spawn one real OS process per payload against tests/Concurrency/bin/worker.php,
     * each opening its own MySQL connection and performing one wallet operation.
     * All processes are started before any output is read, so the race they're
     * meant to exercise happens for real, not just in series.
     *
     * @param  list<array<string, mixed>>  $payloads
     * @return list<array<string, mixed>> decoded worker JSON results, same order as $payloads
     */
    protected function runWorkers(array $payloads): array
    {
        $php = PHP_BINARY;
        $script = __DIR__.'/bin/worker.php';
        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];

        $handles = [];
        foreach ($payloads as $i => $payload) {
            $process = proc_open([$php, $script], $descriptors, $pipes);

            if (!is_resource($process)) {
                $this->fail("Failed to spawn concurrency worker #{$i}.");
            }

            fwrite($pipes[0], json_encode($payload));
            fclose($pipes[0]);

            $handles[$i] = ['process' => $process, 'stdout' => $pipes[1], 'stderr' => $pipes[2]];
        }

        $results = [];
        foreach ($handles as $i => $handle) {
            $stdout = stream_get_contents($handle['stdout']);
            $stderr = stream_get_contents($handle['stderr']);
            fclose($handle['stdout']);
            fclose($handle['stderr']);
            $exitCode = proc_close($handle['process']);

            $decoded = json_decode($stdout, true);

            if (!is_array($decoded)) {
                $this->fail("Worker #{$i} (exit {$exitCode}) produced no parseable JSON.\nstdout: {$stdout}\nstderr: {$stderr}");
            }

            $results[$i] = $decoded;
        }

        return $results;
    }
}
