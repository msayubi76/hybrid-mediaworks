<?php

declare(strict_types=1);

namespace App\Models;

use App\Http\Traits\InsertOnly;
use Database\Factories\AllocationRunFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One allocation of a pool's paid contributions. Insert-only.
 * A run is "superseded" when a newer run points at it through supersedes_id;
 * nothing on this row ever changes.
 */
class AllocationRun extends Model
{
    /** @use HasFactory<AllocationRunFactory> */
    use HasFactory, InsertOnly;

    public const UPDATED_AT = null;

    /**
     * Deliberately empty: runs are created only by AllocationRunService.
     *
     * @var list<string>
     */
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'total_cents' => 'integer',
            'snapshot' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Pool, $this>
     */
    public function pool(): BelongsTo
    {
        return $this->belongsTo(Pool::class);
    }

    /**
     * @return HasMany<AllocationLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(AllocationLine::class);
    }

    /**
     * The run this one corrects.
     *
     * @return BelongsTo<AllocationRun, $this>
     */
    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }

    /**
     * The newer run that corrects this one, if any.
     *
     * @return HasOne<AllocationRun, $this>
     */
    public function supersededBy(): HasOne
    {
        return $this->hasOne(self::class, 'supersedes_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
