<?php

namespace App\Actions\Workflows;

use App\Enums\WorkflowVersionStatus;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type WorkflowNodePayload array{
 *     node_key: string,
 *     type: 'trigger'|'action'|'end',
 *     configuration: array<array-key, mixed>,
 *     position: array{
 *         x: int|float|numeric-string,
 *         y: int|float|numeric-string
 *     }
 * }
 * @phpstan-type WorkflowEdgePayload array{
 *     source_node_key: string,
 *     target_node_key: string,
 *     condition?: array<array-key, mixed>|null
 * }
 */
class UpdateWorkflowDraft
{
    /**
     * @param  array<array-key, WorkflowNodePayload>  $nodes
     * @param  array<array-key, WorkflowEdgePayload>  $edges
     */
    public function execute(
        WorkflowVersion $version,
        array $nodes,
        array $edges,
    ): bool {
        return DB::transaction(function () use ($version, $nodes, $edges) {
            $workflow = Workflow::query()
                ->whereKey($version->workflow_id)
                ->lockForUpdate()
                ->firstOrFail();

            $draft = $workflow->versions()
                ->whereKey($version->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($draft->status !== WorkflowVersionStatus::Draft) {
                throw ValidationException::withMessages([
                    'version' => 'Only draft workflow versions can be updated.',
                ]);
            }

            $draft->nodes()->delete();
            $draft->edges()->delete();

            foreach ($nodes as $node) {
                $draft->nodes()->create($node);
            }

            foreach ($edges as $edge) {
                $draft->edges()->create($edge);
            }

            return true;
        });
    }
}
