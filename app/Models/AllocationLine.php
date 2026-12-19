<?php

declare(strict_types=1);

namespace App\Models;

use App\Http\Traits\InsertOnly;
use Database\Factories\AllocationLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One member's share of an allocation run. Insert-only.
 */
class AllocationLine extends Model
{
    /** @use HasFactory<AllocationLineFactory> */
    use HasFactory, InsertOnly;

    public const UPDATED_AT = null;

    /**
     * Deliberately empty: lines are created only by AllocationRunService.
     *
     * @var list<string>
     */
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<AllocationRun, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(AllocationRun::class, 'allocation_run_id');
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
