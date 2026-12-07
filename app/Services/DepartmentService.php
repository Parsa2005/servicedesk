<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Department;
use App\Models\User;

class DepartmentService
{
    protected function isCompanyManager(User $user): bool
    {
        return $user->roles()->where('slug', 'company-manager')->exists();
    }

    public function getPaginatedDepartments(User $authUser)
    {
        $query = Department::with('company')->withCount('users');

        if ($authUser->isCreator()) {
            return $query->latest()->paginate(10);
        }

        if ($this->isCompanyManager($authUser) && $authUser->company) {
            $companyIds = $authUser->company->getDescendantCompanyIds();
            $query->whereIn('company_id', $companyIds);

            return $query->latest()->paginate(10);
        }

        if ($authUser->department_id) {
            $query->where('id', $authUser->department_id);
        } else {
            $query->whereRaw('1 = 0');
        }

        return $query->latest()->paginate(10);
    }

    public function getActiveCompanies(User $authUser)
    {
        if ($authUser->isCreator()) {
            return Company::where('is_active', true)->get();
        }

        if ($this->isCompanyManager($authUser) && $authUser->company) {
            $companyIds = $authUser->company->getDescendantCompanyIds();

            return Company::where('is_active', true)
                ->whereIn('id', $companyIds)
                ->get();
        }

        if ($authUser->company_id) {
            return Company::where('is_active', true)
                ->where('id', $authUser->company_id)
                ->get();
        }

        return collect();
    }

    public function createDepartment(array $data): Department
    {
        return Department::create($data);
    }

    public function updateDepartment(Department $department, array $data): bool
    {
        return $department->update($data);
    }

    public function deleteDepartment(Department $department): bool
    {
        return $department->delete();
    }
}