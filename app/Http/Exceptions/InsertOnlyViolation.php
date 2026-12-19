<?php

declare(strict_types=1);

namespace App\Http\Exceptions;

use LogicException;

/**
 * Thrown when code tries to change or remove a row of an insert-only model.
 */
final class InsertOnlyViolation extends LogicException
{
    public static function for(string $model, string $operation): self
    {
        return new self("{$model} is insert-only: {$operation} is not allowed. Create a new record instead.");
    }
}
