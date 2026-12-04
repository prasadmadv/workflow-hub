<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreTaskRequest;
use App\Http\Requests\Api\V1\UpdateTaskRequest;
use App\Http\Resources\Api\V1\TaskResource;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\Request;

class TaskController extends Controller
{

    public function index(Request $request, string $organizationId, string $projectId)
    {
        $organization = $this->activeOrganization($request, $organizationId);
        $project = $organization->projects()
            ->where('id', $projectId)
            ->firstOrFail();
        $this->authorize('view', $project);

        $tasks = $project->tasks()->paginate(15);

        return TaskResource::collection($tasks)->additional([
            'message' => 'Tasks retrieved successfully'
        ]);
    }


    public function show(Request $request, string $organizationId, string $projectId, string $taskId)
    {
        $organization = $this->activeOrganization($request, $organizationId);
        $project = $organization->projects()
            ->where('id', $projectId)
            ->firstOrFail();
        $this->authorize('view', $project);

        $task = $project->tasks()->whereKey($taskId)->firstOrFail();

        return TaskResource::make($task)->additional([
            'message' => 'Task retrieved successfully'
        ]);
    }


    public function store(StoreTaskRequest $request, string $organizationId, string $projectId)
    {
        $organization = $this->activeOrganization($request, $organizationId);
        $project = $organization->projects()
            ->whereKey($projectId)
            ->firstOrFail();
        $this->authorize('update', $project);

        $task = new Task($request->validated());
        if ($task->status === 'done') {
            $task->completed_at = now();
        }
        $task->createdBy()->associate($request->user());
        $task = $project->tasks()
            ->save($task);

        $task->refresh();

        return TaskResource::make($task)->additional([
            'message' => 'Task created successfully'
        ])
        ->response()
        ->setStatusCode(201);
    }

    public function update(UpdateTaskRequest $request, string $organizationId, string $projectId, string $taskId)
    {
        // 1. Resolve active organization
        $organization = $this->activeOrganization($request, $organizationId);

        // 2. Resolve project within organization
        $project = $organization->projects()
            ->whereKey($projectId)
            ->firstOrFail();

        // 3. Resolve task within project
        $task = $project->tasks()
            ->whereKey($taskId)
            ->firstOrFail();

        // 4. Authorize update
        $this->authorize('update', $project);

        // 5. Get validated input
        $validatedData = $request->validated();

        // 6. Determine status transition
        $oldStatus = $task->status;
        $newStatus = $validatedData['status'] ?? $oldStatus;

        if ($oldStatus !== 'done' && $newStatus === 'done') {
            // Task has just been completed
            $validatedData['completed_at'] = now();
        } elseif ($oldStatus === 'done' && $newStatus !== 'done') {
            // Task has been reopened
            $validatedData['completed_at'] = null;
        }

        // 7. Update task
        $task->update($validatedData);

        // 8. Refresh persisted values
        $task->refresh();

        // 9. Return response
        return TaskResource::make($task)->additional([
            'message' => 'Task updated successfully'
        ]);
    }



    public function destroy(Request $request, string $organizationId, string $projectId, string $taskId)
    {
        $organization = $this->activeOrganization($request, $organizationId);
        $project = $organization->projects()
            ->where('id', $projectId)
            ->firstOrFail();
        $this->authorize('delete', $project);

        $task = $project->tasks()->whereKey($taskId)->firstOrFail();
        $task->delete();
        return response()->json([
            'message' => 'Task deleted successfully'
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

}
