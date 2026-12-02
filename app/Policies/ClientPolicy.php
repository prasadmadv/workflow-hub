<?php

namespace App\Policies;

use App\Models\Client;
use App\Models\User;
use App\Models\Organization;
use App\Models\OrganizationMember;

class ClientPolicy
{
    private function getActiveMembership(User $user, Organization $organization): ?OrganizationMember
    {
        return $user->organizationMemberships()
            ->where('organization_id', $organization->id)
            ->where('status', 'active')
            ->first();
    }

    // Owner, Manager, Member
    public function view(User $user, Client $client): bool
    {
        $membership = $this->getActiveMembership($user, $client->organization);
        return $membership !== null &&
            in_array($membership->role, ['owner', 'manager', 'member'], true);
    }

    // Owner, Manager
    public function create(User $user, Organization $organization): bool
    {
        $membership = $this->getActiveMembership($user, $organization);
        return $membership !== null &&
            in_array($membership->role, ['owner', 'manager'], true);
    }

    // Owner, Manager
    public function update(User $user, Client $client): bool
    {
        $membership = $this->getActiveMembership($user, $client->organization);
        return $membership !== null &&
            in_array($membership->role, ['owner', 'manager'], true);
    }

    // Owner, Manager
    public function delete(User $user, Client $client): bool
    {
        $membership = $this->getActiveMembership($user, $client->organization);
        return $membership !== null &&
            in_array($membership->role, ['owner', 'manager'], true);
    }

}
