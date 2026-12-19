<?php

declare(strict_types=1);

namespace App\Services\Allocation;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A run cannot be created as requested. Rendered as a 422 validation error over HTTP,
 * so controllers stay thin.
 */
final class AllocationRunRejected extends RuntimeException
{
    private function __construct(string $message, private readonly string $field)
    {
        parent::__construct($message);
    }

    public static function reasonRequired(): self
    {
        return new self('This pool already has a run. A correction run needs a reason.', 'reason');
    }

    public static function noMembers(): self
    {
        return new self('This pool has no members to allocate to.', 'pool');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'errors' => [$this->field => [$this->getMessage()]],
        ], 422);
    }
}
