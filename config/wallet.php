<?php

use Alifaraun\Wallet\Models\Wallet;
use Alifaraun\Wallet\Models\WalletDailyUsage;
use Alifaraun\Wallet\Models\WalletLimit;
use Alifaraun\Wallet\Models\WalletTransaction;
use Alifaraun\Wallet\Repositories\ConfigCurrencyRepository;
use Alifaraun\Wallet\Support\CounterTableUsage;
use Alifaraun\Wallet\Support\DefaultLimitResolver;

return [

    /*
    |--------------------------------------------------------------------------
    | Transaction retry attempts
    |--------------------------------------------------------------------------
    |
    | Passed to DB::transaction($callback, $attempts). Laravel auto-retries the
    | whole closure on deadlock / lock-wait (a retry is safe: the whole movement
    | rolls back first, so nothing is double-applied). Defaults to 3; raise to 5+
    | under heavy contention on hot wallets, or set 1 to disable retries.
    |
    */

    'transaction_attempts' => (int) env('WALLET_TRANSACTION_ATTEMPTS', 3),

    /*
    |--------------------------------------------------------------------------
    | Eloquent models
    |--------------------------------------------------------------------------
    |
    | Override any of these with your own subclass to add columns/behaviour
    | without forking the package.
    |
    */

    'models' => [
        'wallet' => Wallet::class,
        'transaction' => WalletTransaction::class,
        'limit' => WalletLimit::class,
        'daily_usage' => WalletDailyUsage::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Polymorphic key type
    |--------------------------------------------------------------------------
    |
    | Column type for the polymorphic keys the package stores: the wallet
    | `holder`, and the transaction `operation` and `causer`. 'numeric' (the
    | default) uses unsignedBigInteger, matching Laravel's default
    | auto-incrementing models. Set to 'uuid' or 'ulid' if your holders /
    | causers / operations use string keys.
    |
    | This is read by the migrations, so it must be set BEFORE you migrate
    | (e.g. WALLET_MORPHS=uuid in .env). All three relations share the type;
    | for a mix of key strategies, publish the migrations and customise them.
    |
    */

    'morphs' => env('WALLET_MORPHS', 'numeric'),

    /*
    |--------------------------------------------------------------------------
    | Currency repository
    |--------------------------------------------------------------------------
    |
    | Resolves a currency code to its decimal precision / symbol / existence.
    | Default reads the 'currencies' array below (zero tables). Swap to
    | EloquentCurrencyRepository::class to read the package's currencies table,
    | or bind your own implementation of the CurrencyRepository contract.
    |
    */

    'currency_repository' => ConfigCurrencyRepository::class,

    /*
    |--------------------------------------------------------------------------
    | Default currency
    |--------------------------------------------------------------------------
    |
    | REQUIRED. Used whenever a currency is omitted (e.g. $holder->wallet() or
    | walletOrCreate() with no code). There is intentionally NO hardcoded
    | fallback: you must set this — via WALLET_DEFAULT_CURRENCY in your .env or
    | by editing the value below — to a code present in the 'currencies' list (or
    | your currency source). Leaving it empty throws MissingDefaultCurrencyException
    | the first time a currency is defaulted, so misconfiguration surfaces loudly
    | instead of silently picking a currency you didn't intend.
    |
    */

    'default_currency' => env('WALLET_DEFAULT_CURRENCY'),

    'currencies' => [
        'USD' => ['decimals' => 2, 'symbol' => '$'],
        'EUR' => ['decimals' => 2, 'symbol' => '€'],
        'GBP' => ['decimals' => 2, 'symbol' => '£'],
        'LYD' => ['decimals' => 3, 'symbol' => 'ل.د'],
        'USDT' => ['decimals' => 6, 'symbol' => '₮'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Limit resolution
    |--------------------------------------------------------------------------
    |
    | The debit limit resolver walks the wallet_limits override hierarchy. The
    | daily usage tracker answers "how much has this wallet moved today?" -
    | CounterTableUsage is O(1) (recommended), LedgerSumUsage is a zero-extra-
    | table SUM() fallback for low traffic.
    |
    */

    'limit_resolver' => DefaultLimitResolver::class,

    'daily_usage' => CounterTableUsage::class,

    /*
    |--------------------------------------------------------------------------
    | Limits
    |--------------------------------------------------------------------------
    |
    | All values are positive major-unit numbers, or null = unlimited. Both the
    | per-transaction (min/max) and daily-maximum bounds are enforced.
    |
    | debit.*  - last-resort fallback used only when no wallet_limits DB row
    |            matches a debit at all.
    | credit.* - the SOLE authority for credit limits (no DB table, no
    |            overrides), keyed by currency with a 'default' fallback.
    |
    */

    'limits' => [

        'debit' => [
            'default_min' => null,
            'default_max' => null,
            'daily_default_max' => null,
        ],

        'credit' => [
            'default' => [
                'min' => null,
                'max' => null,
                'daily_max' => null,
            ],
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Misc
    |--------------------------------------------------------------------------
    */

    // Prefix for auto-generated wallet refs and transaction references (the
    // latter is used only when a movement is made without a caller-supplied
    // idempotency reference).
    'ref_prefix' => env('WALLET_REF_PREFIX', 'wlt_'),

    'transaction_ref_prefix' => env('WALLET_TRANSACTION_REF_PREFIX', 'txn_'),

    // Timezone used for the calendar-day boundary of daily limits.
    'daily_window_timezone' => env('WALLET_DAILY_TIMEZONE', config('app.timezone', 'UTC')),

    /*
    |--------------------------------------------------------------------------
    | Low balance warning
    |--------------------------------------------------------------------------
    |
    | Each wallet may set its own `low_balance_threshold` (null = disabled, the
    | default) and `low_balance_mode`. A wallet with no mode of its own falls
    | back to this default. 'once' fires only when balance crosses below the
    | threshold; 'always' fires on every balance-decreasing movement while
    | balance stays at or below it.
    |
    */

    'low_balance' => [
        'default_mode' => env('WALLET_LOW_BALANCE_DEFAULT_MODE', 'once'),
    ],

];
