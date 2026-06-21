<?php

namespace Alifaraun\Wallet\Concerns;

use Alifaraun\Wallet\Exceptions\ImmutableModelException;
use Illuminate\Database\Eloquent\Model;

/**
 * Blocks direct create/update/delete on a model so every write must go through
 * the wallet manager, which wraps the allowed writes in scopedMutation().
 *
 * Each consuming class gets its own copy of the static gate flag (PHP traits
 * give every using class an independent static property), so toggling it on one
 * immutable model never opens the gate on another.
 *
 * Concurrency note: the gate is a per-class static flag toggled around the
 * allowed write. That is correct under php-fpm and standard (non-coroutine)
 * workers, where a single request owns the process for the duration of a
 * movement. Under Swoole coroutines (Octane running concurrent coroutines in one
 * worker) the flag is shared across coroutines, so treat it as a developer
 * guardrail against accidental direct writes rather than a hard security
 * boundary. The real integrity guarantees are the DB constraints and the
 * manager's locked transaction.
 */
trait InteractsWithImmutability
{
    protected static bool $allowsDirectMutation = false;

    public static function bootInteractsWithImmutability(): void
    {
        static::creating(function (Model $model) {
            if (!static::$allowsDirectMutation) {
                throw ImmutableModelException::for($model::class, 'create');
            }
        });

        static::updating(function (Model $model) {
            if (!static::$allowsDirectMutation) {
                throw ImmutableModelException::for($model::class, 'update');
            }
        });

        static::deleting(function (Model $model) {
            if (!static::$allowsDirectMutation) {
                throw ImmutableModelException::for($model::class, 'delete');
            }
        });
    }

    /**
     * Run a callback with direct mutation temporarily permitted (restoring the
     * previous gate state afterwards, so nested calls stay correct).
     */
    public static function scopedMutation(callable $callback): mixed
    {
        $previous = static::$allowsDirectMutation;
        static::$allowsDirectMutation = true;

        try {
            return $callback();
        } finally {
            static::$allowsDirectMutation = $previous;
        }
    }
}
