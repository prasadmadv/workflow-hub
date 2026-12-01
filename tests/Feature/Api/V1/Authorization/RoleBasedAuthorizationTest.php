<?php

namespace Tests\Feature\Api\V1\Authorization;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class RoleBasedAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_manager_and_member_can_view_an_organization(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create();
        $manager = User::factory()->create();
        $member = User::factory()->create();

        $this->createMembership($organization, $owner, 'owner', 'active');
        $managerMembership = $this->createMembership($organization, $manager, 'manager', 'active');
        $memberMembership = $this->createMembership($organization, $member, 'member', 'active');

        $this->actingAs($manager);
        $this->getJson('/api/v1/organizations/'.$organization->id)
            ->assertOk()
            ->assertJsonPath('message', 'Organization retrieved successfully')
            ->assertJsonPath('data.membership.role', 'manager')
            ->assertJsonPath('data.membership.status', 'active');

        $this->actingAs($member);
        $this->getJson('/api/v1/organizations/'.$organization->id)
            ->assertOk()
            ->assertJsonPath('message', 'Organization retrieved successfully')
            ->assertJsonPath('data.membership.role', 'member')
            ->assertJsonPath('data.membership.status', 'active');

        $this->assertDatabaseHas('organization_members', [
            'id' => $managerMembership->id,
            'role' => 'manager',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('organization_members', [
            'id' => $memberMembership->id,
            'role' => 'member',
            'status' => 'active',
        ]);
    }

    public function test_manager_can_update_an_organization_while_member_is_forbidden(): void
    {
        $manager = User::factory()->create();
        $member = User::factory()->create();
        $organization = Organization::factory()->create(['name' => 'Original Organization']);

        $this->createMembership($organization, User::factory()->create(), 'owner', 'active');
        $this->createMembership($organization, $manager, 'manager', 'active');
        $this->createMembership($organization, $member, 'member', 'active');

        $this->actingAs($manager);
        $this->patchJson('/api/v1/organizations/'.$organization->id, [
            'name' => 'Updated by Manager',
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Organization updated successfully')
            ->assertJsonPath('data.name', 'Updated by Manager');

        $this->assertDatabaseHas('organizations', [
            'id' => $organization->id,
            'name' => 'Updated by Manager',
        ]);

        $this->actingAs($member);
        $this->patchJson('/api/v1/organizations/'.$organization->id, [
            'name' => 'Unauthorized Update',
        ])->assertForbidden();

        $this->assertDatabaseHas('organizations', [
            'id' => $organization->id,
            'name' => 'Updated by Manager',
        ]);
    }

    public function test_manager_can_list_organization_members_while_member_is_forbidden(): void
    {
        $owner = User::factory()->create();
        $manager = User::factory()->create();
        $member = User::factory()->create();
        $organization = Organization::factory()->create();

        $this->createMembership($organization, $owner, 'owner', 'active');
        $this->createMembership($organization, $manager, 'manager', 'active');
        $this->createMembership($organization, $member, 'member', 'active');

        $this->actingAs($manager);
        $this->getJson('/api/v1/organizations/'.$organization->id.'/members')
            ->assertOk()
            ->assertJsonPath('message', 'Organization members retrieved successfully')
            ->assertJsonCount(3, 'data');

        $this->actingAs($member);
        $this->getJson('/api/v1/organizations/'.$organization->id.'/members')
            ->assertForbidden();

        $this->assertDatabaseHas('organization_members', [
            'organization_id' => $organization->id,
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'active',
        ]);
    }

    public function test_manager_can_invite_a_member_while_member_is_forbidden(): void
    {
        $owner = User::factory()->create();
        $manager = User::factory()->create();
        $member = User::factory()->create();
        $managerInvitee = User::factory()->create();
        $memberInvitee = User::factory()->create();
        $organization = Organization::factory()->create();

        $this->createMembership($organization, $owner, 'owner', 'active');
        $this->createMembership($organization, $manager, 'manager', 'active');
        $this->createMembership($organization, $member, 'member', 'active');

        $this->actingAs($manager);
        $this->postJson('/api/v1/organizations/'.$organization->id.'/members', [
            'email' => $managerInvitee->email,
        ])
            ->assertCreated()
            ->assertJsonPath('message', 'User invitation created successfully')
            ->assertJsonPath('data.user_id', $managerInvitee->id)
            ->assertJsonPath('data.role', 'member')
            ->assertJsonPath('data.status', 'invited');

        $this->assertDatabaseHas('organization_members', [
            'organization_id' => $organization->id,
            'user_id' => $managerInvitee->id,
            'role' => 'member',
            'status' => 'invited',
            'joined_at' => null,
        ]);

        $membershipStateBeforeDeniedInvites = $this->organizationMembershipSnapshot($organization);
        $this->actingAs($member);
        $this->postJson('/api/v1/organizations/'.$organization->id.'/members', [
            'email' => $memberInvitee->email,
        ])->assertForbidden();
        $this->postJson('/api/v1/organizations/'.$organization->id.'/members', [
            'email' => 'unregistered_email@test.com',
        ])->assertForbidden();

        $this->assertDatabaseMissing('organization_members', [
            'organization_id' => $organization->id,
            'user_id' => $memberInvitee->id,
        ]);
        $this->assertSame(
            $membershipStateBeforeDeniedInvites,
            $this->organizationMembershipSnapshot($organization)
        );
    }

    public function test_manager_can_remove_an_active_member(): void
    {
        [$manager, $organization, $membership] = $this->createAuthorizationScenario(
            'manager',
            'member',
            'active'
        );

        $this->actingAs($manager);
        $this->deleteJson($this->membershipPath($organization, $membership))
            ->assertOk()
            ->assertJsonPath('message', 'Membership removed successfully');

        $this->assertDatabaseMissing('organization_members', [
            'id' => $membership->id,
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $membership->user_id,
        ]);
    }

    public function test_manager_can_suspend_an_active_member(): void
    {
        [$manager, $organization, $membership] = $this->createAuthorizationScenario(
            'manager',
            'member',
            'active'
        );

        $this->actingAs($manager);
        $this->patchJson($this->membershipPath($organization, $membership).'/suspend')
            ->assertOk()
            ->assertJsonPath('message', 'Membership suspended successfully');

        $this->assertDatabaseHas('organization_members', [
            'id' => $membership->id,
            'organization_id' => $organization->id,
            'user_id' => $membership->user_id,
            'role' => 'member',
            'status' => 'suspended',
        ]);
    }

    public function test_manager_can_reactivate_a_suspended_member(): void
    {
        [$manager, $organization, $membership] = $this->createAuthorizationScenario(
            'manager',
            'member',
            'suspended'
        );

        $this->actingAs($manager);
        $this->patchJson($this->membershipPath($organization, $membership).'/reactivate')
            ->assertOk()
            ->assertJsonPath('message', 'Membership reactivated successfully');

        $this->assertDatabaseHas('organization_members', [
            'id' => $membership->id,
            'organization_id' => $organization->id,
            'user_id' => $membership->user_id,
            'role' => 'member',
            'status' => 'active',
        ]);
    }

    public function test_manager_cannot_remove_an_owner_or_another_manager(): void
    {
        foreach (['owner', 'manager'] as $targetRole) {
            $this->assertMemberActionForbiddenForTargetRole('manager', $targetRole, 'remove');
        }
    }

    public function test_manager_cannot_suspend_an_owner_or_another_manager(): void
    {
        foreach (['owner', 'manager'] as $targetRole) {
            $this->assertMemberActionForbiddenForTargetRole('manager', $targetRole, 'suspend');
        }
    }

    public function test_manager_cannot_reactivate_an_owner_or_another_manager(): void
    {
        foreach (['owner', 'manager'] as $targetRole) {
            $this->assertMemberActionForbiddenForTargetRole('manager', $targetRole, 'reactivate');
        }
    }

    public function test_owner_cannot_remove_another_owner_or_a_manager(): void
    {
        foreach (['owner', 'manager'] as $targetRole) {
            $this->assertMemberActionForbiddenForTargetRole('owner', $targetRole, 'remove');
        }
    }

    public function test_owner_cannot_suspend_another_owner_or_a_manager(): void
    {
        foreach (['owner', 'manager'] as $targetRole) {
            $this->assertMemberActionForbiddenForTargetRole('owner', $targetRole, 'suspend');
        }
    }

    public function test_owner_cannot_reactivate_another_owner_or_a_manager(): void
    {
        foreach (['owner', 'manager'] as $targetRole) {
            $this->assertMemberActionForbiddenForTargetRole('owner', $targetRole, 'reactivate');
        }
    }

    public function test_member_cannot_remove_suspend_or_reactivate_another_member(): void
    {
        foreach (['remove', 'suspend', 'reactivate'] as $action) {
            $this->assertMemberActionForbiddenForTargetRole('member', 'member', $action);
        }
    }

    public function test_manager_and_member_cannot_transfer_ownership(): void
    {
        foreach (['manager', 'member'] as $actorRole) {
            [$actor, $organization, $targetMembership, $actorMembership] = $this->createAuthorizationScenario(
                $actorRole,
                'member',
                'active'
            );
            $membershipStateBefore = $this->organizationMembershipSnapshot($organization);

            $this->actingAs($actor);
            $this->postJson('/api/v1/organizations/'.$organization->id.'/transfer-ownership', [
                'new_owner_id' => $targetMembership->user_id,
            ])->assertForbidden();
            $this->postJson('/api/v1/organizations/'.$organization->id.'/transfer-ownership', [
                'new_owner_id' => 999999,
            ])->assertForbidden();

            $this->assertSame(
                $membershipStateBefore,
                $this->organizationMembershipSnapshot($organization)
            );
            $this->assertDatabaseHas('organization_members', [
                'id' => $actorMembership->id,
                'organization_id' => $organization->id,
                'user_id' => $actor->id,
                'role' => $actorRole,
                'status' => 'active',
            ]);
            $this->assertDatabaseHas('organization_members', [
                'id' => $targetMembership->id,
                'organization_id' => $organization->id,
                'user_id' => $targetMembership->user_id,
                'role' => 'member',
                'status' => 'active',
            ]);
        }
    }

    public function test_guest_cannot_transfer_ownership(): void
    {
        [$owner, $organization, $memberMembership] = $this->createAuthorizationScenario(
            'owner',
            'member',
            'active'
        );
        $ownerMembership = $owner->organizationMemberships()
            ->where('organization_id', $organization->id)
            ->firstOrFail();
        $membershipStateBefore = $this->organizationMembershipSnapshot($organization);

        $this->postJson('/api/v1/organizations/'.$organization->id.'/transfer-ownership', [
            'new_owner_id' => $memberMembership->user_id,
        ])->assertUnauthorized();
        $this->postJson('/api/v1/organizations/'.$organization->id.'/transfer-ownership', [
            'new_owner_id' => 999999,
        ])->assertUnauthorized();

        $this->assertSame(
            $membershipStateBefore,
            $this->organizationMembershipSnapshot($organization)
        );
        $this->assertDatabaseHas('organization_members', [
            'id' => $ownerMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('organization_members', [
            'id' => $memberMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $memberMembership->user_id,
            'role' => 'member',
            'status' => 'active',
        ]);
    }

    private function assertMemberActionForbiddenForTargetRole(
        string $actorRole,
        string $targetRole,
        string $action
    ): void {
        $targetStatus = $action === 'reactivate' ? 'suspended' : 'active';
        [$actor, $organization, $targetMembership, $actorMembership] = $this->createAuthorizationScenario(
            $actorRole,
            $targetRole,
            $targetStatus
        );
        $membershipStateBefore = $this->organizationMembershipSnapshot($organization);

        $this->actingAs($actor);
        $this->memberActionResponse($action, $organization, $targetMembership)
            ->assertForbidden();

        $this->assertSame(
            $membershipStateBefore,
            $this->organizationMembershipSnapshot($organization)
        );
        $this->assertDatabaseHas('organization_members', [
            'id' => $actorMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $actor->id,
            'role' => $actorRole,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('organization_members', [
            'id' => $targetMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $targetMembership->user_id,
            'role' => $targetRole,
            'status' => $targetStatus,
        ]);
    }

    private function createAuthorizationScenario(
        string $actorRole,
        string $targetRole,
        string $targetStatus
    ): array {
        $organization = Organization::factory()->create();
        $actor = User::factory()->create();
        $target = User::factory()->create();

        if ($actorRole !== 'owner') {
            $this->createMembership(
                $organization,
                User::factory()->create(),
                'owner',
                'active'
            );
        }

        $actorMembership = $this->createMembership(
            $organization,
            $actor,
            $actorRole,
            'active'
        );
        $targetMembership = $this->createMembership(
            $organization,
            $target,
            $targetRole,
            $targetStatus
        );

        return [$actor, $organization, $targetMembership, $actorMembership];
    }

    private function createMembership(
        Organization $organization,
        User $user,
        string $role,
        string $status
    ): OrganizationMember {
        return $organization->members()->create([
            'user_id' => $user->id,
            'role' => $role,
            'status' => $status,
            'joined_at' => $status === 'invited' ? null : now()->subDays(5),
        ]);
    }

    private function membershipPath(Organization $organization, OrganizationMember $membership): string
    {
        return '/api/v1/organizations/'.$organization->id.'/members/'.$membership->id;
    }

    private function organizationMembershipSnapshot(Organization $organization): array
    {
        return DB::table('organization_members')
            ->where('organization_id', $organization->id)
            ->orderBy('id')
            ->get()
            ->map(fn ($membership) => (array) $membership)
            ->all();
    }

    private function memberActionResponse(
        string $action,
        Organization $organization,
        OrganizationMember $membership
    ): TestResponse {
        $path = $this->membershipPath($organization, $membership);

        return match ($action) {
            'remove' => $this->deleteJson($path),
            'suspend' => $this->patchJson($path.'/suspend'),
            'reactivate' => $this->patchJson($path.'/reactivate'),
            default => throw new \InvalidArgumentException('Unknown membership action'),
        };
    }
}
