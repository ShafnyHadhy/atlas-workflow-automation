<?php

namespace App\Actions\Workflows;

use App\Enums\WorkflowVersionStatus;
use App\Models\WorkflowVersion;
use Illuminate\Support\Facades\DB;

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

            if ($version->status !== WorkflowVersionStatus::Draft) {
                throw new \LogicException(
                    'Only draft workflow versions can be updated.'
                );
            }

            $version->nodes()->delete();
            $version->edges()->delete();

            foreach ($nodes as $node) {
                $version->nodes()->create($node);
            }

            foreach ($edges as $edge) {
                $version->edges()->create($edge);
            }

            return true;
        });
    }
}
