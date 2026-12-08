<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;

class RoleService
{
    public function getAllowedCompanyIds(User $authUser): ?array
    {
        if ($authUser->isCreator()) {
            return null;
        }

        if (!$authUser->company_id) {
            return [];
        }

        if ($authUser->company && method_exists($authUser->company, 'getDescendantCompanyIds')) {
            return array_map('intval', $authUser->company->getDescendantCompanyIds());
        }

        return [(int) $authUser->company_id];
    }

    public function getPaginatedRoles(Request $request, User $authUser, int $perPage = 10)
    {
        $query = Role::with(['company', 'permissions'])->withCount('permissions', 'users');

        if ($authUser->isCreator()) {
            if ($request->filled('company_id')) {
                if ($request->input('company_id') === 'global') {
                    $query->whereNull('company_id');
                } else {
                    $query->where('company_id', $request->company_id);
                }
            }

            return $query->latest()->paginate($perPage)->withQueryString();
        }

        $allowedCompanyIds = $this->getAllowedCompanyIds($authUser);
        $query->whereIn('company_id', $allowedCompanyIds);

        if ($request->filled('company_id')) {
            $selectedCompanyId = (int) $request->company_id;
            if (in_array($selectedCompanyId, $allowedCompanyIds, true)) {
                $query->where('company_id', $selectedCompanyId);
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        return $query->latest()->paginate($perPage)->withQueryString();
    }

    public function getCompaniesForForm(User $authUser)
    {
        if ($authUser->isCreator()) {
            return Company::orderBy('name')->get();
        }

        $allowedCompanyIds = $this->getAllowedCompanyIds($authUser);

        return Company::whereIn('id', $allowedCompanyIds)->orderBy('name')->get();
    }

    public function getGroupedPermissions()
    {
        return Permission::orderBy('group')->orderBy('name')->get()->groupBy('group');
    }

    public function resolveTargetCompanyId(Request $request, User $authUser, ?Role $role = null): mixed
    {
        if ($authUser->isCreator()) {
            return $request->company_id;
        }

        $allowedCompanyIds = $this->getAllowedCompanyIds($authUser);

        if ($request->filled('company_id')) {
            $requestedCompanyId = (int) $request->company_id;
            if (in_array($requestedCompanyId, $allowedCompanyIds, true)) {
                return $requestedCompanyId;
            }
        }

        if ($role !== null && in_array((int) $role->company_id, $allowedCompanyIds, true)) {
            return (int) $role->company_id;
        }

        return $authUser->company_id ? (int) $authUser->company_id : null;
    }

    public function createRole(array $data, array $permissionIds = []): Role
    {
        $role = Role::create([
            'name'       => $data['name'],
            'slug'       => $data['slug'],
            'company_id' => $data['company_id'] ?? null,
        ]);

        $role->permissions()->sync($permissionIds);

        return $role;
    }

    public function updateRole(Role $role, array $data, array $permissionIds = []): Role
    {
        $role->update([
            'name'       => $data['name'],
            'slug'       => $data['slug'],
            'company_id' => $data['company_id'] ?? null,
        ]);

        $role->permissions()->sync($permissionIds);

        return $role;
    }

    public function deleteRole(Role $role): void
    {
        $role->permissions()->detach();
        $role->users()->detach();
        $role->delete();
    }
}