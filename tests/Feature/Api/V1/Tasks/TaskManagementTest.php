<?php

namespace Tests\Feature\Api\V1\Tasks;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_manager_and_member_can_list_paginated_tasks_for_the_requested_project(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create();
        $manager = User::factory()->create();
        $member = User::factory()->create();
        $creator = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $this->createMembership($organization, $manager, 'manager');
        $this->createMembership($organization, $member, 'member');

        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
            'name' => 'Task list project',
        ]);
        $otherProject = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
            'name' => 'Other project',
        ]);

        $projectTasks = [];
        for ($index = 1; $index <= 17; $index++) {
            $projectTasks[] = $this->createTask($project, $creator, [
                'title' => 'Project task '.$index,
            ]);
        }
        $otherProjectTask = $this->createTask($otherProject, $creator, [
            'title' => 'Task from another project',
        ]);

        foreach ([$owner, $manager, $member] as $viewer) {
            $this->actingAs($viewer);
            $firstPage = $this->getJson($this->tasksPath($organization, $project))
                ->assertOk()
                ->assertJsonPath('message', 'Tasks retrieved successfully')
                ->assertJsonCount(15, 'data')
                ->assertJsonPath('meta.current_page', 1)
                ->assertJsonPath('meta.per_page', 15)
                ->assertJsonPath('meta.total', 17)
                ->assertJsonMissing(['id' => $otherProjectTask->id])
                ->assertJsonStructure([
                    'message',
                    'data' => [[
                        'id', 'project_id', 'created_by', 'title', 'description',
                        'status', 'priority', 'estimated_hours', 'start_date',
                        'due_date', 'completed_at', 'created_at', 'updated_at',
                    ]],
                    'links' => ['first', 'last', 'prev', 'next'],
                    'meta' => ['current_page', 'per_page', 'total'],
                ]);

            $secondPage = $this->getJson($this->tasksPath($organization, $project).'?page=2')
                ->assertOk()
                ->assertJsonPath('message', 'Tasks retrieved successfully')
                ->assertJsonCount(2, 'data')
                ->assertJsonPath('meta.current_page', 2)
                ->assertJsonPath('meta.total', 17)
                ->assertJsonMissing(['id' => $otherProjectTask->id]);

            foreach (array_merge($firstPage->json('data'), $secondPage->json('data')) as $taskData) {
                $this->assertEquals($project->id, $taskData['project_id']);
            }
        }
    }

    public function test_owner_manager_and_member_can_retrieve_a_task_in_their_project(): void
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
        ]);
        $task = $this->createTask($project, $owner, [
            'title' => 'Visible task',
            'description' => 'Task details',
            'status' => 'in_progress',
            'priority' => 'high',
            'estimated_hours' => 4.5,
            'start_date' => '2026-10-01',
            'due_date' => '2026-10-10',
        ]);

        foreach ([$owner, $manager, $member] as $viewer) {
            $this->actingAs($viewer);
            $this->getJson($this->taskPath($organization, $project, $task))
                ->assertOk()
                ->assertJsonPath('message', 'Task retrieved successfully')
                ->assertJsonPath('data.id', $task->id)
                ->assertJsonPath('data.project_id', $project->id)
                ->assertJsonPath('data.created_by', $owner->id)
                ->assertJsonPath('data.title', 'Visible task')
                ->assertJsonPath('data.description', 'Task details')
                ->assertJsonPath('data.status', 'in_progress')
                ->assertJsonPath('data.priority', 'high')
                ->assertJsonPath('data.start_date', '2026-10-01')
                ->assertJsonPath('data.due_date', '2026-10-10')
                ->assertJsonPath('data.completed_at', null);
        }
    }

    public function test_owner_and_manager_can_create_tasks_using_the_route_project_and_authenticated_creator(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create();
        $manager = User::factory()->create();
        $spoofedCreator = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $this->createMembership($organization, $manager, 'manager');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $otherProject = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);

        foreach ([[$owner, 'Owner task'], [$manager, 'Manager task']] as [$actor, $title]) {
            $this->actingAs($actor);
            $response = $this->postJson($this->tasksPath($organization, $project), [
                'project_id' => $otherProject->id,
                'created_by' => $spoofedCreator->id,
                'title' => $title,
                'description' => 'Created through the task API',
                'status' => 'todo',
                'priority' => 'medium',
                'estimated_hours' => 2.5,
                'start_date' => '2026-10-01',
                'due_date' => '2026-10-05',
            ])
                ->assertCreated()
                ->assertJsonPath('message', 'Task created successfully')
                ->assertJsonPath('data.project_id', $project->id)
                ->assertJsonPath('data.created_by', $actor->id)
                ->assertJsonPath('data.title', $title)
                ->assertJsonPath('data.status', 'todo')
                ->assertJsonPath('data.priority', 'medium')
                ->assertJsonPath('data.start_date', '2026-10-01')
                ->assertJsonPath('data.due_date', '2026-10-05')
                ->assertJsonPath('data.completed_at', null);

            $taskId = $response->json('data.id');
            $this->assertDatabaseHas('tasks', [
                'id' => $taskId,
                'project_id' => $project->id,
                'created_by' => $actor->id,
                'title' => $title,
                'status' => 'todo',
                'priority' => 'medium',
                'start_date' => '2026-10-01 00:00:00',
                'due_date' => '2026-10-05 00:00:00',
                'completed_at' => null,
            ]);
        }

        $this->assertDatabaseMissing('tasks', [
            'project_id' => $otherProject->id,
            'created_by' => $spoofedCreator->id,
        ]);
    }

    public function test_member_cannot_create_a_task(): void
    {
        $organization = Organization::factory()->create();
        $member = User::factory()->create();
        $this->createMembership($organization, $member, 'member');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $this->actingAs($member);

        $this->postJson($this->tasksPath($organization, $project), [
            'title' => 'Denied task',
            'status' => 'todo',
            'priority' => 'low',
        ])->assertForbidden();

        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_task_creation_sets_completed_at_for_done_and_leaves_it_null_for_other_statuses(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $this->actingAs($owner);

        $doneResponse = $this->postJson($this->tasksPath($organization, $project), [
            'title' => 'Completed at creation',
            'status' => 'done',
            'priority' => 'high',
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'done');

        $doneTask = Task::findOrFail($doneResponse->json('data.id'));
        $this->assertNotNull($doneResponse->json('data.completed_at'));
        $this->assertNotNull($doneTask->completed_at);
        $this->assertDatabaseHas('tasks', [
            'id' => $doneTask->id,
            'project_id' => $project->id,
            'created_by' => $owner->id,
            'status' => 'done',
        ]);

        foreach (['todo', 'in_progress', 'in_review'] as $status) {
            $response = $this->postJson($this->tasksPath($organization, $project), [
                'title' => 'Not completed at creation '.$status,
                'status' => $status,
                'priority' => 'medium',
                'completed_at' => '2000-01-01T00:00:00Z',
            ])
                ->assertCreated()
                ->assertJsonPath('data.status', $status)
                ->assertJsonPath('data.completed_at', null);

            $task = Task::findOrFail($response->json('data.id'));
            $this->assertNull($task->completed_at);
            $this->assertDatabaseHas('tasks', [
                'id' => $task->id,
                'project_id' => $project->id,
                'created_by' => $owner->id,
                'status' => $status,
                'completed_at' => null,
            ]);
        }
    }

    public function test_task_creation_validates_title_status_priority_hours_and_date_range(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $this->actingAs($owner);
        $path = $this->tasksPath($organization, $project);
        $validPayload = [
            'title' => 'Valid task',
            'status' => 'todo',
            'priority' => 'medium',
            'estimated_hours' => 2,
            'start_date' => '2026-10-10',
            'due_date' => '2026-10-11',
        ];

        $missingTitle = $validPayload;
        unset($missingTitle['title']);
        $this->postJson($path, $missingTitle)
            ->assertUnprocessable()->assertJsonValidationErrors(['title']);
        $this->postJson($path, array_merge($validPayload, ['title' => '']))
            ->assertUnprocessable()->assertJsonValidationErrors(['title']);
        $this->postJson($path, array_merge($validPayload, ['title' => str_repeat('t', 256)]))
            ->assertUnprocessable()->assertJsonValidationErrors(['title']);
        $this->postJson($path, array_merge($validPayload, ['status' => 'blocked']))
            ->assertUnprocessable()->assertJsonValidationErrors(['status']);
        $this->postJson($path, array_merge($validPayload, ['priority' => 'urgent']))
            ->assertUnprocessable()->assertJsonValidationErrors(['priority']);
        $this->postJson($path, array_merge($validPayload, ['estimated_hours' => 'many']))
            ->assertUnprocessable()->assertJsonValidationErrors(['estimated_hours']);
        $this->postJson($path, array_merge($validPayload, ['estimated_hours' => 0]))
            ->assertUnprocessable()->assertJsonValidationErrors(['estimated_hours']);
        $this->postJson($path, array_merge($validPayload, ['estimated_hours' => -1]))
            ->assertUnprocessable()->assertJsonValidationErrors(['estimated_hours']);
        $this->postJson($path, array_merge($validPayload, [
            'start_date' => '2026-10-12',
            'due_date' => '2026-10-11',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['due_date']);

        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_owner_and_manager_can_partially_update_tasks(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create();
        $manager = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $this->createMembership($organization, $manager, 'manager');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $ownerTask = $this->createTask($project, $owner, [
            'title' => 'Owner original task',
            'status' => 'todo',
            'priority' => 'low',
            'start_date' => '2026-10-01',
            'due_date' => '2026-10-10',
        ]);
        $managerTask = $this->createTask($project, $manager, [
            'title' => 'Manager original task',
            'status' => 'todo',
            'priority' => 'low',
            'start_date' => '2026-10-01',
            'due_date' => '2026-10-10',
        ]);

        foreach ([[$owner, $ownerTask], [$manager, $managerTask]] as [$actor, $task]) {
            $this->actingAs($actor);
            $this->patchJson($this->taskPath($organization, $project, $task), [
                'title' => 'Updated task title',
            ])
                ->assertOk()
                ->assertJsonPath('message', 'Task updated successfully')
                ->assertJsonPath('data.title', 'Updated task title')
                ->assertJsonPath('data.status', 'todo')
                ->assertJsonPath('data.priority', 'low')
                ->assertJsonPath('data.start_date', '2026-10-01')
                ->assertJsonPath('data.due_date', '2026-10-10');

            $this->assertDatabaseHas('tasks', [
                'id' => $task->id,
                'project_id' => $project->id,
                'created_by' => $actor->id,
                'title' => 'Updated task title',
                'status' => 'todo',
                'priority' => 'low',
            ]);
        }
    }

    public function test_member_cannot_update_a_task_and_task_remains_unchanged(): void
    {
        $organization = Organization::factory()->create();
        $member = User::factory()->create();
        $this->createMembership($organization, $member, 'member');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $task = $this->createTask($project, $member, [
            'title' => 'Protected task',
            'status' => 'todo',
            'priority' => 'medium',
        ]);

        $this->actingAs($member);
        $this->patchJson($this->taskPath($organization, $project, $task), [
            'title' => 'Unauthorized update',
        ])->assertForbidden();

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'project_id' => $project->id,
            'created_by' => $member->id,
            'title' => 'Protected task',
            'status' => 'todo',
            'priority' => 'medium',
            'deleted_at' => null,
        ]);
    }

    public function test_task_update_validates_values_and_effective_date_range(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $task = $this->createTask($project, $owner, [
            'title' => 'Unchanged task',
            'status' => 'todo',
            'priority' => 'medium',
            'start_date' => '2026-10-10',
            'due_date' => '2026-10-11',
        ]);
        $this->actingAs($owner);
        $path = $this->taskPath($organization, $project, $task);

        $this->patchJson($path, ['status' => 'blocked'])
            ->assertUnprocessable()->assertJsonValidationErrors(['status']);
        $this->patchJson($path, ['priority' => 'urgent'])
            ->assertUnprocessable()->assertJsonValidationErrors(['priority']);
        $this->patchJson($path, ['estimated_hours' => 'many'])
            ->assertUnprocessable()->assertJsonValidationErrors(['estimated_hours']);
        $this->patchJson($path, ['estimated_hours' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors(['estimated_hours']);
        $this->patchJson($path, ['estimated_hours' => -1])
            ->assertUnprocessable()->assertJsonValidationErrors(['estimated_hours']);
        $this->patchJson($path, ['start_date' => '2026-10-12'])
            ->assertUnprocessable()->assertJsonValidationErrors(['due_date']);
        $this->patchJson($path, ['due_date' => '2026-10-09'])
            ->assertUnprocessable()->assertJsonValidationErrors(['due_date']);

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'project_id' => $project->id,
            'title' => 'Unchanged task',
            'status' => 'todo',
            'priority' => 'medium',
            'start_date' => '2026-10-10 00:00:00',
            'due_date' => '2026-10-11 00:00:00',
            'deleted_at' => null,
        ]);
    }

    public function test_completed_at_is_set_when_completing_preserved_while_done_and_cleared_when_reopened(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $task = $this->createTask($project, $owner, [
            'title' => 'Task lifecycle',
            'status' => 'in_progress',
            'priority' => 'high',
            'completed_at' => null,
        ]);
        $this->actingAs($owner);
        $path = $this->taskPath($organization, $project, $task);

        $completedResponse = $this->patchJson($path, [
            'status' => 'done',
            'completed_at' => '2000-01-01T00:00:00Z',
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Task updated successfully')
            ->assertJsonPath('data.status', 'done');
        $completedAt = $completedResponse->json('data.completed_at');
        $this->assertNotNull($completedAt);
        $this->assertNotSame('2000-01-01T00:00:00.000000Z', $completedAt);
        $this->assertNotNull($task->fresh()->completed_at);

        $stillDoneResponse = $this->patchJson($path, [
            'title' => 'Completed task edit',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'done')
            ->assertJsonPath('data.completed_at', $completedAt);
        $this->assertSame($completedAt, $stillDoneResponse->json('data.completed_at'));
        $this->assertSame($completedAt, $task->fresh()->completed_at->toISOString());

        $reopenedResponse = $this->patchJson($path, [
            'status' => 'in_progress',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.completed_at', null);
        $this->assertNull($task->fresh()->completed_at);
        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'status' => 'in_progress',
            'completed_at' => null,
        ]);
    }

    public function test_client_cannot_set_completed_at_directly(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $task = $this->createTask($project, $owner, [
            'title' => 'Server managed completion',
            'status' => 'todo',
            'completed_at' => null,
        ]);
        $this->actingAs($owner);
        $path = $this->taskPath($organization, $project, $task);

        $this->patchJson($path, [
            'completed_at' => '2000-01-01T00:00:00Z',
        ])
            ->assertOk()
            ->assertJsonPath('data.completed_at', null);

        $this->assertNull($task->fresh()->completed_at);
        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'status' => 'todo',
            'completed_at' => null,
        ]);
    }

    public function test_owner_and_manager_can_soft_delete_tasks(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create();
        $manager = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $this->createMembership($organization, $manager, 'manager');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);

        foreach ([[$owner, 'Owner task'], [$manager, 'Manager task']] as [$actor, $title]) {
            $task = $this->createTask($project, $actor, [
                'title' => $title,
                'status' => 'todo',
            ]);
            $this->actingAs($actor);

            $this->deleteJson($this->taskPath($organization, $project, $task))
                ->assertOk()
                ->assertJsonPath('message', 'Task deleted successfully');

            $this->assertSoftDeleted('tasks', [
                'id' => $task->id,
                'project_id' => $project->id,
                'title' => $title,
            ]);
        }
    }

    public function test_member_cannot_delete_a_task(): void
    {
        $organization = Organization::factory()->create();
        $member = User::factory()->create();
        $this->createMembership($organization, $member, 'member');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $task = $this->createTask($project, $member, [
            'title' => 'Protected task',
            'status' => 'todo',
        ]);

        $this->actingAs($member);
        $this->deleteJson($this->taskPath($organization, $project, $task))
            ->assertForbidden();

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'project_id' => $project->id,
            'title' => 'Protected task',
            'status' => 'todo',
            'deleted_at' => null,
        ]);
    }

    public function test_cross_project_and_cross_organization_task_access_returns_not_found(): void
    {
        $organization = Organization::factory()->create();
        $otherOrganization = Organization::factory()->create();
        $owner = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $localProject = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $otherLocalProject = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $foreignProject = Project::factory()->internalProject()->create([
            'organization_id' => $otherOrganization->id,
        ]);
        $localTask = $this->createTask($localProject, $owner, [
            'title' => 'Local task',
            'status' => 'todo',
        ]);
        $otherProjectTask = $this->createTask($otherLocalProject, $owner, [
            'title' => 'Other project task',
            'status' => 'todo',
        ]);
        $foreignTask = $this->createTask($foreignProject, $owner, [
            'title' => 'Foreign organization task',
            'status' => 'todo',
        ]);
        $this->actingAs($owner);

        foreach ([[$organization, $localProject, $otherProjectTask], [$organization, $localProject, $foreignTask]] as [$routeOrganization, $routeProject, $targetTask]) {
            $path = $this->taskPath($routeOrganization, $routeProject, $targetTask);
            $this->getJson($path)->assertNotFound();
            $this->patchJson($path, ['title' => 'Cross-scope modification'])->assertNotFound();
            $this->deleteJson($path)->assertNotFound();
        }

        $foreignPath = $this->taskPath($otherOrganization, $foreignProject, $foreignTask);
        $this->getJson($this->tasksPath($otherOrganization, $foreignProject))->assertNotFound();
        $this->getJson($foreignPath)->assertNotFound();
        $this->postJson($this->tasksPath($otherOrganization, $foreignProject), [
            'title' => 'Denied task',
            'status' => 'todo',
            'priority' => 'low',
        ])->assertNotFound();
        $this->patchJson($foreignPath, ['title' => 'Denied update'])->assertNotFound();
        $this->deleteJson($foreignPath)->assertNotFound();

        $this->assertDatabaseHas('tasks', [
            'id' => $localTask->id,
            'project_id' => $localProject->id,
            'title' => 'Local task',
            'deleted_at' => null,
        ]);
        $this->assertDatabaseHas('tasks', [
            'id' => $otherProjectTask->id,
            'project_id' => $otherLocalProject->id,
            'title' => 'Other project task',
            'deleted_at' => null,
        ]);
        $this->assertDatabaseHas('tasks', [
            'id' => $foreignTask->id,
            'project_id' => $foreignProject->id,
            'title' => 'Foreign organization task',
            'deleted_at' => null,
        ]);
    }

    public function test_guest_cannot_access_task_endpoints(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $task = $this->createTask($project, $owner, [
            'title' => 'Guest protected task',
            'status' => 'todo',
        ]);
        $path = $this->taskPath($organization, $project, $task);

        $this->getJson($this->tasksPath($organization, $project))->assertUnauthorized();
        $this->getJson($path)->assertUnauthorized();
        $this->postJson($this->tasksPath($organization, $project), [
            'title' => 'Guest task',
            'status' => 'todo',
            'priority' => 'low',
        ])->assertUnauthorized();
        $this->patchJson($path, ['title' => 'Guest update'])->assertUnauthorized();
        $this->deleteJson($path)->assertUnauthorized();

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'project_id' => $project->id,
            'title' => 'Guest protected task',
            'deleted_at' => null,
        ]);
        $this->assertDatabaseCount('tasks', 1);
    }

    public function test_requesters_without_active_organization_membership_cannot_access_tasks(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create();
        $target = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $this->createMembership($organization, $target, 'member');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $task = $this->createTask($project, $owner, [
            'title' => 'Inactive requester protected task',
            'status' => 'todo',
        ]);

        foreach (['invited', 'suspended', 'none'] as $status) {
            $requester = User::factory()->create();
            if ($status !== 'none') {
                $this->createMembership($organization, $requester, 'member', $status);
            }

            $this->actingAs($requester);
            $path = $this->taskPath($organization, $project, $task);
            $this->getJson($this->tasksPath($organization, $project))->assertNotFound();
            $this->getJson($path)->assertNotFound();
            $this->postJson($this->tasksPath($organization, $project), [
                'title' => 'Denied task',
                'status' => 'todo',
                'priority' => 'low',
            ])->assertNotFound();
            $this->patchJson($path, ['title' => 'Denied update'])->assertNotFound();
            $this->deleteJson($path)->assertNotFound();
        }

        $this->assertDatabaseCount('tasks', 1);
        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'project_id' => $project->id,
            'created_by' => $owner->id,
            'title' => 'Inactive requester protected task',
            'status' => 'todo',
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

    private function createTask(Project $project, User $creator, array $overrides = []): Task
    {
        return Task::factory()->create(array_merge([
            'project_id' => $project->id,
            'created_by' => $creator->id,
            'title' => 'Test task',
            'description' => 'Task description',
            'status' => 'todo',
            'priority' => 'medium',
            'estimated_hours' => 2,
            'start_date' => '2026-10-01',
            'due_date' => '2026-10-05',
            'completed_at' => null,
        ], $overrides));
    }

    private function tasksPath(Organization $organization, Project $project): string
    {
        return '/api/v1/organizations/'.$organization->id.'/projects/'.$project->id.'/tasks';
    }

    private function taskPath(Organization $organization, Project $project, Task $task): string
    {
        return $this->tasksPath($organization, $project).'/'.$task->id;
    }
}
