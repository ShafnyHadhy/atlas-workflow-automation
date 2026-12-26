<?php

namespace App\Models\Concerns;

use App\Enums\WorkflowVersionStatus;
use App\Models\WorkflowVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

trait BelongsToDraftWorkflowVersion
{
    protected static function bootBelongsToDraftWorkflowVersion(): void
    {
        static::creating(function (Model $model): void {
            self::ensureDraftVersion($model);
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('workflow_version_id')) {
                throw ValidationException::withMessages([
                    'workflow_version_id' => 'Workflow nodes and edges cannot be moved between versions.',
                ]);
            }

            self::ensureDraftVersion($model);
        });

        static::deleting(function (Model $model): void {
            self::ensureDraftVersion($model);
        });
    }

    private static function ensureDraftVersion(Model $model): void
    {
        $version = WorkflowVersion::query()
            ->whereKey($model->getAttribute('workflow_version_id'))
            ->first();

        if (! $version || $version->status !== WorkflowVersionStatus::Draft) {
            throw ValidationException::withMessages([
                'version' => 'Nodes and edges can only be modified in draft workflow versions.',
            ]);
        }
    }
}
