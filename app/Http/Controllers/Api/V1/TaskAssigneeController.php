<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreTaskAssigneeRequest;
use App\Http\Resources\Api\V1\TaskAssigneeResource;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class TaskAssigneeController extends Controller
{
    public function index(Request $request, string $organizationId, string $projectId, string $taskId)
    {
        $organization = $this->activeOrganization($request, $organizationId);
        $project = $organization->projects()->whereKey($projectId)->firstOrFail();
        $task = $project->tasks()->whereKey($taskId)->firstOrFail();

        $this->authorize('viewAssignees', $task);

        $assignees = $task->assignees()->get(['users.id', 'users.name']);

        return response()->json([
            'message' => 'Task assignees retrieved successfully',
            'data' => TaskAssigneeResource::collection($assignees),
        ]);
    }

    public function store(
        StoreTaskAssigneeRequest $request,
        string $organizationId,
        string $projectId,
        string $taskId
    ) {
        $organization = $this->activeOrganization($request, $organizationId);
        $project = $organization->projects()->whereKey($projectId)->firstOrFail();
        $task = $project->tasks()->whereKey($taskId)->firstOrFail();

        $this->authorize('update', $project);

        $userId = $request->validated('user_id');
        $activeMembership = $organization->members()
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->first();

        if (
            $activeMembership === null
            || ! $project->members()->where('users.id', $userId)->exists()
        ) {
            abort(404);
        }

        if ($this->isAssigned($task, $userId)) {
            return $this->alreadyAssignedResponse();
        }

        try {
            $task->assignees()->attach($activeMembership->user_id, [
                'assigned_by' => $request->user()->id,
            ]);
        } catch (QueryException $exception) {
            if ($this->isAssigned($task, $activeMembership->user_id)) {
                return $this->alreadyAssignedResponse();
            }

            throw $exception;
        }

        $assignee = $task->assignees()
            ->whereKey($activeMembership->user_id)
            ->firstOrFail();

        return response()->json([
            'message' => 'Task assignee added successfully',
            'data' => new TaskAssigneeResource($assignee),
        ], 201);
    }

    public function destroy(
        Request $request,
        string $organizationId,
        string $projectId,
        string $taskId,
        string $userId
    ) {
        $organization = $this->activeOrganization($request, $organizationId);
        $project = $organization->projects()->whereKey($projectId)->firstOrFail();
        $task = $project->tasks()->whereKey($taskId)->firstOrFail();

        $this->authorize('update', $project);

        $assignee = $task->assignees()
            ->where('users.id', $userId)
            ->firstOrFail();

        $task->assignees()->detach($assignee->id);

        return response()->json([
            'message' => 'Task assignee removed successfully',
        ]);
    }

    private function activeOrganization(Request $request, string $organizationId): Organization
    {
        $membership = $request->user()
            ->organizationMemberships()
            ->where('organization_id', $organizationId)
            ->where('status', 'active')
            ->firstOrFail();

        return $membership->organization;
    }

    private function isAssigned(Task $task, int|string $userId): bool
    {
        return $task->assignees()
            ->where('users.id', $userId)
            ->exists();
    }

    private function alreadyAssignedResponse()
    {
        return response()->json([
            'message' => 'User is already assigned to this task',
        ], 409);
    }
}
