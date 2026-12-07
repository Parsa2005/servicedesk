<?php

namespace App\Policies;

use App\Models\Department;
use App\Models\User;

class DepartmentPolicy
{
    protected function isCompanyManager(User $user): bool
    {
        return $user->roles()->where('slug', 'company-manager')->exists();
    }

    protected function canAccessDepartment(User $user, Department $department): bool
    {
        if ($user->isCreator()) {
            return true;
        }

        if ($this->isCompanyManager($user) && $user->company) {
            $allowedCompanyIds = $user->company->getDescendantCompanyIds();

            return in_array((int) $department->company_id, $allowedCompanyIds, true);
        }

        if (!$user->department_id) {
            return false;
        }

        return (int) $department->id === (int) $user->department_id;
    }

    public function viewAny(User $user): bool
    {
        return $user->isCreator()
            || $this->isCompanyManager($user)
            || $user->hasPermission('departments.index')
            || $user->hasPermission('departments.view');
    }

    public function create(User $user): bool
    {
        return $user->isCreator()
            || $this->isCompanyManager($user)
            || $user->hasPermission('departments.create');
    }

    public function update(User $user, Department $department): bool
    {
        if (!$this->canAccessDepartment($user, $department)) {
            return false;
        }

        return $user->isCreator()
            || $this->isCompanyManager($user)
            || $user->hasPermission('departments.edit');
    }

    public function delete(User $user, Department $department): bool
    {
        if (!$this->canAccessDepartment($user, $department)) {
            return false;
        }

        return $user->isCreator()
            || $this->isCompanyManager($user)
            || $user->hasPermission('departments.delete');
    }
}