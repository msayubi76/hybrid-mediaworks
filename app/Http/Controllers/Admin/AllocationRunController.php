<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreateAllocationRunRequest;
use App\Http\Resources\AllocationRunResource;
use App\Models\Pool;
use App\Services\Allocation\AllocationRunService;
use Illuminate\Http\JsonResponse;

class AllocationRunController extends Controller
{
    /**
     * Current run and full history for a pool.
     */
    public function index(Pool $pool, AllocationRunService $runs): JsonResponse
    {
        $current = $runs->current($pool);

        return response()->json([
            'pool' => ['id' => $pool->id, 'name' => $pool->name],
            'current' => $current === null ? null : (new AllocationRunResource($current))->resolve(),
            'history' => AllocationRunResource::collection($runs->history($pool))->resolve(),
        ]);
    }

    /**
     * Create a run (or a correction run, which needs a reason).
     */
    public function store(CreateAllocationRunRequest $request, Pool $pool, AllocationRunService $runs): JsonResponse
    {
        $run = $runs->create($pool, $request->user(), $request->validated('reason'));

        return (new AllocationRunResource($run))->response()->setStatusCode(201);
    }
}
