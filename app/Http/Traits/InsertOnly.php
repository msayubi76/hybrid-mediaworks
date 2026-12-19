<?php

declare(strict_types=1);

namespace App\Http\Traits;

use App\Http\Builders\InsertOnlyBuilder;
use App\Http\Exceptions\InsertOnlyViolation;
use Illuminate\Database\Query\Builder;

/**
 * Application-level insert-only guard. Blocks:
 *  - $model->save() on an existing row, update(), touch(), increment() (via `updating`)
 *  - $model->delete() (via `deleting`)
 *  - query-builder writes that skip model events (via InsertOnlyBuilder)
 * The database triggers are the second line of defence.
 */
trait InsertOnly
{
    public static function bootInsertOnly(): void
    {
        static::updating(function (): never {
            throw InsertOnlyViolation::for(static::class, 'update');
        });

        static::deleting(function (): never {
            throw InsertOnlyViolation::for(static::class, 'delete');
        });
    }

    /**
     * @param  Builder  $query
     */
    public function newEloquentBuilder($query): InsertOnlyBuilder
    {
        return new InsertOnlyBuilder($query);
    }
}
