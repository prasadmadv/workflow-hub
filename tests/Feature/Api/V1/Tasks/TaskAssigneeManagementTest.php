<?php

namespace Tests\Feature\Api\V1\Tasks;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskAssigneeManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_and_manager_can_assign_active_project_members(): void
    {
        $organization = Organization::factory()->create();
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $owner = User::factory()->create();
        $manager = User::factory()->create();
        $ownerTarget = User::factory()->create();
        $managerTarget = User::factory()->create();
        $spoofedAssigner = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $this->createMembership($organization, $manager, 'manager');
        $this->createMembership($organization, $ownerTarget, 'member');
        $this->createMembership($organization, $managerTarget, 'member');
        $this->createMembership($organization, $spoofedAssigner, 'member');
        $project->members()->attach([$ownerTarget->id, $managerTarget->id]);
        $task = $this->createTask($project, $owner);

        foreach ([[$owner, $ownerTarget], [$manager, $managerTarget]] as [$actor, $target]) {
            $this->actingAs($actor);
            $response = $this->postJson($this->assigneesPath($organization, $project, $task), [
                'user_id' => $target->id,
                'assigned_by' => $spoofedAssigner->id,
            ])
                ->assertCreated()
                ->assertJsonPath('message', 'Task assignee added successfully')
                ->assertJsonPath('data.user_id', $target->id)
                ->assertJsonPath('data.name', $target->name)
                ->assertJsonPath('data.assigned_by', $actor->id)
                ->assertJsonStructure([
                    'message',
                    'data' => ['user_id', 'name', 'assigned_by', 'created_at', 'updated_at'],
                ])
                ->assertJsonMissing(['email' => $target->email]);

            $this->assertDatabaseHas('task_assignees', [
                'task_id' => $task->id,
                'user_id' => $target->id,
                'assigned_by' => $actor->id,
            ]);
            $this->assertNotSame($spoofedAssigner->id, $response->json('data.assigned_by'));
        }

        $this->assertDatabaseCount('task_assignees', 2);
    }

    public function test_active_project_members_and_active_owners_or_managers_can_list_assignees(): void
    {
        $organization = Organization::factory()->create();
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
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
        $project->members()->attach([$member->id, $activeAssignee->id, $suspendedAssignee->id]);
        $task = $this->createTask($project, $owner);
        $task->assignees()->attach([
            $activeAssignee->id => ['assigned_by' => $owner->id],
            $suspendedAssignee->id => ['assigned_by' => $owner->id],
        ]);

        foreach ([$owner, $manager, $member] as $viewer) {
            $this->actingAs($viewer);
            $this->getJson($this->assigneesPath($organization, $project, $task))
                ->assertOk()
                ->assertJsonPath('message', 'Task assignees retrieved successfully')
                ->assertJsonCount(2, 'data')
                ->assertJsonFragment([
                    'user_id' => $activeAssignee->id,
                    'name' => $activeAssignee->name,
                    'assigned_by' => $owner->id,
                ])
                ->assertJsonFragment([
                    'user_id' => $suspendedAssignee->id,
                    'name' => $suspendedAssignee->name,
                    'assigned_by' => $owner->id,
                ])
                ->assertJsonStructure([
                    'data' => [[
                        'user_id', 'name', 'assigned_by', 'created_at', 'updated_at',
                    ]],
                ])
                ->assertJsonMissing(['email' => $activeAssignee->email])
                ->assertJsonMissing(['email' => $suspendedAssignee->email]);
        }

        $this->assertDatabaseHas('task_assignees', [
            'task_id' => $task->id,
            'user_id' => $suspendedAssignee->id,
            'assigned_by' => $owner->id,
        ]);
    }

    public function test_active_organization_member_without_project_membership_cannot_list_assignees(): void
    {
        $organization = Organization::factory()->create();
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $assignee = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $this->createMembership($organization, $viewer, 'member');
        $this->createMembership($organization, $assignee, 'member');
        $project->members()->attach($assignee->id);
        $task = $this->createTask($project, $owner);
        $task->assignees()->attach($assignee->id, ['assigned_by' => $owner->id]);

        $this->actingAs($viewer);
        $this->getJson($this->assigneesPath($organization, $project, $task))->assertForbidden();

        $this->assertDatabaseHas('task_assignees', [
            'task_id' => $task->id,
            'user_id' => $assignee->id,
        ]);
    }

    public function test_only_active_project_members_can_be_assigned(): void
    {
        $organization = Organization::factory()->create();
        $otherOrganization = Organization::factory()->create();
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $owner = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $task = $this->createTask($project, $owner);

        $notProjectMember = User::factory()->create();
        $this->createMembership($organization, $notProjectMember, 'member');

        $invited = User::factory()->create();
        $this->createMembership($organization, $invited, 'member', 'invited');
        $project->members()->attach($invited->id);

        $suspended = User::factory()->create();
        $this->createMembership($organization, $suspended, 'member', 'suspended');
        $project->members()->attach($suspended->id);

        $foreignMember = User::factory()->create();
        $this->createMembership($otherOrganization, $foreignMember, 'member');
        $project->members()->attach($foreignMember->id);

        $nonMember = User::factory()->create();
        $project->members()->attach($nonMember->id);

        $this->actingAs($owner);
        foreach ([$notProjectMember, $invited, $suspended, $foreignMember, $nonMember] as $target) {
            $this->postJson($this->assigneesPath($organization, $project, $task), [
                'user_id' => $target->id,
            ])->assertNotFound();

            $this->assertDatabaseMissing('task_assignees', [
                'task_id' => $task->id,
                'user_id' => $target->id,
            ]);
        }

        $this->assertDatabaseCount('task_assignees', 0);
        $this->assertDatabaseHas('organization_members', [
            'organization_id' => $organization->id,
            'user_id' => $invited->id,
            'status' => 'invited',
        ]);
        $this->assertDatabaseHas('organization_members', [
            'organization_id' => $organization->id,
            'user_id' => $suspended->id,
            'status' => 'suspended',
        ]);
    }

    public function test_duplicate_assignment_returns_conflict_without_adding_another_row(): void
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
        $task = $this->createTask($project, $owner);
        $task->assignees()->attach($target->id, ['assigned_by' => $owner->id]);

        $this->actingAs($owner);
        $this->postJson($this->assigneesPath($organization, $project, $task), [
            'user_id' => $target->id,
        ])
            ->assertStatus(409)
            ->assertJsonPath('message', 'User is already assigned to this task');

        $this->assertDatabaseCount('task_assignees', 1);
        $this->assertDatabaseHas('task_assignees', [
            'task_id' => $task->id,
            'user_id' => $target->id,
            'assigned_by' => $owner->id,
        ]);
    }

    public function test_assignment_requires_an_integer_user_id(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $task = $this->createTask($project, $owner);

        $this->actingAs($owner);
        $path = $this->assigneesPath($organization, $project, $task);
        $this->postJson($path, [])->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->postJson($path, ['user_id' => 'not-an-id'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('user_id');

        $this->assertDatabaseCount('task_assignees', 0);
    }

    public function test_member_cannot_assign_or_remove_task_assignees(): void
    {
        $organization = Organization::factory()->create();
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $member = User::factory()->create();
        $target = User::factory()->create();
        $this->createMembership($organization, $member, 'member');
        $this->createMembership($organization, $target, 'member');
        $project->members()->attach([$member->id, $target->id]);
        $task = $this->createTask($project, $member);
        $task->assignees()->attach($target->id, ['assigned_by' => $member->id]);

        $this->actingAs($member);
        $this->postJson($this->assigneesPath($organization, $project, $task), [
            'user_id' => $member->id,
        ])->assertForbidden();
        $this->deleteJson($this->assigneePath($organization, $project, $task, $target))
            ->assertForbidden();

        $this->assertDatabaseCount('task_assignees', 1);
        $this->assertDatabaseHas('task_assignees', [
            'task_id' => $task->id,
            'user_id' => $target->id,
            'assigned_by' => $member->id,
        ]);
    }

    public function test_owner_and_manager_can_remove_an_assignee_without_removing_memberships_or_other_assignments(): void
    {
        $organization = Organization::factory()->create();
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $owner = User::factory()->create();
        $manager = User::factory()->create();
        $ownerTarget = User::factory()->create();
        $managerTarget = User::factory()->create();
        $otherAssignee = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $this->createMembership($organization, $manager, 'manager');
        $ownerTargetMembership = $this->createMembership($organization, $ownerTarget, 'member', 'suspended');
        $managerTargetMembership = $this->createMembership($organization, $managerTarget, 'member');
        $this->createMembership($organization, $otherAssignee, 'member');
        $project->members()->attach([$ownerTarget->id, $managerTarget->id, $otherAssignee->id]);
        $ownerTask = $this->createTask($project, $owner);
        $managerTask = $this->createTask($project, $manager);
        $ownerTask->assignees()->attach([
            $ownerTarget->id => ['assigned_by' => $owner->id],
            $otherAssignee->id => ['assigned_by' => $owner->id],
        ]);
        $managerTask->assignees()->attach($managerTarget->id, ['assigned_by' => $manager->id]);
        $managerTask->assignees()->attach($ownerTarget->id, ['assigned_by' => $manager->id]);

        foreach ([[$owner, $ownerTask, $ownerTarget], [$manager, $managerTask, $managerTarget]] as [$actor, $task, $target]) {
            $this->actingAs($actor);
            $this->deleteJson($this->assigneePath($organization, $project, $task, $target))
                ->assertOk()
                ->assertJsonPath('message', 'Task assignee removed successfully');

            $this->assertDatabaseMissing('task_assignees', [
                'task_id' => $task->id,
                'user_id' => $target->id,
            ]);
        }

        $this->assertDatabaseHas('task_assignees', [
            'task_id' => $ownerTask->id,
            'user_id' => $otherAssignee->id,
            'assigned_by' => $owner->id,
        ]);
        $this->assertDatabaseHas('task_assignees', [
            'task_id' => $managerTask->id,
            'user_id' => $ownerTarget->id,
            'assigned_by' => $manager->id,
        ]);
        $this->assertDatabaseHas('project_members', [
            'project_id' => $project->id,
            'user_id' => $ownerTarget->id,
        ]);
        $this->assertDatabaseHas('project_members', [
            'project_id' => $project->id,
            'user_id' => $managerTarget->id,
        ]);
        $this->assertDatabaseHas('organization_members', [
            'id' => $ownerTargetMembership->id,
            'status' => 'suspended',
        ]);
        $this->assertDatabaseHas('organization_members', [
            'id' => $managerTargetMembership->id,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('users', ['id' => $ownerTarget->id]);
        $this->assertDatabaseHas('users', ['id' => $managerTarget->id]);
    }

    public function test_guest_requests_receive_unauthorized_for_assignee_endpoints(): void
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
        $task = $this->createTask($project, $owner);
        $task->assignees()->attach($target->id, ['assigned_by' => $owner->id]);

        $this->getJson($this->assigneesPath($organization, $project, $task))->assertUnauthorized();
        $this->postJson($this->assigneesPath($organization, $project, $task), [
            'user_id' => $target->id,
        ])->assertUnauthorized();
        $this->deleteJson($this->assigneePath($organization, $project, $task, $target))
            ->assertUnauthorized();

        $this->assertDatabaseCount('task_assignees', 1);
        $this->assertDatabaseHas('task_assignees', [
            'task_id' => $task->id,
            'user_id' => $target->id,
        ]);
    }

    public function test_requesters_without_active_organization_membership_receive_not_found(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create();
        $assignee = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $this->createMembership($organization, $assignee, 'member');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $project->members()->attach($assignee->id);
        $task = $this->createTask($project, $owner);
        $task->assignees()->attach($assignee->id, ['assigned_by' => $owner->id]);

        foreach (['invited', 'suspended', 'none'] as $status) {
            $requester = User::factory()->create();
            if ($status !== 'none') {
                $this->createMembership($organization, $requester, 'member', $status);
            }

            $this->actingAs($requester);
            $this->getJson($this->assigneesPath($organization, $project, $task))->assertNotFound();
            $this->postJson($this->assigneesPath($organization, $project, $task), [
                'user_id' => $assignee->id,
            ])->assertNotFound();
            $this->deleteJson($this->assigneePath($organization, $project, $task, $assignee))
                ->assertNotFound();
        }

        $this->assertDatabaseHas('task_assignees', [
            'task_id' => $task->id,
            'user_id' => $assignee->id,
            'assigned_by' => $owner->id,
        ]);
    }

    public function test_cross_project_and_cross_organization_task_paths_return_not_found_without_changes(): void
    {
        $organization = Organization::factory()->create();
        $otherOrganization = Organization::factory()->create();
        $owner = User::factory()->create();
        $target = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $this->createMembership($organization, $target, 'member');
        $sameOrganizationProject = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $otherSameOrganizationProject = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $otherOrganizationProject = Project::factory()->internalProject()->create([
            'organization_id' => $otherOrganization->id,
        ]);
        $sameOrganizationProject->members()->attach($target->id);
        $otherSameOrganizationProject->members()->attach($target->id);
        $otherOrganizationProject->members()->attach($target->id);
        $requestedProjectTask = $this->createTask($sameOrganizationProject, $owner);
        $otherProjectTask = $this->createTask($otherSameOrganizationProject, $owner);
        $foreignTask = $this->createTask($otherOrganizationProject, $owner);
        $requestedProjectTask->assignees()->attach($target->id, ['assigned_by' => $owner->id]);

        $this->actingAs($owner);
        foreach ([
            [$sameOrganizationProject, $otherProjectTask],
            [$sameOrganizationProject, $foreignTask],
        ] as [$routeProject, $task]) {
            $this->getJson($this->assigneesPath($organization, $routeProject, $task))
                ->assertNotFound();
            $this->postJson($this->assigneesPath($organization, $routeProject, $task), [
                'user_id' => $target->id,
            ])->assertNotFound();
            $this->deleteJson($this->assigneePath($organization, $routeProject, $task, $target))
                ->assertNotFound();
        }

        $this->getJson($this->assigneesPath($organization, $otherOrganizationProject, $foreignTask))
            ->assertNotFound();
        $this->postJson($this->assigneesPath($organization, $otherOrganizationProject, $foreignTask), [
            'user_id' => $target->id,
        ])->assertNotFound();
        $this->deleteJson($this->assigneePath($organization, $otherOrganizationProject, $foreignTask, $target))
            ->assertNotFound();

        $this->assertDatabaseCount('task_assignees', 1);
        $this->assertDatabaseHas('task_assignees', [
            'task_id' => $requestedProjectTask->id,
            'user_id' => $target->id,
            'assigned_by' => $owner->id,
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

    private function createTask(Project $project, User $creator): Task
    {
        return Task::factory()->create([
            'project_id' => $project->id,
            'created_by' => $creator->id,
            'title' => 'Assignment test task',
            'status' => 'todo',
            'priority' => 'medium',
            'estimated_hours' => 2,
            'start_date' => '2026-11-01',
            'due_date' => '2026-11-10',
            'completed_at' => null,
        ]);
    }

    private function assigneesPath(Organization $organization, Project $project, Task $task): string
    {
        return '/api/v1/organizations/'.$organization->id
            .'/projects/'.$project->id.'/tasks/'.$task->id.'/assignees';
    }

    private function assigneePath(
        Organization $organization,
        Project $project,
        Task $task,
        User $user
    ): string {
        return $this->assigneesPath($organization, $project, $task).'/'.$user->id;
    }
}
