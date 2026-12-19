<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\AllocationLine;
use App\Models\AllocationRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Admin-only view of a run. Explicit fields: no model is serialised whole.
 *
 * @mixin AllocationRun
 */
class AllocationRunResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // Member names come from the run's own snapshot: the name at the time of the
        // run, and no need to read the members table (owned by PoolService).
        $names = array_column($this->snapshot['members'], 'name', 'id');

        return [
            'id' => $this->id,
            'sequence' => $this->sequence,
            'total_cents' => $this->total_cents,
            'reason' => $this->reason,
            'supersedes_id' => $this->supersedes_id,
            'superseded_by_id' => $this->supersededBy?->id,
            'is_superseded' => $this->supersededBy !== null,
            'created_at' => $this->created_at?->toIso8601String(),
            'snapshot' => $this->snapshot,
            'lines' => $this->lines
                ->sortBy('member_id')
                ->values()
                ->map(fn (AllocationLine $line): array => [
                    'member_id' => $line->member_id,
                    'member_name' => $names[$line->member_id] ?? null,
                    'amount_cents' => $line->amount_cents,
                ])
                ->all(),
        ];
    }
}
