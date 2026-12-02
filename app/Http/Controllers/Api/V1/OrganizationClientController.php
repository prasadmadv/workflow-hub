<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreClientRequest;
use App\Http\Requests\Api\V1\UpdateClientRequest;
use App\Http\Resources\Api\V1\ClientResource;
use App\Models\Organization;
use App\Models\Client;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class OrganizationClientController extends Controller
{
    public function index(Request $request, string $organizationId)
    {
        $organization = $this->activeOrganization($request, $organizationId);

        $this->authorize('view', $organization);

        return response()->json([
            'message' => 'Clients retrieved successfully',
            'data' => ClientResource::collection($organization->clients()->get()),
        ]);
    }

    public function show(Request $request, string $organizationId, string $clientId)
    {
        $organization = $this->activeOrganization($request, $organizationId);
        $client = $organization->clients()->whereKey($clientId)->firstOrFail();

        $this->authorize('view', $client);

        return response()->json([
            'message' => 'Client retrieved successfully',
            'data' => new ClientResource($client),
        ]);
    }

    public function store(StoreClientRequest $request, string $organizationId)
    {
        $organization = $this->activeOrganization($request, $organizationId);

        $this->authorize('create', [Client::class, $organization]);

        $client = $organization->clients()->create($request->validated());

        return response()->json([
            'message' => 'Client created successfully',
            'data' => new ClientResource($client),
        ], 201);
    }

    public function update(UpdateClientRequest $request, string $organizationId, string $clientId)
    {
        $organization = $this->activeOrganization($request, $organizationId);
        $client = $organization->clients()->whereKey($clientId)->firstOrFail();

        $this->authorize('update', $client);

        $client->update($request->validated());

        return response()->json([
            'message' => 'Client updated successfully',
            'data' => new ClientResource($client),
        ]);
    }

    public function destroy(Request $request, string $organizationId, string $clientId)
    {
        $organization = $this->activeOrganization($request, $organizationId);
        $client = $organization->clients()->whereKey($clientId)->firstOrFail();

        $this->authorize('delete', $client);

        if ($client->projects()->withTrashed()->exists()) {
            return $this->projectReferenceConflict();
        }

        try {
            $client->delete();
        } catch (QueryException $exception) {
            if ($client->projects()->withTrashed()->exists()) {
                return $this->projectReferenceConflict();
            }

            throw $exception;
        }

        return response()->json([
            'message' => 'Client deleted successfully',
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

    private function projectReferenceConflict()
    {
        return response()->json([
            'message' => 'Client cannot be deleted while projects reference it',
        ], 409);
    }
}
