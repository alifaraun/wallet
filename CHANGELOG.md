# Changelog

All notable changes to `alifaraun/wallet` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

This is a **breaking release** that moves the package to Laravel 11 only.

### Changed

- **BREAKING: now targets Laravel 11 / PHP 8.2+ exclusively.** Bumped `illuminate/*` to `^11.0`, `php` to
  `^8.2`, and the dev dependencies to `orchestra/testbench` `^9.0` and `phpunit/phpunit` `^11.0`. CI runs
  PHP 8.2–8.4 × Laravel 11.
  - **Staying on Laravel 10?** Install the `1.0` release: `composer require alifaraun/wallet:^1.0`.

### Fixed

- Updated the `HasWallets::wallets()` relation PHPDoc to Laravel 11's two-parameter relation generics
  (`MorphMany<Wallet, $this>`) so static analysis passes on Laravel 11. This was the only source change
  needed — the package was otherwise already free of APIs deprecated or removed in Laravel 11.

### Security

- Removed the previous blanket `composer.json` audit-ignore list (five advisory IDs with no stated
  reasons, several no longer matching anything). The package's runtime dependencies
  (`illuminate/contracts|database|support|events`) carry **no** advisories. Three advisories remain
  ignored — **only** those affecting `laravel/framework`, a dev/test-only dependency pulled in by
  Testbench and unfixed within the Laravel 11.x line — each now documented with an explicit reason via
  Composer's `ignore` object form. The `block-insecure` install gate stays enabled for everything else.

## [1.0.0] - 2026-06-24

First public release.

### Added

- **Multi-currency wallets.** One wallet per `(holder, currency)` pair; the holder is polymorphic (any
  Eloquent model via `HasWallets`). Money is stored as signed `BIGINT` minor units and exposed as
  major-unit numbers through `MoneyCast`; amounts and fees may be passed as `int`, `float`, or numeric
  `string`.
- **Core operations:** `credit`, `debit`, `transfer` (two same-currency wallets, atomic, optional fee
  charged to the sender), `refund` (a limit-checked credit tied to an `operation`), and `reverse` (undoes
  a transaction's exact net effect; bypasses limits, the balance floor, and the active-wallet check by
  design; refuses to reverse a single leg of a `transfer` with `InvalidOperationException`; can be applied
  to a given transaction at most once via a deterministic per-wallet reference).
- **Concurrency safety** via `SELECT ... FOR UPDATE` inside `DB::transaction()` around every balance
  change; `transfer()` locks both wallet rows up front in deterministic `id` order to avoid deadlocks.
  Deadlock/lock-wait auto-retry is on by default (`transaction_attempts` = 3).
- **Direction-aware limits:** debit limits resolve through a DB-backed override hierarchy (specific wallet
  -> holder-type default -> global default -> config fallback, via `wallet_limits`); credit limits are
  config-only, keyed by currency with a `default` fallback. Both enforce per-transaction (min/max) and
  daily-maximum bounds against the movement's net balance impact (amount ± fee). `DuplicateWalletLimitException`
  keeps at most one `wallet_limits` row per `(wallet_id, holder_type, currency)` scope.
- **Per-wallet overdraft** via `min_balance` (default `0`, may be negative for a credit line), enforced on
  debits only.
- **Low balance warning.** An optional `low_balance_threshold` and `low_balance_mode` (`once` or `always`)
  per wallet; the `LowBalanceWarning` event fires after commit whenever a balance-decreasing movement
  (`debit`, a `transfer_out` leg, or a `reverse()` that undoes a credit) leaves the wallet at or below its
  threshold. Derived purely from each movement's own `balance_before`/`balance_after` — no extra state to
  track or race on.
- **Idempotency.** Every transaction carries a non-null `reference`, unique per wallet
  (`(wallet_id, reference)`); reusing one throws `DuplicateReferenceException` instead of replaying.
  `transfer()` accepts a `reference` that keys both legs, so a replay rolls back the whole transfer.
  Omitting a reference mints a globally-unique ULID, safe to use as a public identifier on its own.
- **O(1) daily-usage tracking** via the `wallet_daily_usage` counter table (`CounterTableUsage`, the
  default), with a zero-extra-table `SUM()`-over-the-ledger fallback (`LedgerSumUsage`) for low-traffic
  setups. "Daily" means the calendar day in `config('wallet.daily_window_timezone')`. Reversals never
  count toward daily usage in either tracker (a correction is not volume).
- **Swappable currency source:** the default `ConfigCurrencyRepository` reads `config('wallet.currencies')`
  (zero tables); `EloquentCurrencyRepository` reads an optional `currencies` table instead. Currency
  `decimals` are capped at 15 (`Money::MAX_DECIMALS`) — the limit of what a float can represent exactly at
  the `MoneyCast` boundary.
- **Safe-integer money guarantees.** Every stored minor-unit value (amount, fee, net amount, balance) is
  kept within ±2⁵³ (`Money::MAX_SAFE_MINOR`); an amount, a resulting balance, or a currency precision
  beyond that range throws `InvalidAmountException` rather than risking silent precision loss. An amount
  that is positive in major units but rounds to zero minor units is rejected the same way.
  String inputs (`reference`, `type`, `description`, wallet `name`/`ref`, `currency`) are length-checked
  up front against their column widths, and the `extra` JSON bag on wallets/transactions is capped at
  `WalletManager::EXTRA_MAX_LENGTH` encoded characters — all surfacing as typed exceptions instead of raw
  database errors.
- **Every moving part is a swappable contract** bound from `config('wallet.*')`: `CurrencyRepository`,
  `LimitResolver`, `DailyUsageTracker`, and all four Eloquent models (`wallet`, `transaction`, `limit`,
  `daily_usage`) can be overridden with a subclass or a different implementation without forking the
  package.
- **Events, not notifications:** `WalletCreated` and `TransactionRecorded` dispatch after commit (so
  listeners never observe a rolled-back movement); `LimitBreached` dispatches synchronously just before a
  limit exception propagates; `LowBalanceWarning` dispatches after commit.
- **Immutable ledger.** `WalletTransaction` and `WalletDailyUsage` block direct create/update/delete outside
  the wallet manager (a developer guardrail, not a security boundary — see
  [Concurrency & high traffic](README.md#concurrency--high-traffic)). The `wallet_transactions` and
  `wallet_daily_usage` foreign keys are `ON DELETE RESTRICT` so a wallet with history can't be silently
  hard-deleted; retire a wallet with `is_active = false` instead.
- **Configurable polymorphic key type** (`WALLET_MORPHS=numeric|uuid|ulid`) for the wallet `holder` and the
  transaction `operation`/`causer`, read by the migrations.
- Typed exceptions throughout: every failure extends `WalletException` (`context(): array`) and carries
  typed getters returning major-unit values — see [Exceptions](README.md#exceptions) for the full list.

PHP 8.1+ on Laravel 10 (PHP 8.1–8.3) — see [Requirements](README.md#requirements) for the full list.
