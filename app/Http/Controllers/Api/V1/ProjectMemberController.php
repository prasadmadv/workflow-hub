<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreProjectMemberRequest;
use App\Http\Resources\Api\V1\ProjectMemberResource;
use App\Models\Organization;
use App\Models\Project;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class ProjectMemberController extends Controller
{
    public function index(Request $request, string $organizationId, string $projectId)
    {
        $organization = $this->activeOrganization($request, $organizationId);
        $project = $organization->projects()->whereKey($projectId)->firstOrFail();

        $this->authorize('view', $project);

        $members = $project->members()->get(['users.id', 'users.name']);

        return response()->json([
            'message' => 'Project members retrieved successfully',
            'data' => ProjectMemberResource::collection($members),
        ]);
    }

    public function store(
        StoreProjectMemberRequest $request,
        string $organizationId,
        string $projectId
    ) {
        $organization = $this->activeOrganization($request, $organizationId);
        $project = $organization->projects()->whereKey($projectId)->firstOrFail();

        $this->authorize('update', $project);

        $userId = $request->validated('user_id');
        $activeMembership = $organization->members()
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->first();

        if ($activeMembership === null) {
            abort(404);
        }

        if ($this->isAssigned($project, $userId)) {
            return $this->alreadyAssignedResponse();
        }

        try {
            $project->members()->attach($activeMembership->user_id);
        } catch (QueryException $exception) {
            if ($this->isAssigned($project, $activeMembership->user_id)) {
                return $this->alreadyAssignedResponse();
            }

            throw $exception;
        }

        $member = $project->members()
            ->whereKey($activeMembership->user_id)
            ->firstOrFail();

        return response()->json([
            'message' => 'Project member added successfully',
            'data' => new ProjectMemberResource($member),
        ], 201);
    }

    public function destroy(
        Request $request,
        string $organizationId,
        string $projectId,
        string $userId
    ) {
        $organization = $this->activeOrganization($request, $organizationId);
        $project = $organization->projects()->whereKey($projectId)->firstOrFail();

        $this->authorize('update', $project);

        $member = $project->members()
            ->where('users.id', $userId)
            ->firstOrFail();

        $project->members()->detach($member->id);

        return response()->json([
            'message' => 'Project member removed successfully',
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

    private function isAssigned(Project $project, int|string $userId): bool
    {
        return $project->members()
            ->where('users.id', $userId)
            ->exists();
    }

    private function alreadyAssignedResponse()
    {
        return response()->json([
            'message' => 'User is already assigned to this project',
        ], 409);
    }
}
