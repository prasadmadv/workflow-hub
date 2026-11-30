<?php

namespace App\Policies;

use App\Models\OrganizationMember;
use App\Models\User;

class OrganizationMemberPolicy
{

    private function getActiveMembership(User $user, OrganizationMember $membership): ?OrganizationMember
    {
        return $user->organizationMemberships()
            ->where('organization_id', $membership->organization_id)
            ->where('status', 'active')
            ->first();
    }

    public function remove(User $user, OrganizationMember $membership): bool
    {
        $actorMembership = $this->getActiveMembership($user, $membership);
        return $actorMembership !== null
            && in_array($actorMembership->role, ['owner', 'manager'], true)
            && $membership->role === 'member';
    }

    public function suspend(User $user, OrganizationMember $membership): bool
    {
        $actorMembership = $this->getActiveMembership($user, $membership);
        return $actorMembership !== null
            && in_array($actorMembership->role, ['owner', 'manager'], true)
            && $membership->role === 'member';
    }

    public function reactivate(User $user, OrganizationMember $membership): bool
    {
        $actorMembership = $this->getActiveMembership($user, $membership);
        return $actorMembership !== null
            && in_array($actorMembership->role, ['owner', 'manager'], true)
            && $membership->role === 'member';
    }
}
