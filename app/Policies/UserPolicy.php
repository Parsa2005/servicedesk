<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    protected function allowedCompanyIds(User $authUser): array
    {
        if (!$authUser->company_id) {
            return [];
        }

        if ($authUser->company && method_exists($authUser->company, 'getDescendantCompanyIds')) {
            return array_map('intval', $authUser->company->getDescendantCompanyIds());
        }

        return [(int) $authUser->company_id];
    }

    protected function isWithinCompanyHierarchy(User $authUser, User $targetUser): bool
    {
        if ($authUser->isCreator() || $authUser->level === 'creator') {
            return true;
        }

        if (!$targetUser->company_id) {
            return false;
        }

        return in_array((int) $targetUser->company_id, $this->allowedCompanyIds($authUser), true);
    }

    protected function isCompanyManager(User $authUser): bool
    {
        return $authUser->roles()->where('slug', 'company-manager')->exists();
    }

    public function viewAny(User $authUser): bool
    {
        if ($authUser->isCreator() || $authUser->level === 'creator') {
            return true;
        }

        return $this->isCompanyManager($authUser)
            || $authUser->hasPermission('users.index')
            || $authUser->hasPermission('users.view')
            || $authUser->hasPermission('users.edit')
            || $authUser->hasPermission('users.delete');
    }

    public function update(User $authUser, User $targetUser): bool
    {
        if (!$this->isWithinCompanyHierarchy($authUser, $targetUser)) {
            return false;
        }

        if ($authUser->isCreator() || $authUser->level === 'creator') {
            return true;
        }

        return $this->isCompanyManager($authUser)
            || $authUser->hasPermission('users.edit');
    }

    public function delete(User $authUser, User $targetUser): bool
    {
        if ((int) $targetUser->id === (int) $authUser->id) {
            return false;
        }

        if (!$this->isWithinCompanyHierarchy($authUser, $targetUser)) {
            return false;
        }

        if ($authUser->isCreator() || $authUser->level === 'creator') {
            return true;
        }

        return $this->isCompanyManager($authUser)
            || $authUser->hasPermission('users.delete');
    }
}