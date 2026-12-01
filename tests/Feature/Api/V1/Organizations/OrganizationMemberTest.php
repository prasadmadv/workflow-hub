<?php

namespace Tests\Feature\Api\V1\Organizations;

use App\Models\User;
use App\Models\Organization;
use App\Models\OrganizationMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;


class OrganizationMemberTest extends TestCase
{
    use RefreshDatabase;
# List members
    public function test_active_owner_can_list_organization_members(): void
    {
        $user = User::factory()->create();
        $organization = Organization::factory()->create();
        $ownerMembership = $organization->members()->create([
            'user_id' => $user->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()
        ]);

        $member = User::factory()->create();
        $memberMembership = $organization->members()->create([
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => now()
        ]);

        $this->actingAs($user);
        $response = $this->getJson('/api/v1/organizations/'.$organization->id.'/members')
        ->assertOk()
        ->assertJsonPath('message', 'Organization members retrieved successfully')
        ->assertJsonCount(2, 'data');

        $response->assertJsonFragment([
            'id' => $ownerMembership->id,
            'user_id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => 'owner',
            'status' => 'active',
        ]);

        $response->assertJsonFragment([
            'id' => $memberMembership->id,
            'user_id' => $member->id,
            'name' => $member->name,
            'email' => $member->email,
            'role' => 'member',
            'status' => 'active',
        ]);
    }

    public function test_active_manager_can_list_organization_members(): void
    {
        $user = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $user->id,
            'role' => 'manager',
            'status' => 'active',
            'joined_at' => now()
        ]);

        $this->actingAs($user);
        $this->getJson('/api/v1/organizations/'.$organization->id.'/members')
        ->assertOk()
        ->assertJsonPath('message', 'Organization members retrieved successfully')
        ->assertJsonCount(1, 'data');

    }

    public function test_suspended_owner_cannot_list_organization_members(): void
    {
        $user = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $user->id,
            'role' => 'owner',
            'status' => 'suspended',
            'joined_at' => now()
        ]);

        $this->actingAs($user);
        $this->getJson('/api/v1/organizations/'.$organization->id.'/members')
        ->assertNotFound();

    }

    public function test_unrelated_user_cannot_list_organization_members(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()
        ]);

        $unrelatedUser = User::factory()->create();
        $this->actingAs($unrelatedUser);
        $this->getJson('/api/v1/organizations/'.$organization->id.'/members')
        ->assertNotFound();
    }

    public function test_guest_cannot_list_organization_members(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()
        ]);

        $this->getJson('/api/v1/organizations/'.$organization->id.'/members')
        ->assertUnauthorized();
    }

    public function test_owner_can_list_invited_and_suspended_organization_members(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()
        ]);

        $invitedMember = User::factory()->create();
        $organization->members()->create([
            'user_id' => $invitedMember->id,
            'role' => 'member',
            'status' => 'invited'
        ]);

        $suspendedMember = User::factory()->create();
        $organization->members()->create([
            'user_id' => $suspendedMember->id,
            'role' => 'member',
            'status' => 'suspended',
            'joined_at' => now()
        ]);

        $this->actingAs($owner);
        $this->getJson('/api/v1/organizations/'.$organization->id.'/members')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonFragment([
            'user_id' => $invitedMember->id,
            'status' => 'invited',
            'joined_at' => null
        ])
        ->assertJsonFragment([
            'user_id' => $suspendedMember->id,
            'status' => 'suspended'
        ])
        ->assertJsonFragment([
            'user_id' => $owner->id,
            'status' => 'active'
        ]);
    }

# Invite member

    public function test_active_owner_can_invite_existing_registered_user(): void
    {
        $owner = User::factory()->create();
        $invitedMember = User::factory()->create();

        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()
        ]);

        $this->actingAs($owner);
        $this->postJson('/api/v1/organizations/'.$organization->id.'/members',[
            'email' => $invitedMember->email
        ])->assertCreated()
        ->assertJsonPath('message', 'User invitation created successfully')
        ->assertJsonFragment([
            'user_id' => $invitedMember->id,
            'email' => $invitedMember->email,
            'role' => 'member',
            'status' => 'invited',
        ]);

        $this->assertDatabaseHas('organization_members', [
            'user_id' => $invitedMember->id,
            'organization_id' => $organization->id,
            'role' => 'member',
            'status' => 'invited',
            'joined_at' => null
        ]);

    }

    public function test_active_manager_can_invite_existing_registered_user(): void
    {
        $manager = User::factory()->create();
        $invitedMember = User::factory()->create();

        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $manager->id,
            'role' => 'manager',
            'status' => 'active',
            'joined_at' => now()
        ]);

        $this->actingAs($manager);
        $this->postJson('/api/v1/organizations/'.$organization->id.'/members',[
            'email' => $invitedMember->email
        ])
            ->assertCreated()
            ->assertJsonPath('message', 'User invitation created successfully')
            ->assertJsonPath('data.user_id', $invitedMember->id)
            ->assertJsonPath('data.role', 'member')
            ->assertJsonPath('data.status', 'invited');

        $this->assertDatabaseHas('organization_members', [
            'organization_id' => $organization->id,
            'user_id' => $invitedMember->id,
            'role' => 'member',
            'status' => 'invited',
            'joined_at' => null,
        ]);

        $this->postJson('/api/v1/organizations/'.$organization->id.'/members', [
            'email' => 'unregistered_email@test.com',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseCount('organization_members', 2);
    }

    public function test_suspended_owner_cannot_invite_existing_registered_user(): void
    {
        $suspenderOwner = User::factory()->create();
        $invitedMember = User::factory()->create();

        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $suspenderOwner->id,
            'role' => 'owner',
            'status' => 'suspended',
            'joined_at' => now()
        ]);

        $this->actingAs($suspenderOwner);
        $this->postJson('/api/v1/organizations/'.$organization->id.'/members',[
            'email' => $invitedMember->email
        ])->assertNotFound();

        $this->assertDatabaseMissing('organization_members', [
            'user_id' => $invitedMember->id,
            'organization_id' => $organization->id,
        ]);

    }


    public function test_active_owner_cannot_invite_themselves(): void
    {
        $owner = User::factory()->create();

        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()
        ]);

        $this->actingAs($owner);
        $response = $this->postJson('/api/v1/organizations/'.$organization->id.'/members',[
            'email' => $owner->email
        ])->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseMissing('organization_members', [
            'user_id' => $owner->id,
            'organization_id' => $organization->id,
            'role' => 'member'
        ]);

    }

    public function test_active_owner_cannot_invite_existing_organization_members(): void
    {
        $owner = User::factory()->create();
        $activeMember = User::factory()->create();
        $invitedMember = User::factory()->create();
        $suspendedMember = User::factory()->create();

        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()
        ]);

        $organization->members()->create([
            'user_id' => $activeMember->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => now()
        ]);

        $organization->members()->create([
            'user_id' => $invitedMember->id,
            'role' => 'member',
            'status' => 'invited',
            'joined_at' => null
        ]);

        $organization->members()->create([
            'user_id' => $suspendedMember->id,
            'role' => 'member',
            'status' => 'suspended',
            'joined_at' => now()
        ]);

        $this->actingAs($owner);


        $this->postJson('/api/v1/organizations/'.$organization->id.'/members',[
            'email' => $activeMember->email
        ])->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

        $this->postJson('/api/v1/organizations/'.$organization->id.'/members',[
            'email' => $invitedMember->email
        ])->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

        $this->postJson('/api/v1/organizations/'.$organization->id.'/members',[
            'email' => $suspendedMember->email
        ])->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseHas('organization_members', [
            'user_id' => $activeMember->id,
            'organization_id' => $organization->id,
            'role' => 'member',
            'status' => 'active'
        ]);

        $this->assertDatabaseHas('organization_members', [
            'user_id' => $invitedMember->id,
            'organization_id' => $organization->id,
            'role' => 'member',
            'status' => 'invited',
            'joined_at' => null
        ]);

        $this->assertDatabaseHas('organization_members', [
            'user_id' => $suspendedMember->id,
            'organization_id' => $organization->id,
            'role' => 'member',
            'status' => 'suspended'
        ]);

        $this->assertDatabaseCount('organization_members', 4);

    }

    public function test_active_owner_cannot_invite_unregistered_user(): void
    {
        $owner = User::factory()->create();

        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()
        ]);

        $this->actingAs($owner);
        $this->postJson('/api/v1/organizations/'.$organization->id.'/members',[
            'email' => 'unregistered_email@test.com'
        ])->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseCount('organization_members', 1);

    }

    public function test_guest_cannot_invite_user(): void
    {
        $owner = User::factory()->create();
        $registeredInvitee = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()
        ]);

        $this->postJson('/api/v1/organizations/'.$organization->id.'/members',[
            'email' => $registeredInvitee->email
        ])->assertUnauthorized();

        $this->postJson('/api/v1/organizations/'.$organization->id.'/members',[
            'email' => 'unregistered_email@test.com'
        ])->assertUnauthorized();

        $this->assertDatabaseCount('organization_members', 1);

    }

# Cancel Membership

    public function test_active_owner_can_cancel_a_pending_invitation(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()
        ]);

        $invitedMember = User::factory()->create();
        $invitedMembership = $organization->members()->create([
            'user_id' => $invitedMember->id,
            'role' => 'member',
            'status' => 'invited',
            'joined_at' => null
        ]);

        $this->actingAs($owner);
        $this->deleteJson('/api/v1/organizations/'.$organization->id.'/members/'.$invitedMembership->id)
            ->assertOk()
            ->assertJsonPath('message', 'Invitation cancelled successfully');

        $this->assertDatabaseCount('organization_members', 1)
            ->assertDatabaseMissing('organization_members', [
                'id' => $invitedMembership->id,
                'user_id' => $invitedMember->id,
                'organization_id' => $organization->id,
            ]);

        $this->assertDatabaseHas('users', [
            'id' => $invitedMember->id,
        ]);
    }

    public function test_active_manager_can_remove_an_active_member(): void
    {
        $manager = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $manager->id,
            'role' => 'manager',
            'status' => 'active',
            'joined_at' => now()
        ]);

        $member = User::factory()->create();
        $membership = $organization->members()->create([
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => now()
        ]);

        $this->actingAs($manager);
        $this->deleteJson('/api/v1/organizations/'.$organization->id.'/members/'.$membership->id)
            ->assertOk()
            ->assertJsonPath('message', 'Membership removed successfully');

        $this->assertDatabaseMissing('organization_members', [
            'id' => $membership->id,
            'user_id' => $member->id,
            'organization_id' => $organization->id,
        ]);

        $this->assertDatabaseHas('users', [
            'id' => $member->id,
        ]);
    }

    public function test_suspended_owner_cannot_cancel_a_pending_invitation(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'suspended',
            'joined_at' => now()
        ]);

        $invitedMember = User::factory()->create();
        $invitedMembership = $organization->members()->create([
            'user_id' => $invitedMember->id,
            'role' => 'member',
            'status' => 'invited',
            'joined_at' => null
        ]);

        $this->actingAs($owner);
        $this->deleteJson('/api/v1/organizations/'.$organization->id.'/members/'.$invitedMembership->id)
            ->assertNotFound();

        $this->assertDatabaseCount('organization_members', 2)
            ->assertDatabaseHas('organization_members', [
                'id' => $invitedMembership->id,
                'user_id' => $invitedMember->id,
                'organization_id' => $organization->id,
            ]);

        $this->assertDatabaseHas('users', [
            'id' => $invitedMember->id,
        ]);
    }

    public function test_unrelated_user_cannot_cancel_a_pending_invitation(): void
    {
        $organization = Organization::factory()->create();

        $invitedMember = User::factory()->create();
        $invitedMembership = $organization->members()->create([
            'user_id' => $invitedMember->id,
            'role' => 'member',
            'status' => 'invited',
            'joined_at' => null
        ]);

        $unrelatedOrganization = Organization::factory()->create();
        $unrelatedUser = User::factory()->create();
        $unrelatedOrganizationOwnership = $unrelatedOrganization->members()->create([
            'user_id' => $unrelatedUser->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()
        ]);

        $this->actingAs($unrelatedUser);
        $this->deleteJson('/api/v1/organizations/'.$organization->id.'/members/'.$invitedMembership->id)
            ->assertNotFound();

        $this->assertDatabaseCount('organization_members', 2)
            ->assertDatabaseHas('organization_members', [
                'id' => $invitedMembership->id,
                'user_id' => $invitedMember->id,
                'organization_id' => $organization->id,
            ]);

        $this->assertDatabaseHas('users', [
            'id' => $invitedMember->id,
        ]);
    }

    public function test_guest_cannot_remove_an_active_membership(): void
    {
        $organization = Organization::factory()->create();
        $member = User::factory()->create();
        $membership = $organization->members()->create([
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => now()
        ]);

        $this->deleteJson('/api/v1/organizations/'.$organization->id.'/members/'.$membership->id)
            ->assertUnauthorized();

        $this->assertDatabaseCount('organization_members', 1)
            ->assertDatabaseHas('organization_members', [
                'id' => $membership->id,
                'user_id' => $member->id,
                'organization_id' => $organization->id,
                'status' => 'active',
            ]);

        $this->assertDatabaseHas('users', [
            'id' => $member->id,
        ]);
    }

    public function test_active_owner_can_remove_an_active_member_without_deleting_the_user_account(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()
        ]);

        $member = User::factory()->create();
        $membership = $organization->members()->create([
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => now()
        ]);

        $this->actingAs($owner);
        $this->deleteJson('/api/v1/organizations/'.$organization->id.'/members/'.$membership->id)
            ->assertOk()
            ->assertJsonPath('message', 'Membership removed successfully');

        $this->assertDatabaseMissing('organization_members', [
            'id' => $membership->id,
        ]);

        $this->assertDatabaseHas('users', [
            'id' => $member->id,
        ]);
    }

    public function test_active_owner_can_remove_a_suspended_member(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()
        ]);

        $member = User::factory()->create();
        $membership = $organization->members()->create([
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'suspended',
            'joined_at' => now()
        ]);

        $this->actingAs($owner);
        $this->deleteJson('/api/v1/organizations/'.$organization->id.'/members/'.$membership->id)
            ->assertOk()
            ->assertJsonPath('message', 'Membership removed successfully');

        $this->assertDatabaseMissing('organization_members', [
            'id' => $membership->id,
        ]);
    }

    public function test_owner_cannot_remove_their_own_membership(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $joinedAt = now()->subDays(10);
        $ownerMembership = $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => $joinedAt,
        ]);

        $this->actingAs($owner);
        $this->deleteJson('/api/v1/organizations/'.$organization->id.'/members/'.$ownerMembership->id)
            ->assertForbidden();

        $this->assertDatabaseHas('organization_members', [
            'id' => $ownerMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => $joinedAt,
        ]);
    }

    public function test_active_owner_cannot_remove_another_owner(): void
    {
        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();
        $organization = Organization::factory()->create();

        $ownerJoinedAt = now()->subDays(10);
        $ownerMembership = $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => $ownerJoinedAt,
        ]);
        $otherOwnerJoinedAt = now()->subDays(5);
        $otherOwnerMembership = $organization->members()->create([
            'user_id' => $otherOwner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => $otherOwnerJoinedAt,
        ]);

        $this->actingAs($owner);
        $this->deleteJson('/api/v1/organizations/'.$organization->id.'/members/'.$otherOwnerMembership->id)
            ->assertForbidden();

        $this->assertDatabaseHas('organization_members', [
            'id' => $otherOwnerMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $otherOwner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => $otherOwnerJoinedAt,
        ]);
        $this->assertDatabaseHas('organization_members', [
            'id' => $ownerMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => $ownerJoinedAt,
        ]);
    }

    public function test_owner_cannot_remove_membership_belonging_to_another_organization(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()
        ]);

        $otherOrganization = Organization::factory()->create();
        $otherOrganizationMember = User::factory()->create();
        $otherOrganizationMembershipJoinedAt = now();
        $otherOrganizationMembership = $otherOrganization->members()->create([
            'user_id' => $otherOrganizationMember->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => $otherOrganizationMembershipJoinedAt
        ]);

        $this->actingAs($owner);
        $this->deleteJson('/api/v1/organizations/'.$organization->id.'/members/'.$otherOrganizationMembership->id)
            ->assertNotFound();

        $this->assertDatabaseCount('organization_members', 2)
            ->assertDatabaseHas('organization_members', [
                'id' => $otherOrganizationMembership->id,
                'user_id' => $otherOrganizationMember->id,
                'organization_id' => $otherOrganization->id,
                'status' => 'active',
                'joined_at' => $otherOrganizationMembershipJoinedAt,
            ]);
    }

    public function test_owner_cannot_remove_a_non_existent_membership(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $ownerMembership = $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()
        ]);
        $this->actingAs($owner);
        $fakeMembershipId = 999999;
        $this->deleteJson('/api/v1/organizations/'.$organization->id.'/members/'.$fakeMembershipId)
            ->assertNotFound();

        $this->assertDatabaseHas('organization_members', [
            'id' => $ownerMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
        ]);
    }

# Suspend Membership

    public function test_active_owner_can_suspend_an_active_member_without_changing_role_or_joined_at(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()->subDays(20),
        ]);

        $member = User::factory()->create();
        $joinedAt = now()->subDays(8);
        $membership = $organization->members()->create([
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => $joinedAt,
        ]);

        $this->actingAs($owner);
        $this->patchJson('/api/v1/organizations/'.$organization->id.'/members/'.$membership->id.'/suspend')
            ->assertOk()
            ->assertJsonPath('message', 'Membership suspended successfully');

        $this->assertDatabaseHas('organization_members', [
            'id' => $membership->id,
            'organization_id' => $organization->id,
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'suspended',
            'joined_at' => $joinedAt,
        ]);
    }

    public function test_active_owner_cannot_suspend_their_own_membership(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $joinedAt = now()->subDays(10);
        $ownerMembership = $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => $joinedAt,
        ]);

        $this->actingAs($owner);
        $this->patchJson('/api/v1/organizations/'.$organization->id.'/members/'.$ownerMembership->id.'/suspend')
            ->assertForbidden();

        $this->assertDatabaseHas('organization_members', [
            'id' => $ownerMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => $joinedAt,
        ]);
    }

    public function test_active_manager_can_suspend_a_member(): void
    {
        $manager = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $manager->id,
            'role' => 'manager',
            'status' => 'active',
            'joined_at' => now()->subDays(12),
        ]);

        $member = User::factory()->create();
        $joinedAt = now()->subDays(4);
        $membership = $organization->members()->create([
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => $joinedAt,
        ]);

        $this->actingAs($manager);
        $this->patchJson('/api/v1/organizations/'.$organization->id.'/members/'.$membership->id.'/suspend')
            ->assertOk()
            ->assertJsonPath('message', 'Membership suspended successfully');

        $this->assertDatabaseHas('organization_members', [
            'id' => $membership->id,
            'organization_id' => $organization->id,
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'suspended',
            'joined_at' => $joinedAt,
        ]);
    }

    public function test_active_member_cannot_suspend_another_member(): void
    {
        $member = User::factory()->create();
        $targetMember = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => now()->subDays(12),
        ]);

        $joinedAt = now()->subDays(4);
        $targetMembership = $organization->members()->create([
            'user_id' => $targetMember->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => $joinedAt,
        ]);

        $this->actingAs($member);
        $this->patchJson('/api/v1/organizations/'.$organization->id.'/members/'.$targetMembership->id.'/suspend')
            ->assertForbidden();

        $this->assertDatabaseHas('organization_members', [
            'id' => $targetMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $targetMember->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => $joinedAt,
        ]);
    }

    public function test_guest_cannot_suspend_a_member(): void
    {
        $member = User::factory()->create();
        $organization = Organization::factory()->create();
        $joinedAt = now()->subDays(4);
        $membership = $organization->members()->create([
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => $joinedAt,
        ]);

        $this->patchJson('/api/v1/organizations/'.$organization->id.'/members/'.$membership->id.'/suspend')
            ->assertUnauthorized();

        $this->assertDatabaseHas('organization_members', [
            'id' => $membership->id,
            'organization_id' => $organization->id,
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => $joinedAt,
        ]);
    }

    public function test_owner_cannot_suspend_membership_belonging_to_another_organization(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()->subDays(20),
        ]);

        $otherOrganization = Organization::factory()->create();
        $member = User::factory()->create();
        $joinedAt = now()->subDays(4);
        $membership = $otherOrganization->members()->create([
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => $joinedAt,
        ]);

        $this->actingAs($owner);
        $this->patchJson('/api/v1/organizations/'.$organization->id.'/members/'.$membership->id.'/suspend')
            ->assertNotFound();

        $this->assertDatabaseHas('organization_members', [
            'id' => $membership->id,
            'organization_id' => $otherOrganization->id,
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => $joinedAt,
        ]);
    }

    public function test_owner_cannot_suspend_an_already_suspended_membership(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()->subDays(20),
        ]);

        $member = User::factory()->create();
        $joinedAt = now()->subDays(4);
        $membership = $organization->members()->create([
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'suspended',
            'joined_at' => $joinedAt,
        ]);

        $this->actingAs($owner);
        $this->patchJson('/api/v1/organizations/'.$organization->id.'/members/'.$membership->id.'/suspend')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['membership'])
            ->assertJsonPath('errors.membership.0', 'Only active memberships can be suspended.');

        $this->assertDatabaseHas('organization_members', [
            'id' => $membership->id,
            'organization_id' => $organization->id,
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'suspended',
            'joined_at' => $joinedAt,
        ]);
    }

    public function test_owner_cannot_suspend_an_invited_membership(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()->subDays(20),
        ]);

        $member = User::factory()->create();
        $membership = $organization->members()->create([
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'invited',
            'joined_at' => null,
        ]);

        $this->actingAs($owner);
        $this->patchJson('/api/v1/organizations/'.$organization->id.'/members/'.$membership->id.'/suspend')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['membership'])
            ->assertJsonPath('errors.membership.0', 'Only active memberships can be suspended.');

        $this->assertDatabaseHas('organization_members', [
            'id' => $membership->id,
            'organization_id' => $organization->id,
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'invited',
            'joined_at' => null,
        ]);
    }

    public function test_active_owner_cannot_suspend_another_owner(): void
    {
        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();
        $organization = Organization::factory()->create();

        $ownerJoinedAt = now()->subDays(20);
        $ownerMembership = $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => $ownerJoinedAt,
        ]);
        $otherOwnerJoinedAt = now()->subDays(10);
        $otherOwnerMembership = $organization->members()->create([
            'user_id' => $otherOwner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => $otherOwnerJoinedAt,
        ]);

        $this->actingAs($owner);
        $this->patchJson('/api/v1/organizations/'.$organization->id.'/members/'.$otherOwnerMembership->id.'/suspend')
            ->assertForbidden();

        $this->assertDatabaseHas('organization_members', [
            'id' => $otherOwnerMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $otherOwner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => $otherOwnerJoinedAt,
        ]);
        $this->assertDatabaseHas('organization_members', [
            'id' => $ownerMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => $ownerJoinedAt,
        ]);
    }

    public function test_owner_cannot_suspend_a_nonexistent_membership(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $ownerJoinedAt = now()->subDays(20);
        $ownerMembership = $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => $ownerJoinedAt,
        ]);

        $this->actingAs($owner);
        $this->patchJson('/api/v1/organizations/'.$organization->id.'/members/999999/suspend')
            ->assertNotFound();

        $this->assertDatabaseHas('organization_members', [
            'id' => $ownerMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => $ownerJoinedAt,
        ]);
    }

# Reactivate Membership

    public function test_active_owner_can_reactivate_a_suspended_member_without_changing_role_or_joined_at(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()->subDays(20),
        ]);

        $member = User::factory()->create();
        $joinedAt = now()->subDays(8);
        $membership = $organization->members()->create([
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'suspended',
            'joined_at' => $joinedAt,
        ]);

        $this->actingAs($owner);
        $this->patchJson('/api/v1/organizations/'.$organization->id.'/members/'.$membership->id.'/reactivate')
            ->assertOk()
            ->assertJsonPath('message', 'Membership reactivated successfully');

        $this->assertDatabaseHas('organization_members', [
            'id' => $membership->id,
            'organization_id' => $organization->id,
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => $joinedAt,
        ]);
    }

    public function test_active_owner_cannot_reactivate_their_own_membership(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $joinedAt = now()->subDays(10);
        $ownerMembership = $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => $joinedAt,
        ]);

        $this->actingAs($owner);
        $this->patchJson('/api/v1/organizations/'.$organization->id.'/members/'.$ownerMembership->id.'/reactivate')
            ->assertForbidden();

        $this->assertDatabaseHas('organization_members', [
            'id' => $ownerMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => $joinedAt,
        ]);
    }

    public function test_active_manager_can_reactivate_a_suspended_member(): void
    {
        $manager = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $manager->id,
            'role' => 'manager',
            'status' => 'active',
            'joined_at' => now()->subDays(12),
        ]);

        $member = User::factory()->create();
        $joinedAt = now()->subDays(4);
        $membership = $organization->members()->create([
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'suspended',
            'joined_at' => $joinedAt,
        ]);

        $this->actingAs($manager);
        $this->patchJson('/api/v1/organizations/'.$organization->id.'/members/'.$membership->id.'/reactivate')
            ->assertOk()
            ->assertJsonPath('message', 'Membership reactivated successfully');

        $this->assertDatabaseHas('organization_members', [
            'id' => $membership->id,
            'organization_id' => $organization->id,
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => $joinedAt,
        ]);
    }

    public function test_active_member_cannot_reactivate_another_member(): void
    {
        $member = User::factory()->create();
        $targetMember = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => now()->subDays(12),
        ]);

        $joinedAt = now()->subDays(4);
        $targetMembership = $organization->members()->create([
            'user_id' => $targetMember->id,
            'role' => 'member',
            'status' => 'suspended',
            'joined_at' => $joinedAt,
        ]);

        $this->actingAs($member);
        $this->patchJson('/api/v1/organizations/'.$organization->id.'/members/'.$targetMembership->id.'/reactivate')
            ->assertForbidden();

        $this->assertDatabaseHas('organization_members', [
            'id' => $targetMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $targetMember->id,
            'role' => 'member',
            'status' => 'suspended',
            'joined_at' => $joinedAt,
        ]);
    }

    public function test_guest_cannot_reactivate_a_member(): void
    {
        $member = User::factory()->create();
        $organization = Organization::factory()->create();
        $joinedAt = now()->subDays(4);
        $membership = $organization->members()->create([
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'suspended',
            'joined_at' => $joinedAt,
        ]);

        $this->patchJson('/api/v1/organizations/'.$organization->id.'/members/'.$membership->id.'/reactivate')
            ->assertUnauthorized();

        $this->assertDatabaseHas('organization_members', [
            'id' => $membership->id,
            'organization_id' => $organization->id,
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'suspended',
            'joined_at' => $joinedAt,
        ]);
    }

    public function test_owner_cannot_reactivate_membership_belonging_to_another_organization(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()->subDays(20),
        ]);

        $otherOrganization = Organization::factory()->create();
        $member = User::factory()->create();
        $joinedAt = now()->subDays(4);
        $membership = $otherOrganization->members()->create([
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'suspended',
            'joined_at' => $joinedAt,
        ]);

        $this->actingAs($owner);
        $this->patchJson('/api/v1/organizations/'.$organization->id.'/members/'.$membership->id.'/reactivate')
            ->assertNotFound();

        $this->assertDatabaseHas('organization_members', [
            'id' => $membership->id,
            'organization_id' => $otherOrganization->id,
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'suspended',
            'joined_at' => $joinedAt,
        ]);
    }

    public function test_owner_cannot_reactivate_an_already_active_membership(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()->subDays(20),
        ]);

        $member = User::factory()->create();
        $joinedAt = now()->subDays(4);
        $membership = $organization->members()->create([
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => $joinedAt,
        ]);

        $this->actingAs($owner);
        $this->patchJson('/api/v1/organizations/'.$organization->id.'/members/'.$membership->id.'/reactivate')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['membership'])
            ->assertJsonPath('errors.membership.0', 'Only suspended memberships can be reactivated.');

        $this->assertDatabaseHas('organization_members', [
            'id' => $membership->id,
            'organization_id' => $organization->id,
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => $joinedAt,
        ]);
    }

    public function test_owner_cannot_reactivate_an_invited_membership(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()->subDays(20),
        ]);

        $member = User::factory()->create();
        $membership = $organization->members()->create([
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'invited',
            'joined_at' => null,
        ]);

        $this->actingAs($owner);
        $this->patchJson('/api/v1/organizations/'.$organization->id.'/members/'.$membership->id.'/reactivate')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['membership'])
            ->assertJsonPath('errors.membership.0', 'Only suspended memberships can be reactivated.');

        $this->assertDatabaseHas('organization_members', [
            'id' => $membership->id,
            'organization_id' => $organization->id,
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'invited',
            'joined_at' => null,
        ]);
    }

    public function test_active_owner_cannot_reactivate_another_suspended_owner(): void
    {
        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();
        $organization = Organization::factory()->create();

        $ownerJoinedAt = now()->subDays(20);
        $ownerMembership = $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => $ownerJoinedAt,
        ]);
        $otherOwnerJoinedAt = now()->subDays(10);
        $otherOwnerMembership = $organization->members()->create([
            'user_id' => $otherOwner->id,
            'role' => 'owner',
            'status' => 'suspended',
            'joined_at' => $otherOwnerJoinedAt,
        ]);

        $this->actingAs($owner);
        $this->patchJson('/api/v1/organizations/'.$organization->id.'/members/'.$otherOwnerMembership->id.'/reactivate')
            ->assertForbidden();

        $this->assertDatabaseHas('organization_members', [
            'id' => $otherOwnerMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $otherOwner->id,
            'role' => 'owner',
            'status' => 'suspended',
            'joined_at' => $otherOwnerJoinedAt,
        ]);
        $this->assertDatabaseHas('organization_members', [
            'id' => $ownerMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => $ownerJoinedAt,
        ]);
    }

    public function test_owner_cannot_reactivate_a_nonexistent_membership(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $ownerJoinedAt = now()->subDays(20);
        $ownerMembership = $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => $ownerJoinedAt,
        ]);

        $this->actingAs($owner);
        $this->patchJson('/api/v1/organizations/'.$organization->id.'/members/999999/reactivate')
            ->assertNotFound();

        $this->assertDatabaseHas('organization_members', [
            'id' => $ownerMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => $ownerJoinedAt,
        ]);
    }

# Transfer Ownership

    public function test_active_owner_can_transfer_ownership_to_an_active_member(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $organization = Organization::factory()->create();

        $ownerJoinedAt = now()->subDays(20);
        $ownerMembership = $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => $ownerJoinedAt,
        ]);
        $memberJoinedAt = now()->subDays(10);
        $memberMembership = $organization->members()->create([
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => $memberJoinedAt,
        ]);

        $this->actingAs($owner);
        $this->postJson('/api/v1/organizations/'.$organization->id.'/transfer-ownership', [
            'new_owner_id' => $member->id,
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Organization ownership transferred successfully')
            ->assertJsonPath('data.previous_owner.id', $owner->id)
            ->assertJsonPath('data.previous_owner.role', 'manager')
            ->assertJsonPath('data.previous_owner.status', 'active')
            ->assertJsonPath('data.new_owner.id', $member->id)
            ->assertJsonPath('data.new_owner.role', 'owner')
            ->assertJsonPath('data.new_owner.status', 'active');

        $this->assertDatabaseHas('organization_members', [
            'id' => $ownerMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $owner->id,
            'role' => 'manager',
            'status' => 'active',
            'joined_at' => $ownerJoinedAt,
        ]);
        $this->assertDatabaseHas('organization_members', [
            'id' => $memberMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $member->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => $memberJoinedAt,
        ]);
    }

    public function test_active_owner_cannot_transfer_ownership_to_an_invited_member(): void
    {
        $owner = User::factory()->create();
        $invitee = User::factory()->create();
        $organization = Organization::factory()->create();

        $ownerMembership = $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()->subDays(20),
        ]);
        $invitation = $organization->members()->create([
            'user_id' => $invitee->id,
            'role' => 'member',
            'status' => 'invited',
            'joined_at' => null,
        ]);

        $this->actingAs($owner);
        $this->postJson('/api/v1/organizations/'.$organization->id.'/transfer-ownership', [
            'new_owner_id' => $invitee->id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['new_owner_id'])
            ->assertJsonPath('errors.new_owner_id.0', 'Only active members can become owner');

        $this->assertDatabaseHas('organization_members', [
            'id' => $ownerMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('organization_members', [
            'id' => $invitation->id,
            'organization_id' => $organization->id,
            'user_id' => $invitee->id,
            'role' => 'member',
            'status' => 'invited',
            'joined_at' => null,
        ]);
    }

    public function test_active_owner_cannot_transfer_ownership_to_a_suspended_member(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $organization = Organization::factory()->create();

        $ownerMembership = $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()->subDays(20),
        ]);
        $memberJoinedAt = now()->subDays(10);
        $suspendedMembership = $organization->members()->create([
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'suspended',
            'joined_at' => $memberJoinedAt,
        ]);

        $this->actingAs($owner);
        $this->postJson('/api/v1/organizations/'.$organization->id.'/transfer-ownership', [
            'new_owner_id' => $member->id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['new_owner_id'])
            ->assertJsonPath('errors.new_owner_id.0', 'Only active members can become owner');

        $this->assertDatabaseHas('organization_members', [
            'id' => $ownerMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('organization_members', [
            'id' => $suspendedMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'suspended',
            'joined_at' => $memberJoinedAt,
        ]);
    }

    public function test_active_owner_cannot_transfer_ownership_to_a_user_from_another_organization(): void
    {
        $owner = User::factory()->create();
        $otherMember = User::factory()->create();
        $organization = Organization::factory()->create();
        $otherOrganization = Organization::factory()->create();

        $ownerMembership = $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()->subDays(20),
        ]);
        $otherMembership = $otherOrganization->members()->create([
            'user_id' => $otherMember->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => now()->subDays(10),
        ]);

        $this->actingAs($owner);
        $this->postJson('/api/v1/organizations/'.$organization->id.'/transfer-ownership', [
            'new_owner_id' => $otherMember->id,
        ])->assertNotFound();

        $this->assertDatabaseHas('organization_members', [
            'id' => $ownerMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
        ]);
        $this->assertDatabaseMissing('organization_members', [
            'organization_id' => $organization->id,
            'user_id' => $otherMember->id,
        ]);
        $this->assertDatabaseHas('organization_members', [
            'id' => $otherMembership->id,
            'organization_id' => $otherOrganization->id,
            'user_id' => $otherMember->id,
            'role' => 'member',
            'status' => 'active',
        ]);
    }

    public function test_active_owner_receives_validation_error_for_nonexistent_transfer_user_id(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $ownerMembership = $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()->subDays(20),
        ]);

        $this->actingAs($owner);
        $this->postJson('/api/v1/organizations/'.$organization->id.'/transfer-ownership', [
            'new_owner_id' => 999999,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['new_owner_id']);

        $this->assertDatabaseCount('organization_members', 1);
        $this->assertDatabaseHas('organization_members', [
            'id' => $ownerMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
        ]);
    }

    public function test_active_owner_cannot_transfer_ownership_to_themselves(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $ownerJoinedAt = now()->subDays(20);
        $ownerMembership = $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => $ownerJoinedAt,
        ]);

        $this->actingAs($owner);
        $this->postJson('/api/v1/organizations/'.$organization->id.'/transfer-ownership', [
            'new_owner_id' => $owner->id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['new_owner_id'])
            ->assertJsonPath('errors.new_owner_id.0', 'You are already the owner of this organization');

        $this->assertDatabaseHas('organization_members', [
            'id' => $ownerMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => $ownerJoinedAt,
        ]);
    }

    public function test_active_manager_cannot_transfer_ownership(): void
    {
        $owner = User::factory()->create();
        $manager = User::factory()->create();
        $member = User::factory()->create();
        $organization = Organization::factory()->create();

        $ownerMembership = $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()->subDays(20),
        ]);
        $managerMembership = $organization->members()->create([
            'user_id' => $manager->id,
            'role' => 'manager',
            'status' => 'active',
            'joined_at' => now()->subDays(15),
        ]);
        $memberMembership = $organization->members()->create([
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => now()->subDays(10),
        ]);

        $this->actingAs($manager);
        $this->postJson('/api/v1/organizations/'.$organization->id.'/transfer-ownership', [
            'new_owner_id' => $member->id,
        ])->assertForbidden();

        $this->assertDatabaseHas('organization_members', [
            'id' => $ownerMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('organization_members', [
            'id' => $managerMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $manager->id,
            'role' => 'manager',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('organization_members', [
            'id' => $memberMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'active',
        ]);
    }

# My Invitations

    public function test_user_can_retrieve_their_pending_invitations(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()
        ]);

        $invitedMember = User::factory()->create();

        $this->actingAs($owner);
        $inviteResponse = $this->postJson(
            '/api/v1/organizations/'.$organization->id.'/members',
            [
            'email' => $invitedMember->email
            ])->assertCreated();

        $invitationId = $inviteResponse->json('data.id');

        $this->actingAs($invitedMember);
        $response = $this->getJson('/api/v1/my/invitations')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('message', 'Pending invitations retrieved successfully')
        ->assertJsonPath('data.0.id', $invitationId)
        ->assertJsonFragment([
            'organization_id' => $organization->id,
            'organization_name' => $organization->name,
            'role' => 'member',
            'status' => 'invited',
        ])
        ->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'invited_at',
                ],
            ],
        ]);

        $this->assertDatabaseHas('organization_members', [
            'organization_id' => $organization->id,
            'user_id' => $invitedMember->id,
            'role' => 'member',
            'status' => 'invited',
        ]);
        $this->assertNotFalse(
            strtotime($response->json('data.0.invited_at'))
        );

    }

    public function test_user_can_retrieve_only_their_own_pending_invitations(): void
    {
        $organizationA = Organization::factory()->create();
        $ownerA = User::factory()->create();
        $organizationA->members()->create([
            'user_id' => $ownerA->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()
        ]);

        $organizationB = Organization::factory()->create();
        $ownerB = User::factory()->create();
        $organizationB->members()->create([
            'user_id' => $ownerB->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now()
        ]);

        $invitedMemberForOrganizationA = User::factory()->create();
        $this->actingAs($ownerA);
        $inviteResponseForOrganizationA = $this->postJson(
            '/api/v1/organizations/'.$organizationA->id.'/members',
            [
            'email' => $invitedMemberForOrganizationA->email
            ]
        )->assertCreated();

        $invitedMemberForOrganizationB = User::factory()->create();
        $this->actingAs($ownerB);
        $inviteResponseForOrganizationB = $this->postJson(
            '/api/v1/organizations/'.$organizationB->id.'/members',
            [
            'email' => $invitedMemberForOrganizationB->email
            ]
        )->assertCreated();


        $invitationIdForOrganizationA = $inviteResponseForOrganizationA->json('data.id');
        $invitationIdForOrganizationB = $inviteResponseForOrganizationB->json('data.id');

        $this->actingAs($invitedMemberForOrganizationA);
        $response = $this->getJson('/api/v1/my/invitations')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('message', 'Pending invitations retrieved successfully')
        ->assertJsonPath('data.0.id', $invitationIdForOrganizationA)
        ->assertJsonFragment([
            'organization_id' => $organizationA->id,
            'organization_name' => $organizationA->name,
            'role' => 'member',
            'status' => 'invited',
        ])
        ->assertJsonMissing([
            'organization_id' => $organizationB->id,
        ])
        ->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'invited_at',
                ],
            ],
        ]);

        $this->assertDatabaseHas('organization_members', [
            'organization_id' => $organizationA->id,
            'user_id' => $invitedMemberForOrganizationA->id,
            'role' => 'member',
            'status' => 'invited',
        ]);
        $this->assertDatabaseHas('organization_members', [
            'id' => $invitationIdForOrganizationA,
            'user_id' => $invitedMemberForOrganizationA->id
        ]);
        $this->assertNotFalse(
            strtotime($response->json('data.0.invited_at'))
        );
        $this->assertDatabaseHas('organization_members', [
            'organization_id' => $organizationB->id,
            'user_id' => $invitedMemberForOrganizationB->id,
            'role' => 'member',
            'status' => 'invited',
        ]);

    }

    public function test_user_retrieves_only_pending_invitations(): void
    {
        $invitedMember = User::factory()->create();

        $organizationA = Organization::factory()->create();
        $organizationB = Organization::factory()->create();
        $organizationC = Organization::factory()->create();

        $invitationFromOrgA = $organizationA->members()->create([
            'user_id' => $invitedMember->id, 'role' => 'member', 'status' => 'invited', 'joined_at' => null
        ]);

        $activeMembership = $organizationB->members()->create([
            'user_id' => $invitedMember->id, 'role' => 'member', 'status' => 'active', 'joined_at' => now()
        ]);

        $suspendedMembership = $organizationC->members()->create([
            'user_id' => $invitedMember->id, 'role' => 'member', 'status' => 'suspended', 'joined_at' => now()
        ]);

        $this->actingAs($invitedMember);
        $response = $this->getJson('/api/v1/my/invitations')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('message', 'Pending invitations retrieved successfully')
        ->assertJsonFragment([
            'id' => $invitationFromOrgA->id,
            'organization_id' => $organizationA->id,
            'organization_name' => $organizationA->name,
            'role' => 'member',
            'status' => 'invited'
        ])
        ->assertJsonMissing([
            'id' => $activeMembership->id,
        ])
        ->assertJsonMissing([
            'id' => $suspendedMembership->id,
        ]);

        $this->assertDatabaseHas('organization_members', [
            'id' => $invitationFromOrgA->id,
            'user_id' => $invitedMember->id,
            'organization_id' => $organizationA->id,
            'role' => 'member',
            'status' => 'invited'

        ]);


    }

    public function test_user_with_no_pending_invitations_receives_empty_data(): void
    {
        $user = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $user->id, 'role' => 'member', 'status' => 'active', 'joined_at' => now()
        ]);

        $this->actingAs($user);
        $response = $this->getJson('/api/v1/my/invitations')
        ->assertOk()
        ->assertJsonPath('message', 'Pending invitations retrieved successfully')
        ->assertJsonCount(0, 'data');

        $this->assertDatabaseHas('organization_members', [
            'user_id' => $user->id,
            'organization_id' => $organization->id,
            'status' => 'active',
        ]);
    }

    public function test_guest_cannot_retrieve_invitations(): void
    {
        $response = $this->getJson('/api/v1/my/invitations')
        ->assertUnauthorized();
    }

# Accept Invitation
    public function test_user_can_accept_their_own_pending_invitation(): void
    {
        $user = User::factory()->create();
        $organization = Organization::factory()->create();

        $membership = OrganizationMember::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role' => 'member',
            'status' => 'invited',
            'joined_at' => null,
        ]);

        $this->actingAs($user);

        $response = $this->postJson(
            "/api/v1/my/invitations/{$membership->id}/accept"
        );

        $response->assertOk()
            ->assertJsonPath('message', 'Invitation accepted successfully')
            ->assertJsonPath('data.id', $membership->id)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.role', 'member')
            ->assertJsonStructure([
                'data' => [
                    'joined_at',
                    'invited_at',
                ],
            ]);

        $this->assertDatabaseHas('organization_members', [
            'id' => $membership->id,
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->assertNotNull(
            $membership->fresh()->joined_at
        );
    }

    public function test_user_cannot_accept_another_users_invitation(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $organization = Organization::factory()->create();

        $membership = OrganizationMember::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $userB->id,
            'role' => 'member',
            'status' => 'invited',
            'joined_at' => null,
        ]);

        $this->actingAs($userA);

        $response = $this->postJson(
            "/api/v1/my/invitations/{$membership->id}/accept"
        );

        $response->assertNotFound();

        $this->assertDatabaseHas('organization_members', [
            'id' => $membership->id,
            'user_id' => $userB->id,
            'status' => 'invited',
            'joined_at' => null,
        ]);
    }

    public function test_guest_cannot_accept_an_invitation(): void
    {
        $user = User::factory()->create();
        $organization = Organization::factory()->create();

        $membership = OrganizationMember::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role' => 'member',
            'status' => 'invited',
            'joined_at' => null,
        ]);

        $response = $this->postJson(
            "/api/v1/my/invitations/{$membership->id}/accept"
        );

        $response->assertUnauthorized();

        $this->assertDatabaseHas('organization_members', [
            'id' => $membership->id,
            'user_id' => $user->id,
            'status' => 'invited',
            'joined_at' => null,
        ]);
    }

    public function test_user_cannot_accept_an_already_accepted_invitation(): void
    {
        $user = User::factory()->create();
        $organization = Organization::factory()->create();

        $joinedAt = now()->subDays(2);

        $membership = OrganizationMember::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => $joinedAt,
        ]);

        $this->actingAs($user);

        $response = $this->postJson(
            "/api/v1/my/invitations/{$membership->id}/accept"
        );

        $response->assertNotFound();

        $this->assertDatabaseHas('organization_members', [
            'id' => $membership->id,
            'user_id' => $user->id,
            'status' => 'active',
            'joined_at' => $joinedAt,
        ]);
    }

    public function test_user_cannot_accept_a_suspended_membership(): void
    {
        $user = User::factory()->create();
        $organization = Organization::factory()->create();

        $joinedAt = now()->subDays(5);

        $membership = OrganizationMember::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role' => 'member',
            'status' => 'suspended',
            'joined_at' => $joinedAt,
        ]);

        $this->actingAs($user);

        $response = $this->postJson(
            "/api/v1/my/invitations/{$membership->id}/accept"
        );

        $response->assertNotFound();

        $this->assertDatabaseHas('organization_members', [
            'id' => $membership->id,
            'user_id' => $user->id,
            'status' => 'suspended',
            'joined_at' => $joinedAt,
        ]);
    }

    public function test_user_cannot_accept_a_nonexistent_invitation(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $response = $this->postJson(
            '/api/v1/my/invitations/999999/accept'
        );

        $response->assertNotFound();

        $this->assertDatabaseCount('organization_members', 0);
    }

    public function test_user_can_accept_one_invitation_without_affecting_other_memberships(): void
    {
        $user = User::factory()->create();

        $organizationA = Organization::factory()->create();
        $organizationB = Organization::factory()->create();

        $existingJoinedAt = now()->subDays(10);

        $existingMembership = OrganizationMember::factory()->create([
            'organization_id' => $organizationA->id,
            'user_id' => $user->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => $existingJoinedAt,
        ]);

        $invitation = OrganizationMember::factory()->create([
            'organization_id' => $organizationB->id,
            'user_id' => $user->id,
            'role' => 'member',
            'status' => 'invited',
            'joined_at' => null,
        ]);

        $this->actingAs($user);

        $response = $this->postJson(
            "/api/v1/my/invitations/{$invitation->id}/accept"
        );

        $response->assertOk()
            ->assertJsonPath('data.id', $invitation->id)
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('organization_members', [
            'id' => $invitation->id,
            'organization_id' => $organizationB->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('organization_members', [
            'id' => $existingMembership->id,
            'organization_id' => $organizationA->id,
            'user_id' => $user->id,
            'status' => 'active',
            'joined_at' => $existingJoinedAt,
        ]);
    }

    public function test_accepting_invitation_preserves_original_membership_details(): void
    {
        $user = User::factory()->create();
        $organization = Organization::factory()->create();

        $membership = OrganizationMember::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role' => 'member',
            'status' => 'invited',
            'joined_at' => null,
        ]);

        $originalCreatedAt = $membership->created_at;

        $this->actingAs($user);

        $response = $this->postJson(
            "/api/v1/my/invitations/{$membership->id}/accept"
        );

        $response->assertOk();

        $updatedMembership = $membership->fresh();

        $this->assertSame($membership->id, $updatedMembership->id);
        $this->assertSame($organization->id, $updatedMembership->organization_id);
        $this->assertSame($user->id, $updatedMembership->user_id);
        $this->assertSame('member', $updatedMembership->role);
        $this->assertSame('active', $updatedMembership->status);

        $this->assertEquals(
            $originalCreatedAt,
            $updatedMembership->created_at
        );

        $this->assertNotNull($updatedMembership->joined_at);
    }


# Decline Invitation

    public function test_user_can_decline_their_own_pending_invitation_without_affecting_other_memberships(): void
    {
        $user = User::factory()->create();
        $invitedOrganization = Organization::factory()->create();
        $otherOrganization = Organization::factory()->create();

        $invitation = OrganizationMember::factory()->create([
            'organization_id' => $invitedOrganization->id,
            'user_id' => $user->id,
            'role' => 'member',
            'status' => 'invited',
            'joined_at' => null,
        ]);

        $otherJoinedAt = now()->subDays(10);
        $otherMembership = OrganizationMember::factory()->create([
            'organization_id' => $otherOrganization->id,
            'user_id' => $user->id,
            'role' => 'manager',
            'status' => 'active',
            'joined_at' => $otherJoinedAt,
        ]);

        $this->actingAs($user);

        $this->deleteJson("/api/v1/my/invitations/{$invitation->id}/decline")
            ->assertOk()
            ->assertJsonPath('message', 'Invitation declined successfully');

        $this->assertDatabaseMissing('organization_members', [
            'id' => $invitation->id,
        ]);

        $this->assertDatabaseHas('organization_members', [
            'id' => $otherMembership->id,
            'organization_id' => $otherOrganization->id,
            'user_id' => $user->id,
            'role' => 'manager',
            'status' => 'active',
            'joined_at' => $otherJoinedAt,
        ]);
    }

    public function test_user_cannot_decline_another_users_pending_invitation(): void
    {
        $user = User::factory()->create();
        $invitee = User::factory()->create();
        $organization = Organization::factory()->create();

        $invitation = OrganizationMember::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $invitee->id,
            'role' => 'member',
            'status' => 'invited',
            'joined_at' => null,
        ]);

        $this->actingAs($user);

        $this->deleteJson("/api/v1/my/invitations/{$invitation->id}/decline")
            ->assertNotFound();

        $this->assertDatabaseHas('organization_members', [
            'id' => $invitation->id,
            'organization_id' => $organization->id,
            'user_id' => $invitee->id,
            'role' => 'member',
            'status' => 'invited',
            'joined_at' => null,
        ]);
    }

    public function test_user_cannot_decline_an_active_or_suspended_membership(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        foreach (['active', 'suspended'] as $status) {
            $organization = Organization::factory()->create();
            $joinedAt = now()->subDays($status === 'active' ? 2 : 5);
            $membership = OrganizationMember::factory()->create([
                'organization_id' => $organization->id,
                'user_id' => $user->id,
                'role' => 'member',
                'status' => $status,
                'joined_at' => $joinedAt,
            ]);

            $this->deleteJson("/api/v1/my/invitations/{$membership->id}/decline")
                ->assertNotFound();

            $this->assertDatabaseHas('organization_members', [
                'id' => $membership->id,
                'organization_id' => $organization->id,
                'user_id' => $user->id,
                'role' => 'member',
                'status' => $status,
                'joined_at' => $joinedAt,
            ]);
        }
    }

    public function test_user_cannot_decline_a_nonexistent_invitation(): void
    {
        $user = User::factory()->create();
        $organization = Organization::factory()->create();
        $joinedAt = now()->subDays(7);
        $unrelatedMembership = OrganizationMember::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => $joinedAt,
        ]);

        $this->actingAs($user);

        $this->deleteJson('/api/v1/my/invitations/999999/decline')
            ->assertNotFound();

        $this->assertDatabaseHas('organization_members', [
            'id' => $unrelatedMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => $joinedAt,
        ]);
    }

    public function test_guest_cannot_decline_a_pending_invitation(): void
    {
        $user = User::factory()->create();
        $organization = Organization::factory()->create();
        $invitation = OrganizationMember::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role' => 'member',
            'status' => 'invited',
            'joined_at' => null,
        ]);

        $this->deleteJson("/api/v1/my/invitations/{$invitation->id}/decline")
            ->assertUnauthorized();

        $this->assertDatabaseHas('organization_members', [
            'id' => $invitation->id,
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role' => 'member',
            'status' => 'invited',
            'joined_at' => null,
        ]);
    }

# END

}
