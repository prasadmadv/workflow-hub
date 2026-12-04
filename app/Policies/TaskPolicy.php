<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\User;

class TaskPolicy
{
    public function viewAssignees(User $user, Task $task): bool
    {
        $project = $task->project;
        $membership = $user->organizationMemberships()
            ->where('organization_id', $project->organization_id)
            ->where('status', 'active')
            ->first();

        if ($membership === null) {
            return false;
        }

        if (in_array($membership->role, ['owner', 'manager'], true)) {
            return true;
        }

        return $membership->role === 'member'
            && $project->members()
                ->where('users.id', $user->id)
                ->exists();
    }
}
