<?php

namespace App\Models;

use App\Enums\WorkflowVersionStatus;
use Carbon\CarbonImmutable;
use Database\Factories\WorkflowVersionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property WorkflowVersionStatus $status
 * @property CarbonImmutable|null $published_at
 */
class WorkflowVersion extends Model
{
    /** @use HasFactory<WorkflowVersionFactory> */
    use HasFactory;

    protected $fillable = [
        'workflow_id',
        'version_number',
        'status',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => WorkflowVersionStatus::class,
            'published_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Workflow, $this> */
    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }

    /** @return HasMany<WorkflowNode, $this> */
    public function nodes(): HasMany
    {
        return $this->hasMany(WorkflowNode::class);
    }

    /** @return HasMany<WorkflowEdge, $this> */
    public function edges(): HasMany
    {
        return $this->hasMany(WorkflowEdge::class);
    }
}
