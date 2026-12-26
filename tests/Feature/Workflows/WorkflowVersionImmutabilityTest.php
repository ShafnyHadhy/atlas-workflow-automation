<?php

namespace Tests\Feature\Workflows;

use App\Actions\Workflows\CreateWorkflow;
use App\Actions\Workflows\CreateWorkflowDraft;
use App\Actions\Workflows\PublishWorkflowVersion;
use App\Enums\WorkflowVersionStatus;
use App\Models\WorkflowVersion;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WorkflowVersionImmutabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_published_version_metadata_cannot_be_changed(): void
    {
        $workspace = Workspace::factory()->create();

        $workflow = app(CreateWorkflow::class)->execute(
            workspace: $workspace,
            name: 'Invoice Processing',
        );

        $version = $workflow->versions()->firstOrFail();

        app(PublishWorkflowVersion::class)->execute($version);

        $publishedVersion = $version->fresh();

        try {
            $publishedVersion->version_number = 99;
            $publishedVersion->save();

            $this->fail('Expected a ValidationException was not thrown.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('workflow_versions', [
                'id' => $version->id,
                'version_number' => 1,
                'status' => WorkflowVersionStatus::Published->value,
            ]);
        }
    }

    public function test_archived_version_metadata_cannot_be_changed(): void
    {
        $workspace = Workspace::factory()->create();

        $workflow = app(CreateWorkflow::class)->execute(
            workspace: $workspace,
            name: 'Invoice Processing',
        );

        $firstVersion = $workflow->versions()->firstOrFail();

        app(PublishWorkflowVersion::class)->execute($firstVersion);

        app(CreateWorkflowDraft::class)->execute($workflow);

        $secondVersion = $workflow->versions()
            ->where('status', WorkflowVersionStatus::Draft->value)
            ->firstOrFail();

        app(PublishWorkflowVersion::class)->execute($secondVersion);

        $archivedVersion = $firstVersion->fresh();

        try {
            $archivedVersion->version_number = 99;
            $archivedVersion->save();

            $this->fail('Expected a ValidationException was not thrown.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('workflow_versions', [
                'id' => $firstVersion->id,
                'version_number' => 1,
                'status' => WorkflowVersionStatus::Archived->value,
            ]);
        }
    }

    public function test_publishing_a_replacement_archives_previous_version(): void
    {
        $workspace = Workspace::factory()->create();

        $workflow = app(CreateWorkflow::class)->execute(
            workspace: $workspace,
            name: 'Invoice Processing',
        );

        $firstVersion = $workflow->versions()->firstOrFail();

        app(PublishWorkflowVersion::class)->execute($firstVersion);

        app(CreateWorkflowDraft::class)->execute($workflow);

        $secondVersion = $workflow->versions()
            ->where('status', WorkflowVersionStatus::Draft->value)
            ->firstOrFail();

        app(PublishWorkflowVersion::class)->execute($secondVersion);

        $this->assertSame(
            WorkflowVersionStatus::Archived,
            $firstVersion->fresh()->status,
        );

        $this->assertSame(
            WorkflowVersionStatus::Published,
            $secondVersion->fresh()->status,
        );
    }

    public function test_node_cannot_be_created_in_a_published_version(): void
    {
        $version = $this->createPublishedVersion();

        $existingNode = $version->nodes()->firstOrFail();

        $this->expectException(ValidationException::class);

        $version->nodes()->create([
            'node_key' => (string) Str::uuid(),
            'type' => $existingNode->type,
            'configuration' => $existingNode->configuration,
            'position' => $existingNode->position,
        ]);
    }

    public function test_node_cannot_be_updated_in_a_published_version(): void
    {
        $version = $this->createPublishedVersion();

        $node = $version->nodes()->firstOrFail();

        $this->expectException(ValidationException::class);

        $node->update([
            'configuration' => ['modified' => true],
        ]);
    }

    public function test_node_cannot_be_deleted_from_a_published_version(): void
    {
        $version = $this->createPublishedVersion();

        $node = $version->nodes()->firstOrFail();

        $this->expectException(ValidationException::class);

        $node->delete();
    }

    public function test_edge_cannot_be_created_in_a_published_version(): void
    {
        $version = $this->createPublishedVersion();

        $existingEdge = $version->edges()->firstOrFail();

        $this->expectException(ValidationException::class);

        $version->edges()->create([
            'source_node_key' => $existingEdge->source_node_key,
            'target_node_key' => $existingEdge->target_node_key,
            'condition' => $existingEdge->condition,
        ]);
    }

    public function test_edge_cannot_be_updated_in_a_published_version(): void
    {
        $version = $this->createPublishedVersion();

        $edge = $version->edges()->firstOrFail();

        $this->expectException(ValidationException::class);

        $edge->update([
            'condition' => ['modified' => true],
        ]);
    }

    public function test_edge_cannot_be_deleted_from_a_published_version(): void
    {
        $version = $this->createPublishedVersion();

        $edge = $version->edges()->firstOrFail();

        $this->expectException(ValidationException::class);

        $edge->delete();
    }

    private function createPublishedVersion(): WorkflowVersion
    {
        $workspace = Workspace::factory()->create();

        $workflow = app(CreateWorkflow::class)->execute(
            workspace: $workspace,
            name: 'Invoice Processing',
        );

        $version = $workflow->versions()->firstOrFail();

        return app(PublishWorkflowVersion::class)->execute($version);
    }

    public function test_node_cannot_be_created_in_an_archived_version(): void
    {
        $version = $this->createArchivedVersion();

        $existingNode = $version->nodes()->firstOrFail();

        $this->expectException(ValidationException::class);

        $version->nodes()->create([
            'node_key' => (string) Str::uuid(),
            'type' => $existingNode->type,
            'configuration' => $existingNode->configuration,
            'position' => $existingNode->position,
        ]);
    }

    public function test_node_cannot_be_updated_in_an_archived_version(): void
    {
        $version = $this->createArchivedVersion();

        $node = $version->nodes()->firstOrFail();

        $this->expectException(ValidationException::class);

        $node->update([
            'configuration' => ['modified' => true],
        ]);
    }

    public function test_node_cannot_be_deleted_from_an_archived_version(): void
    {
        $version = $this->createArchivedVersion();

        $node = $version->nodes()->firstOrFail();

        $this->expectException(ValidationException::class);

        $node->delete();
    }

    public function test_edge_cannot_be_created_in_an_archived_version(): void
    {
        $version = $this->createArchivedVersion();

        $existingEdge = $version->edges()->firstOrFail();

        $this->expectException(ValidationException::class);

        $version->edges()->create([
            'source_node_key' => $existingEdge->source_node_key,
            'target_node_key' => $existingEdge->target_node_key,
            'condition' => $existingEdge->condition,
        ]);
    }

    public function test_edge_cannot_be_updated_in_an_archived_version(): void
    {
        $version = $this->createArchivedVersion();

        $edge = $version->edges()->firstOrFail();

        $this->expectException(ValidationException::class);

        $edge->update([
            'condition' => ['modified' => true],
        ]);
    }

    public function test_edge_cannot_be_deleted_from_an_archived_version(): void
    {
        $version = $this->createArchivedVersion();

        $edge = $version->edges()->firstOrFail();

        $this->expectException(ValidationException::class);

        $edge->delete();
    }

    private function createArchivedVersion(): WorkflowVersion
    {
        $publishedVersion = $this->createPublishedVersion();

        $workflow = $publishedVersion->workflow;

        app(CreateWorkflowDraft::class)->execute($workflow);

        $replacementDraft = $workflow->versions()
            ->where('status', WorkflowVersionStatus::Draft->value)
            ->firstOrFail();

        app(PublishWorkflowVersion::class)->execute($replacementDraft);

        return $publishedVersion->fresh();
    }

    public function test_draft_nodes_can_be_created_updated_and_deleted(): void
    {
        $version = $this->createPublishedVersion();

        app(CreateWorkflowDraft::class)->execute($version->workflow);

        $draft = $version->workflow->versions()
            ->where('status', WorkflowVersionStatus::Draft->value)
            ->firstOrFail();

        $existingNode = $draft->nodes()->firstOrFail();

        $createdNode = $draft->nodes()->create([
            'node_key' => (string) Str::uuid(),
            'type' => $existingNode->type,
            'configuration' => $existingNode->configuration,
            'position' => $existingNode->position,
        ]);

        $createdNode->update([
            'configuration' => ['updated' => true],
        ]);

        $this->assertSame(
            ['updated' => true],
            $createdNode->fresh()->configuration,
        );

        $createdNode->delete();

        $this->assertDatabaseMissing('workflow_nodes', [
            'id' => $createdNode->id,
        ]);
    }

    public function test_draft_edges_can_be_created_updated_and_deleted(): void
    {
        $version = $this->createPublishedVersion();

        app(CreateWorkflowDraft::class)->execute($version->workflow);

        $draft = $version->workflow->versions()
            ->where('status', WorkflowVersionStatus::Draft->value)
            ->firstOrFail();

        $nodes = $draft->nodes()->get();

        $createdEdge = $draft->edges()->create([
            'source_node_key' => $nodes[0]->node_key,
            'target_node_key' => $nodes[2]->node_key,
            'condition' => null,
        ]);

        $createdEdge->update([
            'condition' => ['updated' => true],
        ]);

        $this->assertSame(
            ['updated' => true],
            $createdEdge->fresh()->condition,
        );

        $createdEdge->delete();

        $this->assertDatabaseMissing('workflow_edges', [
            'id' => $createdEdge->id,
        ]);
    }

    public function test_node_cannot_be_moved_between_workflow_versions(): void
    {
        $publishedVersion = $this->createPublishedVersion();

        app(CreateWorkflowDraft::class)->execute($publishedVersion->workflow);

        $draftVersion = $publishedVersion->workflow->versions()
            ->where('status', WorkflowVersionStatus::Draft->value)
            ->firstOrFail();

        $node = $publishedVersion->nodes()->firstOrFail();

        $this->expectException(ValidationException::class);

        $node->workflow_version_id = $draftVersion->id;
        $node->save();
    }

    public function test_edge_cannot_be_moved_between_workflow_versions(): void
    {
        $publishedVersion = $this->createPublishedVersion();

        app(CreateWorkflowDraft::class)->execute($publishedVersion->workflow);

        $draftVersion = $publishedVersion->workflow->versions()
            ->where('status', WorkflowVersionStatus::Draft->value)
            ->firstOrFail();

        $edge = $publishedVersion->edges()->firstOrFail();

        $this->expectException(ValidationException::class);

        $edge->workflow_version_id = $draftVersion->id;
        $edge->save();
    }
}
