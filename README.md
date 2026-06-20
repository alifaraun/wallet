# Laravel Wallet

[![Latest Version on Packagist](https://img.shields.io/packagist/v/alifaraun/wallet.svg?style=flat-square)](https://packagist.org/packages/alifaraun/wallet)
[![Tests](https://img.shields.io/github/actions/workflow/status/alifaraun/wallet/ci.yml?branch=main&label=tests&style=flat-square)](../../actions)
[![Total Downloads](https://img.shields.io/packagist/dt/alifaraun/wallet.svg?style=flat-square)](https://packagist.org/packages/alifaraun/wallet)
[![License](https://img.shields.io/packagist/l/alifaraun/wallet.svg?style=flat-square)](LICENSE)

A multi-currency, limit-aware **wallet & ledger** package for Laravel — built for correctness under concurrency and for high-traffic scenarios like voucher/reseller balances.

It stores money as **integer minor units** (no float rounding bugs), guards every balance change with a **pessimistic row lock inside a transaction**, supports **per-(holder, currency) wallets**, **direction-aware transaction & daily limits**, **per-wallet overdraft**, and emits **events** instead of forcing its own notifications.

---

## Table of contents

- [Why this package](#why-this-package)
- [Requirements](#requirements)
- [Installation](#installation)
- [Quick start](#quick-start)
- [Core concepts](#core-concepts)
- [Operations](#operations)
- [Money & currencies](#money--currencies)
- [Limits](#limits)
- [Overdraft](#overdraft)
- [Reference uniqueness](#reference-uniqueness)
- [Exceptions](#exceptions)
- [Events](#events)
- [Configuration](#configuration)
- [Extending](#extending)
- [Concurrency & high traffic](#concurrency--high-traffic)
- [Database schema](#database-schema)
- [Testing](#testing)
- [Troubleshooting](#troubleshooting)
- [Changelog](#changelog)
- [Contributing](#contributing)
- [Security](#security)
- [Credits](#credits)
- [License](#license)

---

## Why this package

| Concern | How it's handled |
| --- | --- |
| Float rounding on money | Stored as signed `BIGINT` **minor units**; exposed to you as ordinary numbers via a cast. No `bcmath` needed. |
| Concurrent balance writes | `SELECT … FOR UPDATE` inside `DB::transaction`; both credits and debits are serialized per wallet. |
| Multiple currencies | One wallet row per `(holder, currency)`; the holder is polymorphic (any model). |
| Spend/receive limits | DB-backed override hierarchy for **debits**; flat per-currency config for **credits**; per-transaction and daily windows. |
| Overdraft / credit lines | Per-wallet `min_balance` floor (default `0`). |
| Daily-limit cost at scale | O(1) running counter table (pluggable; a `SUM()` fallback ships too). |
| App coupling | Holder is any model; the causer is an explicit parameter (never reads `auth()`); notifications are your event listeners. |

---

## Requirements

- **PHP** 8.2+ (PHP 8.3+ when running on Laravel 13)
- **Laravel** 10, 11, 12, 13 (and newer majors as released)
- A production database with row-level locking: **MySQL 8+**, **MariaDB 10.5+**, or **PostgreSQL 12+**
  - SQLite is fine for tests (it serializes writers globally).

---

## Installation

```bash
composer require alifaraun/wallet
```

Publish and run the migrations:

```bash
php artisan vendor:publish --tag=wallet-migrations
php artisan migrate
```

Optionally publish the config:

```bash
php artisan vendor:publish --tag=wallet-config
```

The service provider and the `Wallet` facade are auto-discovered.

> **Required:** set a default currency before moving money. The package ships **no** fallback, so add `WALLET_DEFAULT_CURRENCY=USD` to your `.env` (or set `default_currency` in the published `config/wallet.php`) to a code present in your `currencies` list. Any call that omits a currency while this is unset throws `MissingDefaultCurrencyException`.

---

## Quick start

### 1. Make a model a wallet holder

```php
use Alifaraun\Wallet\Concerns\HasWallets;
use Alifaraun\Wallet\Contracts\WalletHolder;
use Illuminate\Database\Eloquent\Model;

class Reseller extends Model implements WalletHolder
{
    use HasWallets;
}
```

### 2. Create a wallet and move money

```php
use Alifaraun\Wallet\Facades\Wallet;

$wallet = $reseller->walletOrCreate(currency: 'USD', name: 'Main balance');

Wallet::credit($wallet, 100.00, type: 'topup', causer: auth()->user());
Wallet::debit($wallet, 19.99, type: 'voucher_sale', causer: auth()->user());

$wallet->refresh();
$wallet->balance; // 80.01
```

> Amounts are ordinary major-unit numbers (`19.99`). `type` is any string (or a `BackedEnum`). `causer` is explicit and may be `null` — the package never reads `auth()` for you.

### 3. Fetch a holder's wallet later

```php
$reseller->wallet('USD');         // ?Wallet — null if it doesn't exist
$reseller->walletOrFail('USD');   // Wallet — throws WalletNotFoundException if missing
$reseller->walletOrCreate('USD'); // Wallet — fetches or creates (idempotent)

$reseller->walletOrCreate();      // currency omitted -> config('wallet.default_currency')
```

Currency codes are case-insensitive here too (`'usd'` resolves the same wallet), and the currency is optional everywhere it's accepted — leave it out to use `config('wallet.default_currency')`. That config key has **no default** and must be set (via `WALLET_DEFAULT_CURRENCY` or directly in `config/wallet.php`); omitting a currency while it is unset throws `MissingDefaultCurrencyException`.

---

## Core concepts

- **Holder** — any Eloquent model that `use HasWallets` and implements `WalletHolder`. Stored polymorphically, so `Client`, `User`, `Reseller`, … all work.
- **Wallet** — a balance for one `(holder, currency)` pair. A holder may have many wallets, one per currency. Carries an optional `extra` JSON bag for app-specific data (e.g. a provider account ID).
- **Transaction** — an immutable ledger row for every movement: `amount` (positive magnitude), `fee`, signed `net_amount`, `balance_before`/`balance_after`, `type`, `debit` flag, optional polymorphic `operation` and `causer`, and an `extra` JSON bag.
- **Causer** — who/what initiated the movement (a user, a job, nothing). Explicit and nullable.
- **Operation** — the domain object a movement relates to (an order, an invoice, the transaction being reversed). Polymorphic and nullable.

---

## Operations

All operations are available on the `Wallet` facade or by injecting `Alifaraun\Wallet\WalletManager`.

### `credit` — add funds

```php
Wallet::credit(
    wallet: $wallet,
    amount: 100.00,
    type: 'topup',                 // string|BackedEnum
    operation: $invoice,           // optional ?Model
    causer: auth()->user(),        // optional ?Model
    fee: 2.00,                     // deducted from the credited amount
    description: 'Bank deposit',
    reference: 'dep_8842',         // optional unique key (per wallet)
    extra: ['gateway' => 'meeg'],
);
```

### `debit` — remove funds

```php
Wallet::debit(
    wallet: $wallet,
    amount: 19.99,
    type: 'voucher_sale',
    causer: auth()->user(),
    fee: 0.50,                     // added to the amount leaving the wallet
);
```

### `transfer` — move funds between two wallets (same currency)

```php
[$debit, $credit] = Wallet::transfer(
    from: $resellerA->walletOrFail('USD'),
    to: $resellerB->walletOrFail('USD'),
    amount: 50.00,
    causer: auth()->user(),
);
```

Both legs run in one transaction with both rows locked in a deadlock-safe order; if either leg fails, the whole transfer rolls back. Each leg is limit-checked — the sender's **debit** limits and the receiver's **credit** limits both apply. Different currencies throw `CurrencyMismatchException` (the package never performs FX conversion).

### `refund` — give money back for something that happened

```php
Wallet::refund(
    wallet: $wallet,
    amount: 19.99,
    operation: $order,             // required: what is being refunded
    causer: auth()->user(),
    description: 'Order cancelled',
);
```

A refund is a credit tagged `refund`; it **is** limit-checked like any credit. It can be partial and does not erase the original transaction.

### `reverse` — undo a transaction exactly

```php
Wallet::reverse(
    transaction: $failedTransaction,
    causer: auth()->user(),
    description: 'Provider rejected',
);
```

A reversal applies the exact opposite of the original's net amount and links back to it (so the original drops out of the `notReversed()` scope). Because it's a correction, it **bypasses limits and the overdraft floor** — undoing something must always succeed. A transaction can be reversed **at most once**: it uses a deterministic per-wallet reference (`rev_<id>`), so reversing it again — regardless of the causer — throws `DuplicateReferenceException` instead of crediting back twice, and a retry job and a manual admin action can't double-undo it.

---

## Money & currencies

Money is stored as integer **minor units** (cents, etc.) but you always work in major units:

```php
Wallet::credit($wallet, 12.50);     // you pass 12.50
$txn->amount;                       // you read 12.50
$txn->getRawOriginal('amount');     // stored as 1250
```

You can pass amounts as `int`, `float`, or a numeric **`string`** — handy when the value arrives as text (a request field, a CSV cell). A string is validated like any amount (a non-numeric string throws `InvalidAmountException`, not a raw `TypeError`) and then converted to minor units the same way:

```php
Wallet::credit($wallet, '12.50');
```

> All three input types are **rounded** to the nearest minor unit, so ordinary money values are exact regardless of which you pass. Conversion happens in `float` space (no `bcmath`); for many-decimal currencies (e.g. 6) keep individual amounts within `float`'s ~15-significant-digit exact range.

Currency precision comes from the configured currency source. The shipped default `config('wallet.currencies')` includes a small starter set:

| Code | Decimals | Symbol |
| --- | --- | --- |
| USD | 2 | $ |
| EUR | 2 | € |
| GBP | 2 | £ |
| LYD | 3 | ل.د |
| USDT | 6 | ₮ |

Codes are normalized to uppercase, so `'usd'` and `'USD'` resolve to the same wallet. Add/remove entries in the config array (any ISO 4217 code, with its decimal count), or swap the whole source (see [Extending](#extending)). There is intentionally **no currency enum** — the supported set is data you control, not code.

---

## Limits

Limits are **direction-aware** and expressed as positive magnitudes.

### Debit limits — DB-backed, with an override hierarchy

Stored in the `wallet_limits` table. Resolution is **most-specific-first**:

1. a rule for the **specific wallet**, then
2. a **holder-type** default (`holder_type` set, `wallet_id` null), then
3. a **global** default (both null), then
4. the `config('wallet.limits.debit')` fallback.

The first tier with any matching rule wins. Within a tier, a type-specific rule and a `type = null` ("all types") rule merge per field.

```php
use Alifaraun\Wallet\Models\WalletLimit;

WalletLimit::create([
    'holder_type' => Reseller::class, // omit wallet_id => applies to every Reseller wallet
    'currency' => 'USD',
    'type' => null,                   // all transaction types
    'min_amount' => 1.00,             // smallest single debit
    'max_amount' => 3000.00,          // largest single debit
    'daily_min_amount' => null,       // null => unlimited for that bound
    'daily_max_amount' => 50000.00,   // largest total debits per calendar day
]);
```

Any bound left `null` (or with no matching rule at all) means **unlimited** — never a hard `0`.

### Credit limits — config only

Credits are limited purely by `config('wallet.limits.credit')`, keyed by currency with a `default` fallback. There is no per-holder/per-wallet credit override.

```php
'limits' => [
    'credit' => [
        'USD' => ['min' => null, 'max' => 5000.00, 'daily_min' => null, 'daily_max' => 20000.00],
        'default' => ['min' => null, 'max' => null, 'daily_min' => null, 'daily_max' => null],
    ],
],
```

### Daily window

"Daily" means the calendar day in `config('wallet.daily_window_timezone')` (defaults to your app timezone), so limits reset at **your** midnight rather than the database server's.

---

## Overdraft

Each wallet has a `min_balance` floor (default `0`). A debit may take the balance down to — but not below — `min_balance`. Set it negative to allow an overdraft / credit line:

```php
$line = $reseller->walletOrCreate(currency: 'USD', name: 'Credit line', minBalance: -500.00);

Wallet::debit($line, 400.00); // ok, balance -400.00
Wallet::debit($line, 200.00); // throws InsufficientBalanceException (would be -600.00)
```

---

## Reference uniqueness

Pass a `reference` to give `credit`/`debit`/`refund` a stable, deduplicated key. A reference is **unique per wallet**: reusing one on the same wallet is rejected with a `DuplicateReferenceException` instead of moving money twice:

```php
Wallet::credit($wallet, 50.00, reference: 'pay_123');
Wallet::credit($wallet, 50.00, reference: 'pay_123'); // throws DuplicateReferenceException
```

The check is **independent of the causer**, so anyone reusing the reference (a retry job, then an admin) is rejected the same way. The same reference used on a *different* wallet moves money there independently. It's enforced both by an in-transaction pre-check (an existence-only query inside the wallet lock) and a unique database index `(wallet_id, reference)` as the race backstop. Catch `DuplicateReferenceException` to make a retry safe — its `getReference()` / `getWallet()` tell you what collided.

Every transaction stores a non-null `reference`: when you don't pass one, the package mints a unique ULID (e.g. `txn_01j…`) so the column doubles as a stable public identifier. Movements without a caller reference each get a distinct auto-reference, so they never collide.

---

## Exceptions

All extend `Alifaraun\Wallet\Exceptions\WalletException` (which has a `context(): array`) and carry typed getters returning major-unit values.

| Exception | Thrown when | Key getters |
| --- | --- | --- |
| `InsufficientBalanceException` | debit would breach the balance floor | `getWallet()`, `getAttemptedAmount()`, `getAvailableBalance()`, `getMinBalance()` |
| `TransactionLimitExceededException` | per-transaction limit breached | `getBreachedBound()`, `getLimit()`, `getAttemptedAmount()` |
| `DailyLimitExceededException` | daily window limit breached | `getBreachedBound()`, `getLimit()`, `getDailyTotal()` |
| `CurrencyMismatchException` | cross-currency transfer | `getFromCurrency()`, `getToCurrency()` |
| `WalletNotActiveException` | operating on an inactive wallet | `getWallet()` |
| `InvalidAmountException` | non-positive / non-finite / non-numeric amount | `getAttemptedAmount()`, `getReason()` |
| `InvalidAttributeException` | a string input (`reference`, `type`, `description`, `name`, `ref`) exceeds its column length | `getAttribute()`, `getMaxLength()`, `getValue()` |
| `UnknownCurrencyException` | currency not known to the source | `getCurrencyCode()` |
| `DuplicateReferenceException` | a movement reuses a `reference` already present on that wallet | `getReference()`, `getWallet()` |
| `MissingDefaultCurrencyException` | a currency was omitted but `config('wallet.default_currency')` is not set | — |
| `WalletNotFoundException` | `walletOrFail()` finds no wallet | `getHolder()`, `getCurrency()` |

```php
use Alifaraun\Wallet\Exceptions\InsufficientBalanceException;
use Alifaraun\Wallet\Exceptions\TransactionLimitExceededException;
use Alifaraun\Wallet\Exceptions\DailyLimitExceededException;

try {
    Wallet::debit($wallet, 5000.00);
} catch (InsufficientBalanceException $e) {
    report("Need {$e->getAttemptedAmount()}, have {$e->getAvailableBalance()}");
} catch (TransactionLimitExceededException | DailyLimitExceededException $e) {
    report("Limit hit on the {$e->getBreachedBound()} bound");
}
```

> For a credit limit breach, `getLimit()` is `null` (credit limits come from config, not a DB row).

---

## Events

The package sends no notifications; it fires events you listen to. `WalletCreated` and `TransactionRecorded` are **dispatched after commit**, so listeners never act on a rolled-back movement.

| Event | When | Payload |
| --- | --- | --- |
| `WalletCreated` | a wallet is created | `$wallet` |
| `TransactionRecorded` | a movement commits | `$transaction`, `$wallet` |
| `LimitBreached` | just before a limit exception throws | `$wallet`, `$exception` |

```php
use Alifaraun\Wallet\Events\TransactionRecorded;

Event::listen(TransactionRecorded::class, function (TransactionRecorded $event) {
    $event->wallet->holder->notify(
        $event->transaction->debit
            ? new WalletDebited($event->transaction)
            : new WalletCredited($event->transaction)
    );
});
```

For heavy traffic, make such listeners `ShouldQueue` so the locked transaction stays short.

---

## Configuration

`config/wallet.php` (publish with the `wallet-config` tag):

```php
return [
    // Retry the whole transaction on deadlock / lock-wait (raise under heavy contention).
    'transaction_attempts' => (int) env('WALLET_TRANSACTION_ATTEMPTS', 1),

    // Swap any model for your own subclass.
    'models' => [
        'wallet' => \Alifaraun\Wallet\Models\Wallet::class,
        'transaction' => \Alifaraun\Wallet\Models\WalletTransaction::class,
        'limit' => \Alifaraun\Wallet\Models\WalletLimit::class,
        'daily_usage' => \Alifaraun\Wallet\Models\WalletDailyUsage::class,
    ],

    // Where currency metadata comes from.
    'currency_repository' => \Alifaraun\Wallet\Repositories\ConfigCurrencyRepository::class,
    // REQUIRED — used when you call createWallet()/walletOrCreate()/wallet() without a
    // currency. No hardcoded fallback: set it (here or via WALLET_DEFAULT_CURRENCY) or
    // a defaulted call throws MissingDefaultCurrencyException.
    'default_currency' => env('WALLET_DEFAULT_CURRENCY'),
    'currencies' => [ /* code => ['decimals' => int, 'symbol' => string] */ ],

    // How "today's total" is computed for daily limits.
    'daily_usage' => \Alifaraun\Wallet\Support\CounterTableUsage::class,

    // Limit rules. All positive major-unit numbers or null (= unlimited).
    'limit_resolver' => \Alifaraun\Wallet\Support\DefaultLimitResolver::class,
    'limits' => [
        'debit'  => ['default_min' => null, 'default_max' => null, 'daily_default_min' => null, 'daily_default_max' => null],
        'credit' => ['default' => ['min' => null, 'max' => null, 'daily_min' => null, 'daily_max' => null]],
    ],

    'ref_prefix' => env('WALLET_REF_PREFIX', 'wlt_'),                     // wallet refs
    'transaction_ref_prefix' => env('WALLET_TRANSACTION_REF_PREFIX', 'txn_'), // auto transaction refs
    'daily_window_timezone' => env('WALLET_DAILY_TIMEZONE', config('app.timezone', 'UTC')),
];
```

---

## Extending

Every moving part is a contract resolved from the container — bind your own or point the config at a different class.

### Currency source

Ship-default reads the config array. Switch to the DB-backed model, or your own:

```php
// config/wallet.php
'currency_repository' => \Alifaraun\Wallet\Repositories\EloquentCurrencyRepository::class,
```

```php
use Alifaraun\Wallet\Contracts\CurrencyRepository;

class MyCurrencies implements CurrencyRepository
{
    public function exists(string $code): bool { /* … */ }
    public function decimals(string $code): int { /* … */ }
    public function symbol(string $code): string { /* … */ }
}

// config/wallet.php => 'currency_repository' => MyCurrencies::class
```

### Daily-usage tracker

```php
// O(1) counter table (default) — best for high traffic:
'daily_usage' => \Alifaraun\Wallet\Support\CounterTableUsage::class,

// Zero-extra-table SUM() over the ledger — fine for low volume:
'daily_usage' => \Alifaraun\Wallet\Support\LedgerSumUsage::class,
```

### Limit resolver & models

Point `config('wallet.limit_resolver')` at your own `LimitResolver`, or `config('wallet.models.*')` at a subclass to add columns/behaviour without forking.

### Custom transaction types

Any string works as a `type`; you are not limited to the package's `TransactionType` enum:

```php
Wallet::debit($wallet, 5.00, type: 'card_issue');
Wallet::credit($wallet, 5.00, type: MyTypes::Bonus); // a BackedEnum also works
```

---

## Concurrency & high traffic

- **Correctness** comes from re-reading the wallet row with `lockForUpdate()` inside `DB::transaction`, then checking limits/balance, writing the ledger row, updating the balance, and recording usage — all atomically. The cache is never used for locking.
- **Daily limits stay O(1)** via the `wallet_daily_usage` counter (maintained inside the same transaction, so it rolls back with it).
- **Tuning:** set `WALLET_TRANSACTION_ATTEMPTS=3` (or more) to auto-retry on deadlock/lock-wait.
- **Read replicas:** the package uses your default connection; because the critical reads happen inside a transaction, Laravel routes them to the primary. Just don't serve wallets from an async replica with a non-sticky read/write split.
- **Throughput:** writes to *different* wallets scale freely; a single hot wallet is serialized (hundreds of ops/sec range). Scale by spreading load across many wallets.
- **Housekeeping:** `wallet_daily_usage` accrues one row per wallet per active day — prune old rows periodically.

> The bundled test suite runs on SQLite and verifies sequential logic; it does not (and cannot, on a single connection) prove the lock under real contention. Concurrency safety rests on the `lockForUpdate`-in-transaction design.

---

## Database schema

| Table | Purpose |
| --- | --- |
| `wallets` | one balance per `(holder, currency)`; `min_balance`, `is_active`, `extra` (JSON), unique `(holder_type, holder_id, currency)` |
| `wallet_transactions` | immutable ledger; non-null `reference` (unique per-wallet key / public id); polymorphic `operation` + `causer`; unique `(wallet_id, reference)` |
| `wallet_limits` | debit limit rules (scope + currency + optional type) |
| `wallet_daily_usage` | running per-(wallet, day, direction) totals for O(1) daily checks |
| `currencies` | optional; only used by `EloquentCurrencyRepository` |

All money columns are signed `BIGINT` minor units.

---

## Testing

```bash
composer install
composer test          # or: vendor/bin/phpunit
```

Static analysis and style:

```bash
vendor/bin/phpstan analyse
vendor/bin/pint --test
```

---

## Troubleshooting

| Symptom | Cause | Fix |
| --- | --- | --- |
| `UnknownCurrencyException` on `walletOrCreate()` | The currency code isn't in your source | Add it to `config('wallet.currencies')` (or your `currencies` table / custom repository) with its `decimals` and `symbol`. |
| `InvalidAmountException` | Amount is `0`, negative, non-finite, or a non-numeric string | Pass a positive numeric amount; a `fee` may be `0` but not negative. |
| `InvalidAttributeException` | A `reference`/`type`/`description`/`name`/`ref` string is longer than its column | Shorten the value (`reference` ≤ 64, `type` ≤ 50, the rest ≤ 255), or widen the column and the matching `WalletManager` constant. The package validates up front so you get this instead of a DB error. |
| `DuplicateReferenceException` | A `reference` already exists on that wallet (e.g. a replayed request) | References are unique per wallet — use a fresh one per distinct movement, or treat the exception as "already processed" and look up the existing transaction by `(wallet_id, reference)`. |
| `WalletNotActiveException` | `is_active` is `false` on the wallet | Re-activate it (`$wallet->update(['is_active' => true])`) or branch on `is_active` before moving money. |
| `InsufficientBalanceException` | Debit would breach `min_balance` (default `0`) | Fund the wallet, lower the amount, or set a negative `min_balance` for an overdraft line. |
| `TransactionLimitExceededException` / `DailyLimitExceededException` | A per-transaction or daily bound was hit | Inspect `getBreachedBound()` / `getLimit()`; adjust the `wallet_limits` row (debit) or `config('wallet.limits.credit')` (credit). |
| Balance looks wrong by a factor of 10/100 | A wrong `decimals` for the currency | Minor units depend on `decimals`; correct the currency definition (changing it after data exists needs a migration of stored values). |
| Listeners didn't fire on a rolled-back movement | By design | `WalletCreated` / `TransactionRecorded` are `afterCommit`; only `LimitBreached` fires before the rollback. |

---

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## Contributing

Pull requests are welcome. Please run `vendor/bin/phpunit`, `vendor/bin/phpstan analyse`, and `vendor/bin/pint` before submitting.

## Security

If you discover a security issue, please email **ali1996426@hotmail.com** instead of using the issue tracker.

## Credits

- [Ali Faraun](https://github.com/alifaraun)

## License

The MIT License (MIT). See [LICENSE](LICENSE).
