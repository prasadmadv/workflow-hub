<?php

namespace Tests\Feature\Api\V1\Tasks;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskCommentManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_project_member_can_create_a_comment_for_the_route_task_as_the_authenticated_author(): void
    {
        [$organization, $project, $task, $owner] = $this->createTaskContext();
        $member = User::factory()->create();
        $this->createMembership($organization, $member, 'member');
        $project->members()->attach($member->id);
        $otherTask = $this->createTask($project, $owner, ['title' => 'Unrelated task']);
        $spoofedAuthor = User::factory()->create();

        $this->actingAs($member);
        $response = $this->postJson($this->commentsPath($organization, $project, $task), [
            'body' => 'The implementation is ready for review',
            'task_id' => $otherTask->id,
            'user_id' => $spoofedAuthor->id,
        ])
            ->assertCreated()
            ->assertJsonPath('message', 'Task comment created successfully')
            ->assertJsonPath('data.task_id', $task->id)
            ->assertJsonPath('data.user_id', $member->id)
            ->assertJsonPath('data.author.id', $member->id)
            ->assertJsonPath('data.author.name', $member->name)
            ->assertJsonPath('data.body', 'The implementation is ready for review')
            ->assertJsonStructure([
                'message',
                'data' => ['id', 'task_id', 'user_id', 'author' => ['id', 'name'], 'body', 'created_at', 'updated_at'],
            ])
            ->assertJsonMissing(['email' => $member->email]);

        $this->assertDatabaseHas('task_comments', [
            'id' => $response->json('data.id'),
            'task_id' => $task->id,
            'user_id' => $member->id,
            'body' => 'The implementation is ready for review',
            'deleted_at' => null,
        ]);
        $this->assertDatabaseMissing('task_comments', [
            'task_id' => $otherTask->id,
            'user_id' => $spoofedAuthor->id,
        ]);
    }

    public function test_active_project_members_can_list_paginated_comments_oldest_first_without_soft_deleted_comments(): void
    {
        [$organization, $project, $task, $owner] = $this->createTaskContext();
        $member = User::factory()->create();
        $this->createMembership($organization, $member, 'member');
        $project->members()->attach($member->id);

        $deletedComment = $this->createComment($task, $owner, [
            'body' => 'Deleted older comment',
            'created_at' => now()->subMinute(),
            'updated_at' => now()->subMinute(),
        ]);
        $deletedComment->delete();

        $comments = [];
        for ($index = 0; $index < 17; $index++) {
            $comments[] = $this->createComment($task, $owner, [
                'body' => 'Visible comment '.$index,
                'created_at' => now()->addMinutes($index),
                'updated_at' => now()->addMinutes($index),
            ]);
        }

        $this->actingAs($member);
        $firstPage = $this->getJson($this->commentsPath($organization, $project, $task))
            ->assertOk()
            ->assertJsonPath('message', 'Task comments retrieved successfully')
            ->assertJsonCount(15, 'data')
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('meta.total', 17)
            ->assertJsonStructure([
                'message',
                'data' => [[
                    'id', 'task_id', 'user_id', 'author' => ['id', 'name'], 'body', 'created_at', 'updated_at',
                ]],
                'links' => ['first', 'last', 'prev', 'next'],
                'meta' => ['current_page', 'per_page', 'total'],
            ]);

        $secondPage = $this->getJson($this->commentsPath($organization, $project, $task).'?page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.total', 17);

        $this->assertNotContains(
            $deletedComment->id,
            array_column($firstPage->json('data'), 'id')
        );
        $this->assertNotContains(
            $deletedComment->id,
            array_column($secondPage->json('data'), 'id')
        );

        $returnedIds = array_merge(
            array_column($firstPage->json('data'), 'id'),
            array_column($secondPage->json('data'), 'id')
        );
        $this->assertSame(array_map(fn (TaskComment $comment) => $comment->id, $comments), $returnedIds);
        $this->assertDatabaseHas('task_comments', [
            'id' => $deletedComment->id,
            'task_id' => $task->id,
            'user_id' => $owner->id,
        ]);
        $this->assertNotNull($deletedComment->fresh()->deleted_at);
    }

    public function test_author_can_update_their_own_comment(): void
    {
        [$organization, $project, $task] = $this->createTaskContext();
        $author = User::factory()->create();
        $this->createMembership($organization, $author, 'member');
        $project->members()->attach($author->id);
        $otherTask = $this->createTask($project, $author);
        $comment = $this->createComment($task, $author, ['body' => 'Original body']);

        $this->actingAs($author);
        $this->patchJson($this->commentPath($organization, $project, $task, $comment), [
            'body' => 'Edited by author',
            'task_id' => $otherTask->id,
            'user_id' => User::factory()->create()->id,
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Task comment updated successfully')
            ->assertJsonPath('data.id', $comment->id)
            ->assertJsonPath('data.task_id', $task->id)
            ->assertJsonPath('data.user_id', $author->id)
            ->assertJsonPath('data.body', 'Edited by author');

        $this->assertDatabaseHas('task_comments', [
            'id' => $comment->id,
            'task_id' => $task->id,
            'user_id' => $author->id,
            'body' => 'Edited by author',
            'deleted_at' => null,
        ]);
        $this->assertDatabaseMissing('task_comments', [
            'id' => $comment->id,
            'task_id' => $otherTask->id,
        ]);
    }

    public function test_author_can_soft_delete_their_own_comment_and_the_record_is_retained(): void
    {
        [$organization, $project, $task] = $this->createTaskContext();
        $author = User::factory()->create();
        $this->createMembership($organization, $author, 'member');
        $project->members()->attach($author->id);
        $comment = $this->createComment($task, $author, ['body' => 'Remove this comment']);

        $this->actingAs($author);
        $this->deleteJson($this->commentPath($organization, $project, $task, $comment))
            ->assertOk()
            ->assertJsonPath('message', 'Task comment deleted successfully');

        $this->assertSoftDeleted('task_comments', [
            'id' => $comment->id,
            'task_id' => $task->id,
            'user_id' => $author->id,
        ]);
        $this->assertDatabaseHas('task_comments', [
            'id' => $comment->id,
            'body' => 'Remove this comment',
        ]);
        $this->getJson($this->commentsPath($organization, $project, $task))
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonMissing(['id' => $comment->id]);
        $this->patchJson($this->commentPath($organization, $project, $task, $comment), [
            'body' => 'Cannot update a deleted comment',
        ])
            ->assertNotFound();
        $this->deleteJson($this->commentPath($organization, $project, $task, $comment))
            ->assertNotFound();
    }

    public function test_owner_and_manager_can_moderate_another_users_comment_without_project_membership(): void
    {
        [$organization, $project, $task] = $this->createTaskContext();
        $owner = User::factory()->create();
        $manager = User::factory()->create();
        $author = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $this->createMembership($organization, $manager, 'manager');
        $this->createMembership($organization, $author, 'member');
        $project->members()->attach($author->id);
        $ownerComment = $this->createComment($task, $author, ['body' => 'Owner will moderate']);
        $managerComment = $this->createComment($task, $author, ['body' => 'Manager will moderate']);

        $this->actingAs($owner);
        $this->patchJson($this->commentPath($organization, $project, $task, $ownerComment), [
            'body' => 'Moderated by owner',
        ])
            ->assertOk()
            ->assertJsonPath('data.body', 'Moderated by owner');

        $this->actingAs($manager);
        $this->deleteJson($this->commentPath($organization, $project, $task, $managerComment))
            ->assertOk()
            ->assertJsonPath('message', 'Task comment deleted successfully');

        $this->assertDatabaseHas('task_comments', [
            'id' => $ownerComment->id,
            'user_id' => $author->id,
            'body' => 'Moderated by owner',
            'deleted_at' => null,
        ]);
        $this->assertSoftDeleted('task_comments', [
            'id' => $managerComment->id,
            'user_id' => $author->id,
        ]);
        $this->assertDatabaseMissing('project_members', [
            'project_id' => $project->id,
            'user_id' => $owner->id,
        ]);
        $this->assertDatabaseMissing('project_members', [
            'project_id' => $project->id,
            'user_id' => $manager->id,
        ]);
    }

    public function test_member_cannot_moderate_another_members_comment(): void
    {
        [$organization, $project, $task] = $this->createTaskContext();
        $member = User::factory()->create();
        $author = User::factory()->create();
        $this->createMembership($organization, $member, 'member');
        $this->createMembership($organization, $author, 'member');
        $project->members()->attach([$member->id, $author->id]);
        $comment = $this->createComment($task, $author, ['body' => 'Protected comment']);

        $this->actingAs($member);
        $this->patchJson($this->commentPath($organization, $project, $task, $comment), [
            'body' => 'Unauthorized edit',
        ])->assertForbidden();
        $this->deleteJson($this->commentPath($organization, $project, $task, $comment))
            ->assertForbidden();

        $this->assertDatabaseHas('task_comments', [
            'id' => $comment->id,
            'task_id' => $task->id,
            'user_id' => $author->id,
            'body' => 'Protected comment',
            'deleted_at' => null,
        ]);
    }

    public function test_ordinary_member_needs_active_project_membership_for_comment_access(): void
    {
        [$organization, $project, $task, $owner] = $this->createTaskContext();
        $member = User::factory()->create();
        $author = User::factory()->create();
        $this->createMembership($organization, $member, 'member');
        $this->createMembership($organization, $author, 'member');
        $project->members()->attach($author->id);
        $comment = $this->createComment($task, $author, ['body' => 'Still unchanged']);

        $this->actingAs($member);
        $this->getJson($this->commentsPath($organization, $project, $task))->assertForbidden();
        $this->postJson($this->commentsPath($organization, $project, $task), [
            'body' => 'Member without project assignment',
        ])->assertForbidden();
        $this->patchJson($this->commentPath($organization, $project, $task, $comment), [
            'body' => 'Unauthorized edit',
        ])->assertForbidden();
        $this->deleteJson($this->commentPath($organization, $project, $task, $comment))
            ->assertForbidden();

        $this->assertDatabaseHas('task_comments', [
            'id' => $comment->id,
            'task_id' => $task->id,
            'user_id' => $author->id,
            'body' => 'Still unchanged',
            'deleted_at' => null,
        ]);
        $this->assertDatabaseCount('task_comments', 1);
        $this->assertDatabaseHas('users', ['id' => $owner->id]);
    }

    public function test_former_project_member_cannot_access_their_own_comment(): void
    {
        [$organization, $project, $task] = $this->createTaskContext();
        $formerMember = User::factory()->create();
        $this->createMembership($organization, $formerMember, 'member');
        $project->members()->attach($formerMember->id);
        $comment = $this->createComment($task, $formerMember, ['body' => 'Preserve former member history']);
        $project->members()->detach($formerMember->id);

        $this->actingAs($formerMember);
        $this->getJson($this->commentsPath($organization, $project, $task))->assertForbidden();
        $this->postJson($this->commentsPath($organization, $project, $task), [
            'body' => 'Former project member comment',
        ])->assertForbidden();
        $this->patchJson($this->commentPath($organization, $project, $task, $comment), [
            'body' => 'Former member edit',
        ])->assertForbidden();
        $this->deleteJson($this->commentPath($organization, $project, $task, $comment))
            ->assertForbidden();

        $this->assertDatabaseHas('task_comments', [
            'id' => $comment->id,
            'task_id' => $task->id,
            'user_id' => $formerMember->id,
            'body' => 'Preserve former member history',
            'deleted_at' => null,
        ]);
    }

    public function test_inactive_organization_members_cannot_access_comments(): void
    {
        [$organization, $project, $task, $owner] = $this->createTaskContext();
        $author = User::factory()->create();
        $this->createMembership($organization, $author, 'member');
        $project->members()->attach($author->id);
        $comment = $this->createComment($task, $author, ['body' => 'Historical body']);

        foreach (['invited', 'suspended', 'none'] as $status) {
            $requester = User::factory()->create();
            if ($status !== 'none') {
                $this->createMembership($organization, $requester, 'member', $status);
                $project->members()->attach($requester->id);
            }

            $this->actingAs($requester);
            $this->getJson($this->commentsPath($organization, $project, $task))->assertNotFound();
            $this->postJson($this->commentsPath($organization, $project, $task), [
                'body' => 'Denied comment',
            ])->assertNotFound();
            $this->patchJson($this->commentPath($organization, $project, $task, $comment), [
                'body' => 'Denied edit',
            ])->assertNotFound();
            $this->deleteJson($this->commentPath($organization, $project, $task, $comment))
                ->assertNotFound();
        }

        $this->assertDatabaseHas('task_comments', [
            'id' => $comment->id,
            'task_id' => $task->id,
            'user_id' => $author->id,
            'body' => 'Historical body',
            'deleted_at' => null,
        ]);
        $this->assertDatabaseHas('users', ['id' => $owner->id]);
    }

    public function test_guests_receive_unauthorized_for_all_comment_endpoints(): void
    {
        [$organization, $project, $task, $owner] = $this->createTaskContext();
        $comment = $this->createComment($task, $owner, ['body' => 'Guest protected comment']);
        $commentsPath = $this->commentsPath($organization, $project, $task);
        $commentPath = $this->commentPath($organization, $project, $task, $comment);

        $this->getJson($commentsPath)->assertUnauthorized();
        $this->postJson($commentsPath, ['body' => 'Guest comment'])->assertUnauthorized();
        $this->patchJson($commentPath, ['body' => 'Guest edit'])->assertUnauthorized();
        $this->deleteJson($commentPath)->assertUnauthorized();

        $this->assertDatabaseHas('task_comments', [
            'id' => $comment->id,
            'body' => 'Guest protected comment',
            'deleted_at' => null,
        ]);
        $this->assertDatabaseCount('task_comments', 1);
    }

    public function test_comment_routes_cannot_cross_organization_project_task_or_comment_boundaries(): void
    {
        [$organization, $project, $task, $owner] = $this->createTaskContext();
        $otherOrganization = Organization::factory()->create();
        $otherProject = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $foreignProject = Project::factory()->internalProject()->create([
            'organization_id' => $otherOrganization->id,
        ]);
        $otherProjectTask = $this->createTask($otherProject, $owner);
        $foreignTask = $this->createTask($foreignProject, $owner);
        $comment = $this->createComment($task, $owner, ['body' => 'In-scope comment']);
        $otherProjectComment = $this->createComment($otherProjectTask, $owner, ['body' => 'Other project comment']);
        $foreignComment = $this->createComment($foreignTask, $owner, ['body' => 'Foreign organization comment']);

        $this->actingAs($owner);
        $this->getJson($this->commentsPath($organization, $project, $otherProjectTask))
            ->assertNotFound();
        $this->getJson($this->commentsPath($organization, $foreignProject, $foreignTask))
            ->assertNotFound();
        $this->getJson($this->commentsPath($organization, $project, $foreignTask))
            ->assertNotFound();
        $this->patchJson($this->commentPath($organization, $project, $task, $otherProjectComment), [
            'body' => 'Cross-task edit',
        ])->assertNotFound();
        $this->deleteJson($this->commentPath($organization, $project, $task, $foreignComment))
            ->assertNotFound();
        $this->patchJson($this->commentPath($organization, $foreignProject, $foreignTask, $comment), [
            'body' => 'Cross-organization edit',
        ])->assertNotFound();

        $this->assertDatabaseHas('task_comments', [
            'id' => $comment->id,
            'body' => 'In-scope comment',
            'deleted_at' => null,
        ]);
        $this->assertDatabaseHas('task_comments', [
            'id' => $otherProjectComment->id,
            'body' => 'Other project comment',
            'deleted_at' => null,
        ]);
        $this->assertDatabaseHas('task_comments', [
            'id' => $foreignComment->id,
            'body' => 'Foreign organization comment',
            'deleted_at' => null,
        ]);
        $this->assertDatabaseCount('task_comments', 3);
    }

    public function test_comment_body_validation_rejects_missing_empty_non_string_and_over_limit_values(): void
    {
        [$organization, $project, $task, $owner] = $this->createTaskContext();
        $comment = $this->createComment($task, $owner, ['body' => 'Existing body']);
        $this->actingAs($owner);
        $path = $this->commentsPath($organization, $project, $task);

        foreach ([
            [],
            ['body' => ''],
            ['body' => ['not', 'a', 'string']],
            ['body' => str_repeat('x', 5001)],
        ] as $payload) {
            $this->postJson($path, $payload)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('body');
        }

        $commentPath = $this->commentPath($organization, $project, $task, $comment);
        $this->patchJson($commentPath, ['body' => str_repeat('x', 5000)])
            ->assertOk()
            ->assertJsonPath('data.body', str_repeat('x', 5000));

        foreach ([
            ['body' => ''],
            ['body' => ['not', 'a', 'string']],
            ['body' => str_repeat('x', 5001)],
        ] as $payload) {
            $this->patchJson($commentPath, $payload)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('body');
        }

        $this->assertDatabaseCount('task_comments', 1);
        $this->assertDatabaseHas('task_comments', [
            'id' => $comment->id,
            'body' => str_repeat('x', 5000),
            'deleted_at' => null,
        ]);
    }

    private function createTaskContext(): array
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create();
        $this->createMembership($organization, $owner, 'owner');
        $project = Project::factory()->internalProject()->create([
            'organization_id' => $organization->id,
        ]);
        $task = $this->createTask($project, $owner);

        return [$organization, $project, $task, $owner];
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
            'title' => 'Comment test task',
            'description' => 'Task description',
            'status' => 'todo',
            'priority' => 'medium',
            'estimated_hours' => 2,
            'start_date' => '2026-11-01',
            'due_date' => '2026-11-10',
            'completed_at' => null,
        ], $overrides));
    }

    private function createComment(Task $task, User $author, array $overrides = []): TaskComment
    {
        return TaskComment::factory()->create(array_merge([
            'task_id' => $task->id,
            'user_id' => $author->id,
            'body' => 'Comment body',
        ], $overrides));
    }

    private function commentsPath(Organization $organization, Project $project, Task $task): string
    {
        return '/api/v1/organizations/'.$organization->id
            .'/projects/'.$project->id.'/tasks/'.$task->id.'/comments';
    }

    private function commentPath(
        Organization $organization,
        Project $project,
        Task $task,
        TaskComment $comment
    ): string {
        return $this->commentsPath($organization, $project, $task).'/'.$comment->id;
    }
}
