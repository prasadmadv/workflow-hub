<?php

namespace Tests\Feature\Api\V1\Clients;

use App\Models\Client;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_and_manager_can_manage_clients(): void
    {
        foreach (['owner', 'manager'] as $role) {
            $user = User::factory()->create();
            $organization = Organization::factory()->create();
            $organization->members()->create([
                'user_id' => $user->id,
                'role' => $role,
                'status' => 'active',
                'joined_at' => now(),
            ]);
            $client = $organization->clients()->create([
                'name' => $role.' existing client',
                'contact_person' => 'Taylor Contact',
                'email' => $role.'@example.test',
                'phone' => '555-0100',
            ]);

            $this->actingAs($user);
            $this->getJson('/api/v1/organizations/'.$organization->id.'/clients')
                ->assertOk()
                ->assertJsonPath('message', 'Clients retrieved successfully')
                ->assertJsonCount(1, 'data');

            $this->getJson('/api/v1/organizations/'.$organization->id.'/clients/'.$client->id)
                ->assertOk()
                ->assertJsonPath('message', 'Client retrieved successfully')
                ->assertJsonPath('data.contact_person', 'Taylor Contact')
                ->assertJsonPath('data.email', $role.'@example.test')
                ->assertJsonPath('data.phone', '555-0100');

            $createResponse = $this->postJson('/api/v1/organizations/'.$organization->id.'/clients', [
                'name' => $role.' new client',
                'email' => $role.'-new@example.test',
            ])
                ->assertCreated()
                ->assertJsonPath('message', 'Client created successfully')
                ->assertJsonPath('data.name', $role.' new client');

            $createdClientId = $createResponse->json('data.id');
            $this->assertDatabaseHas('clients', [
                'id' => $createdClientId,
                'organization_id' => $organization->id,
                'name' => $role.' new client',
            ]);

            $this->patchJson('/api/v1/organizations/'.$organization->id.'/clients/'.$createdClientId, [
                'name' => $role.' updated client',
                'phone' => '555-0101',
            ])
                ->assertOk()
                ->assertJsonPath('message', 'Client updated successfully')
                ->assertJsonPath('data.name', $role.' updated client')
                ->assertJsonPath('data.phone', '555-0101');

            $this->assertDatabaseHas('clients', [
                'id' => $createdClientId,
                'organization_id' => $organization->id,
                'name' => $role.' updated client',
                'phone' => '555-0101',
            ]);

            $this->deleteJson('/api/v1/organizations/'.$organization->id.'/clients/'.$createdClientId)
                ->assertOk()
                ->assertJsonPath('message', 'Client deleted successfully');

            $this->assertDatabaseMissing('clients', [
                'id' => $createdClientId,
            ]);
        }
    }

    public function test_active_member_can_view_client_contact_details_but_cannot_write(): void
    {
        $member = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $member->id,
            'role' => 'member',
            'status' => 'active',
            'joined_at' => now(),
        ]);
        $client = $organization->clients()->create([
            'name' => 'Member visible client',
            'contact_person' => 'Jordan Contact',
            'email' => 'jordan@example.test',
            'phone' => '555-0110',
        ]);

        $this->actingAs($member);
        $this->getJson('/api/v1/organizations/'.$organization->id.'/clients')
            ->assertOk()
            ->assertJsonPath('data.0.contact_person', 'Jordan Contact')
            ->assertJsonPath('data.0.email', 'jordan@example.test')
            ->assertJsonPath('data.0.phone', '555-0110');

        $this->getJson('/api/v1/organizations/'.$organization->id.'/clients/'.$client->id)
            ->assertOk()
            ->assertJsonPath('data.contact_person', 'Jordan Contact')
            ->assertJsonPath('data.email', 'jordan@example.test')
            ->assertJsonPath('data.phone', '555-0110');

        $this->postJson('/api/v1/organizations/'.$organization->id.'/clients', [
            'name' => 'Denied client',
        ])->assertForbidden();

        $this->patchJson('/api/v1/organizations/'.$organization->id.'/clients/'.$client->id, [
            'name' => 'Unauthorized update',
        ])->assertForbidden();

        $this->deleteJson('/api/v1/organizations/'.$organization->id.'/clients/'.$client->id)
            ->assertForbidden();

        $this->assertDatabaseHas('clients', [
            'id' => $client->id,
            'organization_id' => $organization->id,
            'name' => 'Member visible client',
        ]);
        $this->assertDatabaseCount('clients', 1);
    }

    public function test_guest_receives_unauthorized_for_client_endpoints(): void
    {
        $organization = Organization::factory()->create();
        $client = $organization->clients()->create(['name' => 'Guest protected client']);
        $path = '/api/v1/organizations/'.$organization->id.'/clients';

        $this->getJson($path)->assertUnauthorized();
        $this->getJson($path.'/'.$client->id)->assertUnauthorized();
        $this->postJson($path, ['name' => 'Guest client'])->assertUnauthorized();
        $this->patchJson($path.'/'.$client->id, ['name' => 'Guest update'])->assertUnauthorized();
        $this->deleteJson($path.'/'.$client->id)->assertUnauthorized();

        $this->assertDatabaseHas('clients', [
            'id' => $client->id,
            'name' => 'Guest protected client',
        ]);
        $this->assertDatabaseCount('clients', 1);
    }

    public function test_invited_and_suspended_members_cannot_access_clients(): void
    {
        $organization = Organization::factory()->create();
        $client = $organization->clients()->create(['name' => 'Inactive member protected client']);

        foreach (['invited', 'suspended'] as $status) {
            $user = User::factory()->create();
            $organization->members()->create([
                'user_id' => $user->id,
                'role' => 'member',
                'status' => $status,
                'joined_at' => $status === 'invited' ? null : now(),
            ]);

            $this->actingAs($user);
            $path = '/api/v1/organizations/'.$organization->id.'/clients';

            $this->getJson($path)->assertNotFound();
            $this->getJson($path.'/'.$client->id)->assertNotFound();
            $this->postJson($path, ['name' => 'Denied client'])->assertNotFound();
            $this->patchJson($path.'/'.$client->id, ['name' => 'Denied update'])->assertNotFound();
            $this->deleteJson($path.'/'.$client->id)->assertNotFound();
        }

        $this->assertDatabaseHas('clients', [
            'id' => $client->id,
            'organization_id' => $organization->id,
            'name' => 'Inactive member protected client',
        ]);
        $this->assertDatabaseCount('clients', 1);
    }

    public function test_client_listing_only_returns_clients_from_the_active_organization(): void
    {
        $user = User::factory()->create();
        $organization = Organization::factory()->create();
        $otherOrganization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $user->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now(),
        ]);
        $organization->clients()->create(['name' => 'Local client']);
        $otherClient = $otherOrganization->clients()->create(['name' => 'Other tenant client']);

        $this->actingAs($user);
        $this->getJson('/api/v1/organizations/'.$organization->id.'/clients')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Local client')
            ->assertJsonMissing(['name' => 'Other tenant client']);

        $this->assertDatabaseHas('clients', [
            'id' => $otherClient->id,
            'organization_id' => $otherOrganization->id,
        ]);
    }

    public function test_cross_organization_client_ids_are_not_found_for_show_update_or_delete(): void
    {
        $user = User::factory()->create();
        $organization = Organization::factory()->create();
        $otherOrganization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $user->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now(),
        ]);
        $client = $otherOrganization->clients()->create([
            'name' => 'Other organization client',
            'email' => 'other@example.test',
        ]);

        $this->actingAs($user);
        $path = '/api/v1/organizations/'.$organization->id.'/clients/'.$client->id;

        $this->getJson($path)->assertNotFound();
        $this->patchJson($path, ['name' => 'Changed from another organization'])->assertNotFound();
        $this->deleteJson($path)->assertNotFound();

        $this->assertDatabaseHas('clients', [
            'id' => $client->id,
            'organization_id' => $otherOrganization->id,
            'name' => 'Other organization client',
            'email' => 'other@example.test',
        ]);
    }

    public function test_client_validation_and_server_derived_organization_id(): void
    {
        $user = User::factory()->create();
        $organization = Organization::factory()->create();
        $otherOrganization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $user->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now(),
        ]);
        $this->actingAs($user);
        $path = '/api/v1/organizations/'.$organization->id.'/clients';

        $this->postJson($path, [])->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->postJson($path, ['name' => 123])->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->postJson($path, [
            'name' => 'Invalid email client',
            'email' => 'not-an-email',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email']);
        $this->postJson($path, [
            'name' => 'Invalid phone client',
            'phone' => str_repeat('1', 31),
        ])->assertUnprocessable()->assertJsonValidationErrors(['phone']);
        $this->postJson($path, [
            'name' => 'Organization override client',
            'organization_id' => $otherOrganization->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['organization_id']);

        $createResponse = $this->postJson($path, [
            'name' => 'Server scoped client',
            'contact_person' => null,
            'email' => null,
            'phone' => null,
        ])
            ->assertCreated()
            ->assertJsonPath('message', 'Client created successfully');

        $clientId = $createResponse->json('data.id');
        $this->assertDatabaseHas('clients', [
            'id' => $clientId,
            'organization_id' => $organization->id,
            'name' => 'Server scoped client',
            'contact_person' => null,
            'email' => null,
            'phone' => null,
        ]);

        $this->patchJson($path.'/'.$clientId, [
            'name' => '',
        ])->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->patchJson($path.'/'.$clientId, [
            'name' => str_repeat('a', 256),
        ])->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->patchJson($path.'/'.$clientId, [])
            ->assertOk()
            ->assertJsonPath('data.name', 'Server scoped client');

        $this->patchJson($path.'/'.$clientId, [
            'organization_id' => $otherOrganization->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['organization_id']);

        $this->assertDatabaseHas('clients', [
            'id' => $clientId,
            'organization_id' => $organization->id,
        ]);
        $this->assertDatabaseCount('clients', 1);
    }

    public function test_duplicate_client_emails_are_allowed(): void
    {
        $user = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $user->id,
            'role' => 'manager',
            'status' => 'active',
            'joined_at' => now(),
        ]);
        $path = '/api/v1/organizations/'.$organization->id.'/clients';
        $this->actingAs($user);

        $this->postJson($path, [
            'name' => 'First duplicate email client',
            'email' => 'shared@example.test',
        ])->assertCreated();
        $this->postJson($path, [
            'name' => 'Second duplicate email client',
            'email' => 'shared@example.test',
        ])->assertCreated();

        $this->assertDatabaseCount('clients', 2);
        $this->assertDatabaseHas('clients', [
            'organization_id' => $organization->id,
            'name' => 'First duplicate email client',
            'email' => 'shared@example.test',
        ]);
        $this->assertDatabaseHas('clients', [
            'organization_id' => $organization->id,
            'name' => 'Second duplicate email client',
            'email' => 'shared@example.test',
        ]);
    }

    public function test_client_referenced_by_an_active_project_cannot_be_deleted(): void
    {
        [$user, $organization] = $this->createOwnerOrganization();
        $project = Project::factory()->clientProject()->create([
            'organization_id' => $organization->id,
        ]);
        $client = $project->client;

        $this->actingAs($user);
        $this->deleteJson('/api/v1/organizations/'.$organization->id.'/clients/'.$client->id)
            ->assertStatus(409)
            ->assertJsonPath('message', 'Client cannot be deleted while projects reference it');

        $this->assertDatabaseHas('clients', [
            'id' => $client->id,
            'organization_id' => $organization->id,
        ]);
        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'client_id' => $client->id,
        ]);
    }

    public function test_client_referenced_by_a_soft_deleted_project_cannot_be_deleted(): void
    {
        [$user, $organization] = $this->createOwnerOrganization();
        $project = Project::factory()->clientProject()->create([
            'organization_id' => $organization->id,
        ]);
        $client = $project->client;
        $project->delete();

        $this->actingAs($user);
        $this->deleteJson('/api/v1/organizations/'.$organization->id.'/clients/'.$client->id)
            ->assertStatus(409)
            ->assertJsonPath('message', 'Client cannot be deleted while projects reference it');

        $this->assertDatabaseHas('clients', [
            'id' => $client->id,
            'organization_id' => $organization->id,
        ]);
        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'client_id' => $client->id,
        ]);
        $this->assertTrue($project->fresh()->trashed());
    }

    private function createOwnerOrganization(): array
    {
        $user = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->create([
            'user_id' => $user->id,
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now(),
        ]);

        return [$user, $organization];
    }
}
