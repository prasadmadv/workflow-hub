<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Organization;
use App\Models\OrganizationMember;

class OrganizationPolicy
{
    private function getActiveMembership(User $user, Organization $organization): ?OrganizationMember
    {
        return $user->organizationMemberships()
            ->where('organization_id', $organization->id)
            ->where('status', 'active')
            ->first();
    }

    // Owner, Manager, Member
    public function view(User $user, Organization $organization): bool
    {
        $membership = $this->getActiveMembership($user, $organization);
        return $membership !== null &&
            in_array($membership->role, ['owner', 'manager', 'member'], true);
    }

    // Owner, Manager
    public function update(User $user, Organization $organization): bool
    {
        $membership = $this->getActiveMembership($user, $organization);
        return $membership !== null &&
            in_array($membership->role, ['owner', 'manager'], true);
    }

    // Owner, Manager
    public function viewMembers(User $user, Organization $organization): bool
    {
        $membership = $this->getActiveMembership($user, $organization);
        return $membership !== null &&
            in_array($membership->role, ['owner', 'manager'], true);
    }

    // Owner, Manager
    public function inviteMembers(User $user, Organization $organization): bool
    {
        $membership = $this->getActiveMembership($user, $organization);
        return $membership !== null &&
            in_array($membership->role, ['owner', 'manager'], true);
    }

    // Owner
    public function transferOwnership(User $user, Organization $organization): bool
    {
        $membership = $this->getActiveMembership($user, $organization);
        return $membership !== null &&
            in_array($membership->role, ['owner'], true);
    }

}
