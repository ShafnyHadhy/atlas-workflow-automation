<?php

namespace Tests\Feature\Workflows;

use App\Actions\Workflows\CreateWorkflow;
use App\Actions\Workflows\CreateWorkflowDraft;
use App\Actions\Workflows\PublishWorkflowVersion;
use App\Enums\WorkflowNodeType;
use App\Enums\WorkflowVersionStatus;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PublishWorkflowVersionTest extends TestCase
{
    use RefreshDatabase;

    private function createWorkflow(): Workflow
    {
        return app(CreateWorkflow::class)->execute(
            Workspace::factory()->create(),
            'Invoice Processing',
        );
    }

    private function createActionNode(WorkflowVersion $draft): void
    {
        $draft->nodes()->create([
            'node_key' => (string) Str::uuid(),
            'type' => WorkflowNodeType::Action,
            'configuration' => [],
            'position' => [
                'x' => 200,
                'y' => 200,
            ],
        ]);
    }

    public function test_it_publishes_a_valid_draft(): void
    {
        $workflow = $this->createWorkflow();

        $draft = $workflow->versions()->firstOrFail();

        $published = app(PublishWorkflowVersion::class)
            ->execute($draft);

        $this->assertSame(
            WorkflowVersionStatus::Published,
            $published->status,
        );

        $this->assertNotNull($published->published_at);

        $this->assertDatabaseHas('workflow_versions', [
            'id' => $draft->id,
            'status' => 'published',
        ]);
    }

    public function test_it_archives_the_previous_published_version(): void
    {
        $workflow = $this->createWorkflow();

        $publishAction = app(PublishWorkflowVersion::class);

        $versionOne = $publishAction->execute(
            $workflow->versions()->firstOrFail(),
        );

        $versionOnePublishedAt = $versionOne->published_at;

        $draftTwo = app(CreateWorkflowDraft::class)
            ->execute($workflow);

        $versionTwo = $publishAction->execute($draftTwo);

        $this->assertSame(
            WorkflowVersionStatus::Archived,
            $versionOne->fresh()->status,
        );

        $this->assertSame(
            WorkflowVersionStatus::Published,
            $versionTwo->status,
        );

        $this->assertSame(
            1,
            $workflow->versions()
                ->where('status', 'published')
                ->count(),
        );

        // Archiving preserves the historical publication timestamp.
        $this->assertEquals(
            $versionOnePublishedAt,
            $versionOne->fresh()->published_at,
        );
    }

    public function test_it_rejects_a_graph_without_a_trigger(): void
    {
        $workflow = $this->createWorkflow();

        $draft = $workflow->versions()
            ->with('nodes')
            ->firstOrFail();

        $trigger = $draft->nodes->firstWhere(
            'type',
            WorkflowNodeType::Trigger,
        );

        $this->assertNotNull($trigger);

        $trigger->delete();

        try {
            app(PublishWorkflowVersion::class)->execute($draft);

            $this->fail('An invalid graph must not be published.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'graph',
                $exception->errors(),
            );
        }

        $this->assertSame(
            WorkflowVersionStatus::Draft,
            $draft->fresh()->status,
        );
    }

    public function test_it_rejects_a_graph_containing_a_cycle(): void
    {
        $workflow = $this->createWorkflow();

        $draft = $workflow->versions()
            ->with('nodes')
            ->firstOrFail();

        $trigger = $draft->nodes->firstWhere(
            'type',
            WorkflowNodeType::Trigger,
        );

        $end = $draft->nodes->firstWhere(
            'type',
            WorkflowNodeType::End,
        );

        $this->assertNotNull($trigger);
        $this->assertNotNull($end);

        // The starter graph already has Trigger -> Action -> End.
        // Adding End -> Trigger creates a directed cycle.
        $draft->edges()->create([
            'source_node_key' => $end->node_key,
            'target_node_key' => $trigger->node_key,
            'condition' => null,
        ]);

        try {
            app(PublishWorkflowVersion::class)->execute($draft);

            $this->fail('A cyclic graph must not be published.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'graph',
                $exception->errors(),
            );
        }

        $this->assertSame(
            WorkflowVersionStatus::Draft,
            $draft->fresh()->status,
        );
    }

    public function test_failed_publication_preserves_the_current_published_version(): void
    {
        $workflow = $this->createWorkflow();

        $publishAction = app(PublishWorkflowVersion::class);

        $versionOne = $publishAction->execute(
            $workflow->versions()->firstOrFail(),
        );

        $draftTwo = app(CreateWorkflowDraft::class)
            ->execute($workflow);

        // Make the second version invalid before attempting publication.
        $trigger = $draftTwo->nodes()
            ->where('type', WorkflowNodeType::Trigger->value)
            ->firstOrFail();

        $trigger->delete();

        try {
            $publishAction->execute($draftTwo);

            $this->fail('Invalid publication should fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'graph',
                $exception->errors(),
            );
        }

        $this->assertSame(
            WorkflowVersionStatus::Published,
            $versionOne->fresh()->status,
        );

        $this->assertSame(
            WorkflowVersionStatus::Draft,
            $draftTwo->fresh()->status,
        );

        $this->assertSame(
            1,
            $workflow->versions()
                ->where('status', 'published')
                ->count(),
        );
    }

    public function test_it_rejects_publishing_an_already_published_version(): void
    {
        $workflow = $this->createWorkflow();

        $published = app(PublishWorkflowVersion::class)
            ->execute($workflow->versions()->firstOrFail());

        try {
            app(PublishWorkflowVersion::class)->execute($published);

            $this->fail('An already published version must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'version',
                $exception->errors(),
            );
        }

        $this->assertSame(
            WorkflowVersionStatus::Published,
            $published->fresh()->status,
        );
    }

    public function test_it_accepts_a_direct_trigger_to_end_graph(): void
    {
        $workflow = $this->createWorkflow();

        $draft = $workflow->versions()
            ->with('nodes')
            ->firstOrFail();

        $trigger = $draft->nodes->firstWhere(
            'type',
            WorkflowNodeType::Trigger,
        );

        $action = $draft->nodes->firstWhere(
            'type',
            WorkflowNodeType::Action,
        );

        $end = $draft->nodes->firstWhere(
            'type',
            WorkflowNodeType::End,
        );

        $this->assertNotNull($trigger);
        $this->assertNotNull($action);
        $this->assertNotNull($end);

        // Remove the existing connections and Action node.
        $draft->edges()->delete();
        $action->delete();

        // Connect Trigger directly to End.
        $draft->edges()->create([
            'source_node_key' => $trigger->node_key,
            'target_node_key' => $end->node_key,
            'condition' => null,
        ]);

        $published = app(PublishWorkflowVersion::class)
            ->execute($draft);

        $this->assertSame(
            WorkflowVersionStatus::Published,
            $published->status,
        );
    }

    public function test_it_rejects_a_branching_graph(): void
    {
        $workflow = $this->createWorkflow();

        $draft = $workflow->versions()
            ->with('nodes', 'edges')
            ->firstOrFail();

        $trigger = $draft->nodes->firstWhere(
            'type',
            WorkflowNodeType::Trigger,
        );

        $action = $draft->nodes->firstWhere(
            'type',
            WorkflowNodeType::Action,
        );

        $end = $draft->nodes->firstWhere(
            'type',
            WorkflowNodeType::End,
        );

        $this->assertNotNull($trigger);
        $this->assertNotNull($action);
        $this->assertNotNull($end);

        $this->createActionNode($draft);

        $secondAction = $draft->nodes()
            ->where('type', WorkflowNodeType::Action->value)
            ->where('node_key', '!=', $action->node_key)
            ->firstOrFail();

        // Remove the original connections.
        $draft->edges()->delete();

        // Create two paths from Trigger to End.
        $draft->edges()->createMany([
            [
                'source_node_key' => $trigger->node_key,
                'target_node_key' => $action->node_key,
                'condition' => null,
            ],
            [
                'source_node_key' => $trigger->node_key,
                'target_node_key' => $secondAction->node_key,
                'condition' => null,
            ],
            [
                'source_node_key' => $action->node_key,
                'target_node_key' => $end->node_key,
                'condition' => null,
            ],
            [
                'source_node_key' => $secondAction->node_key,
                'target_node_key' => $end->node_key,
                'condition' => null,
            ],
        ]);

        try {
            app(PublishWorkflowVersion::class)->execute($draft);

            $this->fail('A branching graph must not be published.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('graph', $exception->errors());
        }

        $this->assertSame(
            WorkflowVersionStatus::Draft,
            $draft->fresh()->status,
        );
    }

    public function test_it_rejects_a_merging_graph(): void
    {
        $workflow = $this->createWorkflow();

        $draft = $workflow->versions()
            ->with('nodes')
            ->firstOrFail();

        $trigger = $draft->nodes->firstWhere(
            'type',
            WorkflowNodeType::Trigger,
        );

        $action = $draft->nodes->firstWhere(
            'type',
            WorkflowNodeType::Action,
        );

        $end = $draft->nodes->firstWhere(
            'type',
            WorkflowNodeType::End,
        );

        $this->assertNotNull($trigger);
        $this->assertNotNull($action);
        $this->assertNotNull($end);

        $this->createActionNode($draft);

        $secondAction = $draft->nodes()
            ->where('type', WorkflowNodeType::Action->value)
            ->where('node_key', '!=', $action->node_key)
            ->firstOrFail();

        // Remove the original connections.
        $draft->edges()->delete();

        // Both Action A and the Trigger connect to Action B.
        $draft->edges()->createMany([
            [
                'source_node_key' => $trigger->node_key,
                'target_node_key' => $action->node_key,
                'condition' => null,
            ],
            [
                'source_node_key' => $trigger->node_key,
                'target_node_key' => $secondAction->node_key,
                'condition' => null,
            ],
            [
                'source_node_key' => $action->node_key,
                'target_node_key' => $secondAction->node_key,
                'condition' => null,
            ],
            [
                'source_node_key' => $secondAction->node_key,
                'target_node_key' => $end->node_key,
                'condition' => null,
            ],
        ]);

        try {
            app(PublishWorkflowVersion::class)->execute($draft);

            $this->fail('A merging graph must not be published.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('graph', $exception->errors());
        }

        $this->assertSame(
            WorkflowVersionStatus::Draft,
            $draft->fresh()->status,
        );
    }

    public function test_it_rejects_a_disconnected_node(): void
    {
        $workflow = $this->createWorkflow();

        $draft = $workflow->versions()
            ->with('nodes')
            ->firstOrFail();

        $this->createActionNode($draft);

        try {
            app(PublishWorkflowVersion::class)->execute($draft);

            $this->fail('A disconnected node must not be published.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('graph', $exception->errors());
        }

        $this->assertSame(
            WorkflowVersionStatus::Draft,
            $draft->fresh()->status,
        );
    }
}
