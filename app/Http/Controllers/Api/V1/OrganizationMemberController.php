<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\User;
use App\Models\Organization;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreOrganizationMemberRequest;
use App\Http\Resources\Api\V1\OrganizationMemberResource;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class OrganizationMemberController extends Controller
{
    public function index(Request $request, string $organizationId)
    {
        $userMembership = $request->user()
            ->organizationMemberships()
            ->where('status', 'active')
            ->where('organization_id', $organizationId)
            ->firstOrFail();

        $this->authorize('viewMembers', $userMembership->organization);

        $organizationMemberships = $userMembership->organization->members()
            ->with(['user:id,name,email'])
            ->get();

        return response()->json([
            'message' => 'Organization members retrieved successfully',
            'data' => OrganizationMemberResource::collection($organizationMemberships)
        ]);
    }

    public function store(StoreOrganizationMemberRequest $request, string $organizationId)
    {
        // 1. Verify that the authenticated user is an active owner
        $userMembership = $request->user()
            ->organizationMemberships()
            ->where('organization_id', $organizationId)
            ->where('status', 'active')
            ->firstOrFail();

        $this->authorize('inviteMembers', $userMembership->organization);

        // 2. Retrieve the organization through the membership relationship
        $organization = $userMembership->organization;

        // 3. Validate user existence only after invitation authorization
        Validator::make(
            ['email' => $request->validated('email')],
            ['email' => ['exists:users,email']]
        )->validate();

        // 4. Find the existing registered user
        $invitedUser = User::where('email', $request->validated('email'))
            ->firstOrFail();

        // 5. Prevent self-invitation
        if ($invitedUser->id === $request->user()->id) {
            throw ValidationException::withMessages([
                'email' => 'You cannot invite yourself',
            ]);
        }

        // 6. Prevent duplicate memberships
        $membershipExists = $organization->members()
            ->where('user_id', $invitedUser->id)
            ->exists();

        if ($membershipExists) {
            throw ValidationException::withMessages([
                'email' => 'This user already has a membership in this organization',
            ]);
        }

        // 7. Create the invitation
        $invitedMembership = $organization->members()->create([
            'user_id' => $invitedUser->id,
            'role' => 'member',
            'status' => 'invited',
            'joined_at' => null,
        ]);

        // 8. Return the newly created invitation
        return response()->json([
            'message' => 'User invitation created successfully',
            'data' => new OrganizationMemberResource(
                    $invitedMembership->load('user:id,name,email')
                ),
        ], 201);
    }

    public function destroy(Request $request, string $organizationId, string $membershipId)
    {
        return DB::transaction(function () use ($request, $organizationId, $membershipId) {

            // Lock organization row
            $organization = Organization::query()
                ->whereKey($organizationId)
                ->lockForUpdate()
                ->firstOrFail();

            // Verify requester is an active owner
            $request->user()->organizationMemberships()
                ->where('organization_id', $organization->id)
                ->where('status', 'active')
                ->firstOrFail();

            // Find membership within this organization
            $membershipToDelete = $organization->members()
                ->where('id', $membershipId)
                ->firstOrFail();

            $this->authorize('remove', $membershipToDelete);

            // Prevent self-removal
            if ((string) $membershipToDelete->user_id === (string) $request->user()->id) {
                throw ValidationException::withMessages([
                    'membership' => 'You cannot remove your own membership',
                ]);
            }

            // Protect the last active owner
            if (
                $membershipToDelete->role === 'owner' &&
                $membershipToDelete->status === 'active'
            ) {
                $activeOwnersCount = $organization->members()
                    ->where('status', 'active')
                    ->where('role', 'owner')
                    ->count();

                if ($activeOwnersCount === 1) {
                    throw ValidationException::withMessages([
                        'membership' => 'You cannot remove the last active owner of an organization.',
                    ]);
                }
            }

            $isInvitation = $membershipToDelete->status === 'invited';

            $membershipToDelete->delete();

            return response()->json([
                'message' => $isInvitation
                    ? 'Invitation cancelled successfully'
                    : 'Membership removed successfully',
            ]);
        });
    }

    public function suspend(Request $request, string $organizationId, string $membershipId)
    {
        return DB::transaction(function () use ($request, $organizationId, $membershipId) {

            // Lock organization row
            $organization = Organization::query()
                ->whereKey($organizationId)
                ->lockForUpdate()
                ->firstOrFail();

            // Verify requester is an active owner
            $request->user()->organizationMemberships()
                ->where('organization_id', $organization->id)
                ->where('status', 'active')
                ->firstOrFail();

            // Find membership within this organization
            $membershipToSuspend = $organization->members()
                ->where('id', $membershipId)
                ->firstOrFail();

            $this->authorize('suspend', $membershipToSuspend);

            // Prevent self-suspension
            if ((string) $membershipToSuspend->user_id === (string) $request->user()->id) {
                throw ValidationException::withMessages([
                    'membership' => 'You cannot suspend your own membership',
                ]);
            }

            // Only active memberships can be suspended
            if ($membershipToSuspend->status !== 'active') {
                throw ValidationException::withMessages([
                    'membership' => 'Only active memberships can be suspended.',
                ]);
            }

            // Protect the last active owner
            if (
                $membershipToSuspend->role === 'owner' &&
                $membershipToSuspend->status === 'active'
            ) {
                $activeOwnersCount = $organization->members()
                    ->where('status', 'active')
                    ->where('role', 'owner')
                    ->count();

                if ($activeOwnersCount === 1) {
                    throw ValidationException::withMessages([
                        'membership' => 'You cannot suspend the last active owner of an organization.',
                    ]);
                }
            }

            $membershipToSuspend->status = 'suspended';
            $membershipToSuspend->save();

            return response()->json([
                'message' => 'Membership suspended successfully',
            ]);
        });
    }

    public function reactivate(Request $request, string $organizationId, string $membershipId)
    {
        return DB::transaction(function () use ($request, $organizationId, $membershipId) {

            // Lock organization row
            $organization = Organization::query()
                ->whereKey($organizationId)
                ->lockForUpdate()
                ->firstOrFail();

            // Verify requester is an active owner
            $request->user()->organizationMemberships()
                ->where('organization_id', $organization->id)
                ->where('status', 'active')
                ->firstOrFail();

            // Find membership within this organization
            $membershipToReactivate = $organization->members()
                ->where('id', $membershipId)
                ->firstOrFail();

            $this->authorize('reactivate', $membershipToReactivate);

            // Prevent self-reactivation
            if ((string) $membershipToReactivate->user_id === (string) $request->user()->id) {
                throw ValidationException::withMessages([
                    'membership' => 'You cannot reactivate your own membership',
                ]);
            }

            // Only suspended memberships can be reactivated
            if ($membershipToReactivate->status !== 'suspended') {
                throw ValidationException::withMessages([
                    'membership' => 'Only suspended memberships can be reactivated.',
                ]);
            }

            $membershipToReactivate->status = 'active';
            $membershipToReactivate->save();

            return response()->json([
                'message' => 'Membership reactivated successfully',
            ]);
        });
    }

    public function transfer(Request $request, string $organizationId)
    {
        $validated = $request->validate([
            'new_owner_id' => ['required', 'integer'],
        ]);

        $newOwnerId = $validated['new_owner_id'];
        $user = $request->user();

        return DB::transaction(function () use ($user, $organizationId, $newOwnerId) {

            // Lock organization row
            $organization = Organization::query()
                ->whereKey($organizationId)
                ->lockForUpdate()
                ->firstOrFail();

            $requesterMembership = $user->organizationMemberships()
                ->where('organization_id', $organization->id)
                ->where('status', 'active')
                ->firstOrFail();

            $this->authorize('transferOwnership', $organization);

            Validator::make(
                ['new_owner_id' => $newOwnerId],
                ['new_owner_id' => ['exists:users,id']]
            )->validate();

            // Find recipient membership within this organization
            $recipientMembership = $organization->members()
                ->where('user_id', $newOwnerId)
                ->lockForUpdate()
                ->firstOrFail();

            // Prevent transferring ownership to yourself
            if ((int) $recipientMembership->user_id === (int) $requesterMembership->user_id) {
                throw ValidationException::withMessages([
                    'new_owner_id' => 'You are already the owner of this organization',
                ]);
            }

            // Only active members can become owner
            if ($recipientMembership->status !== 'active') {
                throw ValidationException::withMessages([
                    'new_owner_id' => 'Only active members can become owner',
                ]);
            }

            // Transfer ownership
            $requesterMembership->role = 'manager';
            $requesterMembership->save();

            $recipientMembership->role = 'owner';
            $recipientMembership->save();

            return response()->json([
                'message' => 'Organization ownership transferred successfully',
                'data' => [
                    'previous_owner' => [
                        'id' => $requesterMembership->user_id,
                        'role' => $requesterMembership->role,
                        'status' => $requesterMembership->status,
                    ],
                    'new_owner' => [
                        'id' => $recipientMembership->user_id,
                        'role' => $recipientMembership->role,
                        'status' => $recipientMembership->status,
                    ],
                ],
            ]);
        });
    }

}
