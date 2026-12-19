<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Http\Exceptions\InsertOnlyViolation;
use Illuminate\Database\Eloquent\Builder;

/**
 * Eloquent builder that refuses every write except INSERT.
 *
 * @template TModel of \Illuminate\Database\Eloquent\Model
 *
 * @extends Builder<TModel>
 */
class InsertOnlyBuilder extends Builder
{
    /** Query-builder writes reachable through __call that would skip the overrides below. */
    private const BLOCKED_PASSTHROUGH = [
        'updateOrInsert', 'updateFrom', 'incrementEach', 'decrementEach', 'truncate',
    ];

    public function update(array $values): never
    {
        $this->refuse('update');
    }

    public function upsert(array $values, $uniqueBy, $update = null): never
    {
        $this->refuse('upsert');
    }

    public function touch($column = null): never
    {
        $this->refuse('touch');
    }

    public function increment($column, $amount = 1, array $extra = []): never
    {
        $this->refuse('increment');
    }

    public function decrement($column, $amount = 1, array $extra = []): never
    {
        $this->refuse('decrement');
    }

    public function delete(): never
    {
        $this->refuse('delete');
    }

    public function forceDelete(): never
    {
        $this->refuse('forceDelete');
    }

    /**
     * @param  string  $method
     * @param  array<mixed>  $parameters
     */
    public function __call($method, $parameters)
    {
        if (in_array($method, self::BLOCKED_PASSTHROUGH, true)) {
            $this->refuse($method);
        }

        return parent::__call($method, $parameters);
    }

    private function refuse(string $operation): never
    {
        throw InsertOnlyViolation::for($this->model::class, $operation);
    }
}
