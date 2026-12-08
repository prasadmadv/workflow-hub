<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreTaskCommentRequest;
use App\Http\Requests\Api\V1\UpdateTaskCommentRequest;
use App\Http\Resources\Api\V1\TaskCommentResource;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskComment;
use Illuminate\Http\Request;

class TaskCommentController extends Controller
{

    public function index(Request $request, string $organizationId, string $projectId, string $taskId)
    {
        $organization = $this->activeOrganization($request, $organizationId);
        $project = $organization->projects()
            ->where('id', $projectId)
            ->firstOrFail();
        $task = $project->tasks()->whereKey($taskId)->firstOrFail();

        $this->authorize('viewAny', [TaskComment::class, $task]);

        $taskComments = $task->comments()
            ->with('user:id,name')
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate(15);

        return TaskCommentResource::collection($taskComments)->additional([
            'message' => 'Task comments retrieved successfully'
        ]);
    }

    public function store(StoreTaskCommentRequest $request, string $organizationId, string $projectId, string $taskId)
    {
        $organization = $this->activeOrganization($request, $organizationId);
        $project = $organization->projects()
            ->whereKey($projectId)
            ->firstOrFail();

        $task = $project->tasks()->whereKey($taskId)->firstOrFail();

        $this->authorize('create', [TaskComment::class, $task]);


        $newTaskComment = new TaskComment($request->validated());
        $newTaskComment->user()->associate($request->user());

        $taskComment = $task->comments()->save($newTaskComment);
        $taskComment->load('user:id,name');

        return TaskCommentResource::make($taskComment)->additional([
            'message' => 'Task comment created successfully'
        ])
        ->response()
        ->setStatusCode(201);
    }

    public function update(UpdateTaskCommentRequest $request, string $organizationId, string $projectId, string $taskId, string $commentId)
    {
        $organization = $this->activeOrganization($request, $organizationId);
        $project = $organization->projects()->whereKey($projectId)->firstOrFail();
        $task = $project->tasks()->whereKey($taskId)->firstOrFail();
        $taskComment = $task->comments()->whereKey($commentId)->firstOrFail();

        $this->authorize('update', $taskComment);

        $taskComment->update($request->validated());

        $taskComment->load('user:id,name');

        return TaskCommentResource::make($taskComment)->additional([
            'message' => 'Task comment updated successfully'
        ]);
    }

    public function destroy(Request $request, string $organizationId, string $projectId, string $taskId, string $commentId)
    {
        $organization = $this->activeOrganization($request, $organizationId);
        $project = $organization->projects()->where('id', $projectId)->firstOrFail();
        $task = $project->tasks()->whereKey($taskId)->firstOrFail();
        $taskComment = $task->comments()->whereKey($commentId)->firstOrFail();

        $this->authorize('delete', $taskComment);

        $taskComment->delete();

        return response()->json([
            'message' => 'Task comment deleted successfully'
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
