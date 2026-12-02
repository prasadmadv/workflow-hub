<?php

namespace Tests\Feature\Api\V1\Projects;

use App\Models\Client;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_an_internal_project_and_organization_id_comes_from_route(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $otherOrganization = Organization::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $this->actingAs($owner);

        $this->postJson($this->projectsPath($organization), [
            'organization_id' => $otherOrganization->id,
            'name' => 'Internal platform',
            'description' => 'Operations work',
            'type' => 'internal',
            'status' => 'planning',
            'start_date' => '2026-02-01',
            'due_date' => '2026-03-01',
        ])
            ->assertCreated()
            ->assertJsonPath('message', 'Project created successfully')
            ->assertJsonPath('data.organization_id', $organization->id)
            ->assertJsonPath('data.client_id', null)
            ->assertJsonPath('data.name', 'Internal platform')
            ->assertJsonPath('data.description', 'Operations work')
            ->assertJsonPath('data.type', 'internal')
            ->assertJsonPath('data.status', 'planning')
            ->assertJsonPath('data.start_date', '2026-02-01')
            ->assertJsonPath('data.due_date', '2026-03-01')
            ->assertJsonStructure([
                'data' => ['id', 'created_at', 'updated_at'],
            ]);

        $this->assertDatabaseHas('projects', [
            'organization_id' => $organization->id,
            'client_id' => null,
            'name' => 'Internal platform',
            'type' => 'internal',
            'status' => 'planning',
            'start_date' => '2026-02-01 00:00:00',
            'due_date' => '2026-03-01 00:00:00',
        ]);
        $this->assertDatabaseMissing('projects', [
            'organization_id' => $otherOrganization->id,
            'name' => 'Internal platform',
        ]);
    }

    public function test_manager_can_create_a_project(): void
    {
        $manager = User::factory()->create();
        $organization = Organization::factory()->create();
        $this->createMembership($organization, $manager, 'manager');
        $this->actingAs($manager);

        $this->postJson($this->projectsPath($organization), [
            'name' => 'Manager project',
            'type' => 'internal',
            'status' => 'planning',
        ])
            ->assertCreated()
            ->assertJsonPath('message', 'Project created successfully')
            ->assertJsonPath('data.organization_id', $organization->id)
            ->assertJsonPath('data.name', 'Manager project')
            ->assertJsonPath('data.type', 'internal')
            ->assertJsonPath('data.status', 'planning');

        $this->assertDatabaseHas('projects', [
            'organization_id' => $organization->id,
            'name' => 'Manager project',
            'type' => 'internal',
            'status' => 'planning',
        ]);
    }

    public function test_owner_can_create_a_client_project_for_a_client_in_the_same_organization(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $client = Client::factory()->create([
            'organization_id' => $organization->id,
        ]);
        $this->createMembership($organization, $owner, 'owner');
        $this->actingAs($owner);

        $this->postJson($this->projectsPath($organization), [
            'name' => 'Client portal',
            'type' => 'client',
            'client_id' => $client->id,
            'start_date' => '2026-04-01',
            'due_date' => '2026-05-01',
        ])
            ->assertCreated()
            ->assertJsonPath('message', 'Project created successfully')
            ->assertJsonPath('data.organization_id', $organization->id)
            ->assertJsonPath('data.client_id', $client->id)
            ->assertJsonPath('data.type', 'client');

        $this->assertDatabaseHas('projects', [
            'organization_id' => $organization->id,
            'client_id' => $client->id,
            'name' => 'Client portal',
            'type' => 'client',
        ]);
    }

    public function test_member_cannot_create_a_project(): void
    {
        $member = User::factory()->create();
        $organization = Organization::factory()->create();
        $this->createMembership($organization, $member, 'member');
        $this->actingAs($member);

        $this->postJson($this->projectsPath($organization), [
            'name' => 'Denied project',
            'type' => 'internal',
        ])->assertForbidden();

        $this->assertDatabaseMissing('projects', [
            'organization_id' => $organization->id,
            'name' => 'Denied project',
        ]);
    }

    public function test_project_creation_rejects_invalid_client_type_combinations_and_cross_organization_clients(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $otherOrganization = Organization::factory()->create();
        $sameOrganizationClient = Client::factory()->create([
            'organization_id' => $organization->id,
        ]);
        $otherOrganizationClient = Client::factory()->create([
            'organization_id' => $otherOrganization->id,
        ]);
        $this->createMembership($organization, $owner, 'owner');
        $this->actingAs($owner);
        $path = $this->projectsPath($organization);

        $this->postJson($path, [
            'name' => 'Client without client',
            'type' => 'client',
        ])->assertUnprocessable()->assertJsonValidationErrors(['client_id']);

        $this->postJson($path, [
            'name' => 'Internal with client',
            'type' => 'internal',
            'client_id' => $sameOrganizationClient->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['client_id']);

        $this->postJson($path, [
            'name' => 'Cross-organization client project',
            'type' => 'client',
            'client_id' => $otherOrganizationClient->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['client_id']);

        $this->assertDatabaseCount('projects', 0);
    }

    public function test_project_creation_rejects_invalid_date_ranges(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $this->actingAs($owner);

        $this->postJson($this->projectsPath($organization), [
            'name' => 'Invalid date project',
            'type' => 'internal',
            'start_date' => '2026-06-10',
            'due_date' => '2026-06-09',
        ])->assertUnprocessable()->assertJsonValidationErrors(['due_date']);

        $this->assertDatabaseCount('projects', 0);
    }

    public function test_owner_manager_and_member_can_list_only_their_organization_projects(): void
    {
        $organization = Organization::factory()->create();
        $otherOrganization = Organization::factory()->create();
        $owner = User::factory()->create();
        $manager = User::factory()->create();
        $member = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $this->createMembership($organization, $manager, 'manager');
        $this->createMembership($organization, $member, 'member');
        $localProject = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
            'name' => 'Local project',
            'status' => 'active',
            'start_date' => '2026-01-01',
            'due_date' => '2026-02-01',
        ]);
        Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
            'name' => 'Second local project',
            'status' => 'planning',
        ]);
        $otherProject = Project::factory()->internalProject()->create([
            'organization_id' => $otherOrganization->id,
            'name' => 'Other organization project',
        ]);

        foreach ([$owner, $manager, $member] as $user) {
            $this->actingAs($user);
            $this->getJson($this->projectsPath($organization))
                ->assertOk()
                ->assertJsonPath('message', 'Projects retrieved successfully')
                ->assertJsonCount(2, 'data')
                ->assertJsonPath('data.0.id', $localProject->id)
                ->assertJsonPath('data.0.organization_id', $organization->id)
                ->assertJsonPath('data.0.name', 'Local project')
                ->assertJsonPath('data.0.start_date', '2026-01-01')
                ->assertJsonPath('data.0.due_date', '2026-02-01')
                ->assertJsonMissing(['id' => $otherProject->id])
                ->assertJsonStructure([
                    'message',
                    'data' => [[
                        'id', 'organization_id', 'client_id', 'name', 'description',
                        'type', 'status', 'start_date', 'due_date', 'created_at', 'updated_at',
                    ]],
                    'links' => ['first', 'last', 'prev', 'next'],
                    'meta' => ['current_page', 'per_page', 'total'],
                ]);
        }
    }

    public function test_active_owner_manager_and_member_can_view_a_project_in_their_organization(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create();
        $manager = User::factory()->create();
        $member = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $this->createMembership($organization, $manager, 'manager');
        $this->createMembership($organization, $member, 'member');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
            'name' => 'Visible project',
            'description' => 'Project details',
            'type' => 'internal',
            'status' => 'active',
            'start_date' => '2026-03-01',
            'due_date' => '2026-04-01',
        ]);

        foreach ([$owner, $manager, $member] as $user) {
            $this->actingAs($user);
            $this->getJson($this->projectPath($organization, $project))
                ->assertOk()
                ->assertJsonPath('message', 'Project retrieved successfully')
                ->assertJsonPath('data.id', $project->id)
                ->assertJsonPath('data.organization_id', $organization->id)
                ->assertJsonPath('data.name', 'Visible project')
                ->assertJsonPath('data.description', 'Project details')
                ->assertJsonPath('data.status', 'active')
                ->assertJsonPath('data.start_date', '2026-03-01')
                ->assertJsonPath('data.due_date', '2026-04-01')
                ->assertJsonStructure([
                    'data' => ['created_at', 'updated_at'],
                ]);
        }
    }

    public function test_cross_organization_project_cannot_be_retrieved_updated_or_deleted(): void
    {
        $user = User::factory()->create();
        $organization = Organization::factory()->create();
        $otherOrganization = Organization::factory()->create();
        $this->createMembership($organization, $user, 'owner');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $otherOrganization->id,
            'name' => 'Protected project',
            'description' => 'Unchanged description',
            'status' => 'active',
            'start_date' => '2026-01-01',
            'due_date' => '2026-02-01',
        ]);
        $this->actingAs($user);
        $path = $this->projectPath($organization, $project);

        $this->getJson($path)->assertNotFound();
        $this->patchJson($path, ['name' => 'Cross-tenant modification'])->assertNotFound();
        $this->deleteJson($path)->assertNotFound();

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'organization_id' => $otherOrganization->id,
            'name' => 'Protected project',
            'description' => 'Unchanged description',
            'status' => 'active',
            'deleted_at' => null,
        ]);
    }

    public function test_owner_and_manager_can_update_a_project_without_changing_organization(): void
    {
        $organization = Organization::factory()->create();
        $otherOrganization = Organization::factory()->create();
        $owner = User::factory()->create();
        $manager = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $this->createMembership($organization, $manager, 'manager');
        $ownerProject = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
            'name' => 'Owner original project',
            'status' => 'planning',
            'start_date' => '2026-01-01',
            'due_date' => '2026-02-01',
        ]);
        $managerProject = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
            'name' => 'Manager original project',
            'status' => 'planning',
            'start_date' => '2026-01-01',
            'due_date' => '2026-02-01',
        ]);

        foreach ([[$owner, $ownerProject], [$manager, $managerProject]] as [$user, $project]) {
            $this->actingAs($user);
            $this->patchJson($this->projectPath($organization, $project), [
                'organization_id' => $otherOrganization->id,
                'name' => 'Updated project',
                'description' => 'Updated description',
                'status' => 'active',
                'start_date' => '2026-05-01',
                'due_date' => '2026-06-01',
            ])
                ->assertOk()
                ->assertJsonPath('message', 'Project updated successfully')
                ->assertJsonPath('data.organization_id', $organization->id)
                ->assertJsonPath('data.name', 'Updated project')
                ->assertJsonPath('data.status', 'active')
                ->assertJsonPath('data.start_date', '2026-05-01')
                ->assertJsonPath('data.due_date', '2026-06-01');

            $this->assertDatabaseHas('projects', [
                'id' => $project->id,
                'organization_id' => $organization->id,
                'name' => 'Updated project',
                'description' => 'Updated description',
                'status' => 'active',
                'start_date' => '2026-05-01 00:00:00',
                'due_date' => '2026-06-01 00:00:00',
            ]);
        }

        $this->assertDatabaseMissing('projects', [
            'organization_id' => $otherOrganization->id,
            'name' => 'Updated project',
        ]);
    }

    public function test_member_cannot_update_a_project(): void
    {
        $member = User::factory()->create();
        $organization = Organization::factory()->create();
        $this->createMembership($organization, $member, 'member');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
            'name' => 'Member protected project',
            'status' => 'planning',
        ]);
        $this->actingAs($member);

        $this->patchJson($this->projectPath($organization, $project), [
            'name' => 'Unauthorized update',
        ])->assertForbidden();

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'organization_id' => $organization->id,
            'name' => 'Member protected project',
            'status' => 'planning',
        ]);
    }

    public function test_project_update_rejects_invalid_client_type_relationships_and_dates_without_changes(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->create();
        $otherOrganization = Organization::factory()->create();
        $sameOrganizationClient = Client::factory()->create([
            'organization_id' => $organization->id,
        ]);
        $otherOrganizationClient = Client::factory()->create([
            'organization_id' => $otherOrganization->id,
        ]);
        $this->createMembership($organization, $owner, 'owner');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
            'name' => 'Unchanged project',
            'type' => 'internal',
            'client_id' => null,
            'status' => 'planning',
            'start_date' => '2026-01-01',
            'due_date' => '2026-02-01',
        ]);
        $this->actingAs($owner);
        $path = $this->projectPath($organization, $project);

        $this->patchJson($path, [
            'type' => 'client',
        ])->assertUnprocessable()->assertJsonValidationErrors(['client_id']);

        $this->patchJson($path, [
            'type' => 'internal',
            'client_id' => $sameOrganizationClient->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['client_id']);

        $this->patchJson($path, [
            'type' => 'client',
            'client_id' => $otherOrganizationClient->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['client_id']);

        $this->patchJson($path, [
            'due_date' => '2025-12-31',
        ])->assertUnprocessable()->assertJsonValidationErrors(['due_date']);

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'organization_id' => $organization->id,
            'client_id' => null,
            'name' => 'Unchanged project',
            'type' => 'internal',
            'status' => 'planning',
            'start_date' => '2026-01-01 00:00:00',
            'due_date' => '2026-02-01 00:00:00',
            'deleted_at' => null,
        ]);
    }

    public function test_owner_and_manager_can_delete_projects_and_deleted_projects_are_hidden(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create();
        $manager = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $this->createMembership($organization, $manager, 'manager');

        foreach ([[$owner, 'Owner project'], [$manager, 'Manager project']] as [$user, $name]) {
            $project = Project::factory()->internalProject()->create([
                'organization_id' => $organization->id,
                'name' => $name,
                'status' => 'active',
            ]);
            $this->actingAs($user);
            $path = $this->projectPath($organization, $project);

            $this->deleteJson($path)
                ->assertOk()
                ->assertJsonPath('message', 'Project deleted successfully');

            $this->assertSoftDeleted('projects', [
                'id' => $project->id,
                'organization_id' => $organization->id,
                'name' => $name,
            ]);
            $this->getJson($this->projectsPath($organization))
                ->assertOk()
                ->assertJsonMissing(['id' => $project->id]);
            $this->getJson($path)->assertNotFound();
        }
    }

    public function test_member_cannot_delete_a_project(): void
    {
        $member = User::factory()->create();
        $organization = Organization::factory()->create();
        $this->createMembership($organization, $member, 'member');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
            'name' => 'Member protected project',
            'status' => 'active',
        ]);
        $this->actingAs($member);

        $this->deleteJson($this->projectPath($organization, $project))->assertForbidden();

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'organization_id' => $organization->id,
            'name' => 'Member protected project',
            'status' => 'active',
            'deleted_at' => null,
        ]);
    }

    public function test_guest_cannot_access_project_endpoints(): void
    {
        $organization = Organization::factory()->create();
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
            'name' => 'Guest protected project',
        ]);
        $path = $this->projectPath($organization, $project);

        $this->getJson($this->projectsPath($organization))->assertUnauthorized();
        $this->getJson($path)->assertUnauthorized();
        $this->postJson($this->projectsPath($organization), [
            'name' => 'Guest project',
            'type' => 'internal',
        ])->assertUnauthorized();
        $this->patchJson($path, ['name' => 'Guest update'])->assertUnauthorized();
        $this->deleteJson($path)->assertUnauthorized();

        $this->assertDatabaseCount('projects', 1);
        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'organization_id' => $organization->id,
            'name' => 'Guest protected project',
            'deleted_at' => null,
        ]);
    }

    public function test_users_without_active_membership_cannot_access_projects(): void
    {
        $organization = Organization::factory()->create();
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
            'name' => 'Inactive membership protected project',
            'status' => 'active',
        ]);

        foreach (['invited', 'suspended', 'none'] as $membershipStatus) {
            $user = User::factory()->create();

            if ($membershipStatus !== 'none') {
                $this->createMembership($organization, $user, 'member', $membershipStatus);
            }

            $this->actingAs($user);
            $path = $this->projectPath($organization, $project);

            $this->getJson($this->projectsPath($organization))->assertNotFound();
            $this->getJson($path)->assertNotFound();
            $this->postJson($this->projectsPath($organization), [
                'name' => 'Denied project',
                'type' => 'internal',
            ])->assertNotFound();
            $this->patchJson($path, ['name' => 'Denied update'])->assertNotFound();
            $this->deleteJson($path)->assertNotFound();
        }

        $this->assertDatabaseCount('projects', 1);
        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'organization_id' => $organization->id,
            'name' => 'Inactive membership protected project',
            'status' => 'active',
            'deleted_at' => null,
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

    private function projectsPath(Organization $organization): string
    {
        return '/api/v1/organizations/'.$organization->id.'/projects';
    }

    private function projectPath(Organization $organization, Project $project): string
    {
        return $this->projectsPath($organization).'/'.$project->id;
    }
}
