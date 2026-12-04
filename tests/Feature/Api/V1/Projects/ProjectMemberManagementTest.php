<?php

namespace Tests\Feature\Api\V1\Projects;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectMemberManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_and_manager_can_add_active_organization_members(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create();
        $manager = User::factory()->create();
        $ownerTarget = User::factory()->create();
        $managerTarget = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $this->createMembership($organization, $manager, 'manager');
        $ownerTargetMembership = $this->createMembership($organization, $ownerTarget, 'member');
        $managerTargetMembership = $this->createMembership($organization, $managerTarget, 'member');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
            'name' => 'Assigned project',
        ]);

        foreach ([[$owner, $ownerTarget], [$manager, $managerTarget]] as [$actor, $target]) {
            $this->actingAs($actor);
            $this->postJson($this->membersPath($organization, $project), [
                'user_id' => $target->id,
            ])
                ->assertCreated()
                ->assertJsonPath('message', 'Project member added successfully')
                ->assertJsonPath('data.user_id', $target->id)
                ->assertJsonPath('data.name', $target->name)
                ->assertJsonStructure([
                    'data' => ['user_id', 'name', 'created_at', 'updated_at'],
                ])
                ->assertJsonMissing(['email' => $target->email]);

            $this->assertDatabaseHas('project_members', [
                'project_id' => $project->id,
                'user_id' => $target->id,
            ]);
        }

        $this->assertDatabaseHas('organization_members', [
            'id' => $ownerTargetMembership->id,
            'user_id' => $ownerTarget->id,
            'organization_id' => $organization->id,
            'role' => 'member',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('organization_members', [
            'id' => $managerTargetMembership->id,
            'user_id' => $managerTarget->id,
            'organization_id' => $organization->id,
            'role' => 'member',
            'status' => 'active',
        ]);
        $this->assertDatabaseCount('project_members', 2);
    }

    public function test_member_cannot_add_a_project_member(): void
    {
        $organization = Organization::factory()->create();
        $member = User::factory()->create();
        $target = User::factory()->create();
        $this->createMembership($organization, $member, 'member');
        $this->createMembership($organization, $target, 'member');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);

        $this->actingAs($member);
        $this->postJson($this->membersPath($organization, $project), [
            'user_id' => $target->id,
        ])->assertForbidden();

        $this->assertDatabaseMissing('project_members', [
            'project_id' => $project->id,
            'user_id' => $target->id,
        ]);
        $this->assertDatabaseHas('organization_members', [
            'organization_id' => $organization->id,
            'user_id' => $target->id,
            'status' => 'active',
        ]);
    }

    public function test_active_owner_manager_and_member_can_list_project_members_including_suspended_assignments(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create();
        $manager = User::factory()->create();
        $member = User::factory()->create();
        $activeAssignee = User::factory()->create();
        $suspendedAssignee = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $this->createMembership($organization, $manager, 'manager');
        $this->createMembership($organization, $member, 'member');
        $this->createMembership($organization, $activeAssignee, 'member');
        $this->createMembership($organization, $suspendedAssignee, 'member', 'suspended');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
            'name' => 'Project with assigned users',
        ]);
        $project->members()->attach([$activeAssignee->id, $suspendedAssignee->id]);

        foreach ([$owner, $manager, $member] as $viewer) {
            $this->actingAs($viewer);
            $this->getJson($this->membersPath($organization, $project))
                ->assertOk()
                ->assertJsonPath('message', 'Project members retrieved successfully')
                ->assertJsonCount(2, 'data')
                ->assertJsonFragment([
                    'user_id' => $activeAssignee->id,
                    'name' => $activeAssignee->name,
                ])
                ->assertJsonFragment([
                    'user_id' => $suspendedAssignee->id,
                    'name' => $suspendedAssignee->name,
                ])
                ->assertJsonStructure([
                    'data' => [[ 'user_id', 'name', 'created_at', 'updated_at' ]],
                ])
                ->assertJsonMissing(['email' => $activeAssignee->email])
                ->assertJsonMissing(['email' => $suspendedAssignee->email]);
        }

        $this->assertDatabaseHas('project_members', [
            'project_id' => $project->id,
            'user_id' => $suspendedAssignee->id,
        ]);
        $this->assertDatabaseHas('organization_members', [
            'organization_id' => $organization->id,
            'user_id' => $suspendedAssignee->id,
            'status' => 'suspended',
        ]);
    }

    public function test_add_requires_an_integer_user_id(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $this->actingAs($owner);

        $this->postJson($this->membersPath($organization, $project), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id']);
        $this->postJson($this->membersPath($organization, $project), [
            'user_id' => 'not-an-id',
        ])->assertUnprocessable()->assertJsonValidationErrors(['user_id']);

        $this->assertDatabaseCount('project_members', 0);
    }

    public function test_invited_suspended_non_member_and_cross_organization_users_cannot_be_added(): void
    {
        $organization = Organization::factory()->create();
        $otherOrganization = Organization::factory()->create();
        $owner = User::factory()->create();
        $invitedUser = User::factory()->create();
        $suspendedUser = User::factory()->create();
        $unaffiliatedUser = User::factory()->create();
        $crossOrganizationUser = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $invitedMembership = $this->createMembership($organization, $invitedUser, 'member', 'invited');
        $suspendedMembership = $this->createMembership($organization, $suspendedUser, 'member', 'suspended');
        $crossOrganizationMembership = $this->createMembership(
            $otherOrganization,
            $crossOrganizationUser,
            'member'
        );
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $this->actingAs($owner);

        foreach ([$invitedUser, $suspendedUser, $unaffiliatedUser, $crossOrganizationUser] as $target) {
            $this->postJson($this->membersPath($organization, $project), [
                'user_id' => $target->id,
            ])->assertNotFound();

            $this->assertDatabaseMissing('project_members', [
                'project_id' => $project->id,
                'user_id' => $target->id,
            ]);
        }

        $this->assertDatabaseHas('organization_members', [
            'id' => $invitedMembership->id,
            'status' => 'invited',
            'joined_at' => null,
        ]);
        $this->assertDatabaseHas('organization_members', [
            'id' => $suspendedMembership->id,
            'status' => 'suspended',
        ]);
        $this->assertDatabaseHas('organization_members', [
            'id' => $crossOrganizationMembership->id,
            'organization_id' => $otherOrganization->id,
            'user_id' => $crossOrganizationUser->id,
            'status' => 'active',
        ]);
        $this->assertDatabaseCount('project_members', 0);
    }

    public function test_duplicate_project_assignment_returns_conflict_without_creating_a_duplicate(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create();
        $target = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $this->createMembership($organization, $target, 'member');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $project->members()->attach($target->id);

        $this->actingAs($owner);
        $this->postJson($this->membersPath($organization, $project), [
            'user_id' => $target->id,
        ])
            ->assertStatus(409)
            ->assertJsonPath('message', 'User is already assigned to this project');

        $this->assertDatabaseCount('project_members', 1);
        $this->assertDatabaseHas('project_members', [
            'project_id' => $project->id,
            'user_id' => $target->id,
        ]);
    }

    public function test_owner_and_manager_can_remove_assignments_without_removing_users_or_organization_memberships(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create();
        $manager = User::factory()->create();
        $activeTarget = User::factory()->create();
        $suspendedTarget = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $this->createMembership($organization, $manager, 'manager');
        $activeTargetMembership = $this->createMembership($organization, $activeTarget, 'member');
        $suspendedTargetMembership = $this->createMembership(
            $organization,
            $suspendedTarget,
            'member',
            'suspended'
        );
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $project->members()->attach([$activeTarget->id, $suspendedTarget->id]);

        foreach ([[$owner, $activeTarget], [$manager, $suspendedTarget]] as [$actor, $target]) {
            $this->actingAs($actor);
            $this->deleteJson($this->memberPath($organization, $project, $target))
                ->assertOk()
                ->assertJsonPath('message', 'Project member removed successfully');

            $this->assertDatabaseMissing('project_members', [
                'project_id' => $project->id,
                'user_id' => $target->id,
            ]);
            $this->assertDatabaseHas('users', [
                'id' => $target->id,
            ]);
        }

        $this->assertDatabaseHas('organization_members', [
            'id' => $activeTargetMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $activeTarget->id,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('organization_members', [
            'id' => $suspendedTargetMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $suspendedTarget->id,
            'status' => 'suspended',
        ]);
        $this->assertDatabaseCount('project_members', 0);
    }

    public function test_member_cannot_remove_a_project_assignment(): void
    {
        $organization = Organization::factory()->create();
        $member = User::factory()->create();
        $target = User::factory()->create();
        $this->createMembership($organization, $member, 'member');
        $targetMembership = $this->createMembership($organization, $target, 'member');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $project->members()->attach($target->id);

        $this->actingAs($member);
        $this->deleteJson($this->memberPath($organization, $project, $target))
            ->assertForbidden();

        $this->assertDatabaseHas('project_members', [
            'project_id' => $project->id,
            'user_id' => $target->id,
        ]);
        $this->assertDatabaseHas('organization_members', [
            'id' => $targetMembership->id,
            'organization_id' => $organization->id,
            'user_id' => $target->id,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('users', ['id' => $target->id]);
    }

    public function test_cross_organization_project_ids_return_not_found_without_changing_assignments(): void
    {
        $organization = Organization::factory()->create();
        $otherOrganization = Organization::factory()->create();
        $owner = User::factory()->create();
        $target = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $this->createMembership($organization, $target, 'member');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $otherOrganization->id,
        ]);
        $project->members()->attach($target->id);
        $this->actingAs($owner);

        $this->getJson($this->membersPath($organization, $project))->assertNotFound();
        $this->postJson($this->membersPath($organization, $project), [
            'user_id' => $target->id,
        ])->assertNotFound();
        $this->deleteJson($this->memberPath($organization, $project, $target))
            ->assertNotFound();

        $this->assertDatabaseHas('project_members', [
            'project_id' => $project->id,
            'user_id' => $target->id,
        ]);
    }

    public function test_guests_receive_unauthorized_for_project_member_endpoints(): void
    {
        $organization = Organization::factory()->create();
        $target = User::factory()->create();
        $this->createMembership($organization, $target, 'member');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $project->members()->attach($target->id);

        $this->getJson($this->membersPath($organization, $project))->assertUnauthorized();
        $this->postJson($this->membersPath($organization, $project), [
            'user_id' => $target->id,
        ])->assertUnauthorized();
        $this->deleteJson($this->memberPath($organization, $project, $target))
            ->assertUnauthorized();

        $this->assertDatabaseHas('project_members', [
            'project_id' => $project->id,
            'user_id' => $target->id,
        ]);
        $this->assertDatabaseHas('organization_members', [
            'organization_id' => $organization->id,
            'user_id' => $target->id,
            'status' => 'active',
        ]);
    }

    public function test_requesters_without_active_organization_membership_receive_not_found(): void
    {
        $organization = Organization::factory()->create();
        $activeTarget = User::factory()->create();
        $this->createMembership($organization, $activeTarget, 'member');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $project->members()->attach($activeTarget->id);

        foreach (['invited', 'suspended', 'none'] as $status) {
            $requester = User::factory()->create();
            if ($status !== 'none') {
                $this->createMembership($organization, $requester, 'member', $status);
            }

            $this->actingAs($requester);
            $this->getJson($this->membersPath($organization, $project))->assertNotFound();
            $this->postJson($this->membersPath($organization, $project), [
                'user_id' => $activeTarget->id,
            ])->assertNotFound();
            $this->deleteJson($this->memberPath($organization, $project, $activeTarget))
                ->assertNotFound();
        }

        $this->assertDatabaseHas('project_members', [
            'project_id' => $project->id,
            'user_id' => $activeTarget->id,
        ]);
        $this->assertDatabaseHas('organization_members', [
            'organization_id' => $organization->id,
            'user_id' => $activeTarget->id,
            'status' => 'active',
        ]);
    }

    private function createMembership(
        Organization $organization,
        User $user,
        string $role,
        string $status = 'active'
    ): OrganizationMember {
        return $organization->members()->create([
            'user_id' => $user->id,
            'role' => $role,
            'status' => $status,
            'joined_at' => $status === 'invited' ? null : now()->subDays(5),
        ]);
    }

    private function membersPath(Organization $organization, Project $project): string
    {
        return '/api/v1/organizations/'.$organization->id.'/projects/'.$project->id.'/members';
    }

    private function memberPath(Organization $organization, Project $project, User $user): string
    {
        return $this->membersPath($organization, $project).'/'.$user->id;
    }
}
