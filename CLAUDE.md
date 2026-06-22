# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

`alifaraun/wallet` is a standalone Laravel package (not an application) implementing a multi-currency,
concurrency-safe wallet/ledger system. It's installed into host apps via Composer; this repo only contains
the package source, its config/migration stubs, and a Testbench-based test suite — there is no app to "run".

## Commands

```bash
composer install              # install dependencies

vendor/bin/phpunit             # run the full test suite (or: composer test)
vendor/bin/phpunit --filter testMethodName   # run a single test by method name
vendor/bin/phpunit tests/Feature/CreditTest.php   # run a single test file

vendor/bin/phpstan analyse      # static analysis (or: composer analyse), level 5, via Larastan
vendor/bin/pint                 # auto-fix code style (or: composer format)
vendor/bin/pint --test          # check style without modifying files
```

CI (`.github/workflows/ci.yml`) runs the matrix of PHP 8.2-8.4 × Laravel 11-13 against `phpunit`, plus a
separate `phpstan analyse` + `pint --test` job on PHP 8.3. Tests run on SQLite in-memory (via
`orchestra/testbench`); there's no real DB to set up locally.

## Architecture

### Everything is a swappable contract bound in the service provider

`src/WalletServiceProvider.php` binds four singletons, each resolved from a `config('wallet.*')` class
name: `CurrencyRepository`, `LimitResolver`, `DailyUsageTracker`, and `WalletManager` itself (which depends
on the first three). To understand any behavior, find which contract governs it and check
`config/wallet.php` for which implementation is active — the default implementation is rarely the only one
relevant (e.g. `ConfigCurrencyRepository` vs `EloquentCurrencyRepository`, `CounterTableUsage` vs
`LedgerSumUsage`). Same pattern for the four Eloquent models (`config('wallet.models.*')`) — host apps
subclass them instead of forking the package, and code should always read the model class from config
rather than hardcoding `Wallet::class` etc.

### The core pipeline: `WalletManager::applyMovement()`

All money movement (`credit`, `debit`, `refund`, `reverse`, both legs of `transfer`) funnels through
`WalletManager::applyMovement()` in `src/WalletManager.php`. The sequence, all inside one
`DB::transaction()`:

1. Re-fetch the wallet row with `lockForUpdate()` — this is the entire concurrency story; there is no
   other locking or caching involved.
2. Check `is_active`.
3. If a `reference` was given, reject it when one already exists on the wallet — an existence-only
   pre-check (`referenceExists()`, no row hydration) throwing `DuplicateReferenceException`, backstopped by
   the unique DB index on `(wallet_id, reference)` for the concurrent-insert race. References are unique
   per wallet; reuse is an error, not an idempotent replay (this includes `reverse()`'s `rev_<id>`, so
   reversing twice throws).
4. Convert major-unit float/string amounts to minor-unit integers via `Money::toMinor()`.
5. Enforce limits (skipped for `reverse`, which bypasses limits and the balance floor by design — undoing
   something must always succeed).
6. Enforce the balance floor (`min_balance`, default 0; negative = overdraft/credit line).
7. Insert the immutable `WalletTransaction` row, update the wallet's balance, record daily usage.
8. Dispatch `TransactionRecorded` — registered as an `afterCommit` listener at the framework level, so
   listeners never observe a movement that gets rolled back.

`transfer()` wraps two `applyMovement()` calls (a debit then a credit) in one outer transaction, locking
both wallet rows up front in deterministic `id` order to avoid deadlocks.

### Money is integer-only below the `Money`/`MoneyCast` boundary

Wallets and transactions store signed `BIGINT` minor units (cents, etc.). `src/Support/Money.php` is the
only place that converts between major-unit values (what callers pass/read) and minor-unit integers, using
`CurrencyRepository::decimals()` for precision per currency. `src/Casts/MoneyCast.php` applies this
conversion transparently on Eloquent attribute access, reading the model's own `currency` attribute to know
the decimal count — so a `MoneyCast` column's behavior depends on `currency` already being hydrated on that
model instance. Internal code that needs to bypass the cast (e.g. writing a pre-computed minor value)
writes to `$model->attributes[...]` directly and clears `classCastCache` (see `Wallet::setBalanceMinor()`,
`WalletTransaction::setMoneyMinor()`) rather than going through the cast.

### Debit limits vs credit limits are resolved completely differently

- **Debit limits** (`src/Support/DefaultLimitResolver.php`) come from the `wallet_limits` table via a
  most-specific-first tier walk: specific wallet → holder-type default → global DB default → config
  fallback. The first tier with *any* matching row wins outright (tiers don't blend), but within a winning
  tier a type-specific row and a type-`null` ("all types") row merge per-field.
- **Credit limits** (`src/Support/CreditLimits.php`) are config-only, keyed by currency under
  `config('wallet.limits.credit')` with a `default` fallback — there is no DB table or per-wallet override
  for credits.

Any limit bound that's `null` (or unmatched) means unlimited, never an implicit `0`.

### Daily limits stay O(1) via a side-effect table, not a ledger scan

`DailyUsageTracker` implementations answer "how much has this wallet moved today, in this direction?" and
are always invoked from inside the wallet's locked transaction (so they need no locking of their own). The
default `CounterTableUsage` maintains a running total in `wallet_daily_usage` (incremented in the same
transaction, so it rolls back with it); `LedgerSumUsage` is a zero-extra-table `SUM()` fallback for
low-traffic setups. "Daily" means the calendar day in `config('wallet.daily_window_timezone')`, not UTC or
the DB server's timezone.

### Exceptions carry typed getters, not just messages

All exceptions extend `Alifaraun\Wallet\Exceptions\WalletException`, which exposes `context(): array`, and
each subclass adds typed getters returning major-unit values (e.g.
`InsufficientBalanceException::getAvailableBalance()`). When adding a new failure mode, follow this pattern
rather than throwing a generic exception with a string message.

### Test fixtures

`tests/Fixtures/TestHolder.php` is the `WalletHolder` model used across the suite (`use HasWallets`); its
table is created by `tests/Fixtures/migrations/create_test_holders_table.php`, loaded alongside the
package's own migrations in `tests/TestCase.php`. `tests/Fixtures/CustomCurrencyRepository.php` exists to
exercise the swappable-currency-source path (`CurrencyRepositorySwapTest`). New tests needing a holder model
or a non-default currency source should reuse these fixtures rather than adding new ones.
