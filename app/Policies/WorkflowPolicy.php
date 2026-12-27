<?php

namespace App\Policies;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workflow;
use App\Models\Workspace;

class WorkflowPolicy
{
    /**
     * Determine whether the user can view the workflow.
     */
    public function view(User $user, Workflow $workflow): bool
    {
        return $this->hasAnyRole(
            $user,
            $workflow->workspace()->first(),
            WorkspaceRole::Owner,
            WorkspaceRole::Admin,
            WorkspaceRole::Member,
            WorkspaceRole::Viewer,
        );
    }

    /**
     * Determine whether the user can create workflows in a workspace.
     */
    public function create(User $user, Workspace $workspace): bool
    {
        return $this->hasAnyRole(
            $user,
            $workspace,
            WorkspaceRole::Owner,
            WorkspaceRole::Admin,
            WorkspaceRole::Member,
        );
    }

    /**
     * Determine whether the user can update a workflow draft.
     */
    public function update(User $user, Workflow $workflow): bool
    {
        return $this->hasAnyRole(
            $user,
            $workflow->workspace()->first(),
            WorkspaceRole::Owner,
            WorkspaceRole::Admin,
            WorkspaceRole::Member,
        );
    }

    /**
     * Determine whether the user can publish a workflow version.
     */
    public function publish(User $user, Workflow $workflow): bool
    {
        return $this->hasAnyRole(
            $user,
            $workflow->workspace()->first(),
            WorkspaceRole::Owner,
            WorkspaceRole::Admin,
        );
    }

    /**
     * Determine whether the user can delete a workflow.
     */
    public function delete(User $user, Workflow $workflow): bool
    {
        return $this->hasAnyRole(
            $user,
            $workflow->workspace()->first(),
            WorkspaceRole::Owner,
            WorkspaceRole::Admin,
        );
    }

    /**
     * Determine whether the user can execute a workflow.
     */
    public function execute(User $user, Workflow $workflow): bool
    {
        return $this->hasAnyRole(
            $user,
            $workflow->workspace()->first(),
            WorkspaceRole::Owner,
            WorkspaceRole::Admin,
            WorkspaceRole::Member,
        );
    }

    /**
     * Check whether the user has one of the specified roles in a workspace.
     */
    private function hasAnyRole(
        User $user,
        ?Workspace $workspace,
        WorkspaceRole ...$roles,
    ): bool {
        if ($workspace === null) {
            return false;
        }

        $roleValues = array_map(
            static fn (WorkspaceRole $role): string => $role->value,
            $roles,
        );

        return $workspace->memberships()
            ->where('user_id', $user->id)
            ->whereIn('role', $roleValues)
            ->exists();
    }
}
