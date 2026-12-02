<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreProjectRequest;
use App\Http\Requests\Api\V1\UpdateProjectRequest;
use App\Http\Resources\Api\V1\ProjectResource;
use App\Models\Organization;
use App\Models\Project;
use Illuminate\Http\Request;

class ProjectController extends Controller
{
    public function index(Request $request, string $organizationId)
    {
        $organization = $this->activeOrganization($request, $organizationId);

        $this->authorize('view', $organization);

        $projects = $organization->projects()->paginate(15);

        return ProjectResource::collection($projects)
            ->additional([
                'message' => 'Projects retrieved successfully',
            ]);
    }

    public function store(StoreProjectRequest $request, string $organizationId)
    {
        $organization = $this->activeOrganization($request, $organizationId);

        $this->authorize('create', [Project::class, $organization]);

        $project = $organization->projects()->create($request->validated());

        return (new ProjectResource($project))
            ->additional([
                'message' => 'Project created successfully',
            ])
            ->response()
            ->setStatusCode(201);

    }

    public function show(Request $request, string $organizationId, string $projectId)
    {
        $organization = $this->activeOrganization($request, $organizationId);

        $project = $organization->projects()
            ->where('id', $projectId)
            ->firstOrFail();

        $this->authorize('view', $project);

        return (new ProjectResource($project))
            ->additional([
                'message' => 'Project retrieved successfully',
            ]);
    }


    public function update(UpdateProjectRequest $request, string $organizationId, string $projectId)
    {
        $organization = $this->activeOrganization($request, $organizationId);

        $project = $organization->projects()
            ->where('id', $projectId)
            ->firstOrfail();

        $this->authorize('update', $project);

        $project->update($request->validated());

        return (new ProjectResource($project))
            ->additional([
                'message' => 'Project updated successfully',
            ]);

    }

    public function destroy(Request $request, string $organizationId, string $projectId)
    {
        $organization = $this->activeOrganization($request, $organizationId);

        $project = $organization->projects()
                    ->where('id', $projectId)
                    ->firstOrfail();

        $this->authorize('delete', $project);

        $project->delete();

        return response()->json([
            'message' => 'Project deleted successfully'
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
