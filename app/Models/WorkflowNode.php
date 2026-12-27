<?php

namespace App\Models;

use App\Enums\WorkflowNodeType;
use App\Models\Concerns\BelongsToDraftWorkflowVersion;
use Database\Factories\WorkflowNodeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property WorkflowNodeType $type
 * @property array<array-key, mixed> $configuration
 * @property array<array-key, mixed> $position
 */
class WorkflowNode extends Model
{
    use BelongsToDraftWorkflowVersion;

    /** @use HasFactory<WorkflowNodeFactory> */
    use HasFactory;

    protected $fillable = [
        'workflow_version_id',
        'node_key',
        'type',
        'configuration',
        'position',
    ];

    protected function casts(): array
    {
        return [
            'type' => WorkflowNodeType::class,
            'configuration' => 'array',
            'position' => 'array',
        ];
    }

    /**
     * @return BelongsTo<WorkflowVersion, $this>
     */
    public function workflowVersion(): BelongsTo
    {
        return $this->belongsTo(WorkflowVersion::class);
    }
}
