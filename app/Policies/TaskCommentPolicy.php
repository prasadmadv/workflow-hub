<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;

class TaskCommentPolicy
{
    public function viewAny(User $user, Task $task): bool
    {
        return $this->canAccessTaskComments($user, $task);
    }

    public function create(User $user, Task $task): bool
    {
        return $this->canAccessTaskComments($user, $task);
    }

    public function update(User $user, TaskComment $comment): bool
    {
        $task = $comment->task;

        if (! $this->canAccessTaskComments($user, $task)) {
            return false;
        }

        $membership = $this->activeOrganizationMembership($user, $task);

        return $comment->user_id === $user->id
            || in_array($membership->role, ['owner', 'manager'], true);
    }

    public function delete(User $user, TaskComment $comment): bool
    {
        return $this->update($user, $comment);
    }

    private function canAccessTaskComments(User $user, Task $task): bool
    {
        $membership = $this->activeOrganizationMembership($user, $task);

        if ($membership === null) {
            return false;
        }

        if (in_array($membership->role, ['owner', 'manager'], true)) {
            return true;
        }

        return $membership->role === 'member'
            && $task->project->members()
                ->where('users.id', $user->id)
                ->exists();
    }

    private function activeOrganizationMembership(User $user, Task $task)
    {
        return $user->organizationMemberships()
            ->where('organization_id', $task->project->organization_id)
            ->where('status', 'active')
            ->first();
    }
}
