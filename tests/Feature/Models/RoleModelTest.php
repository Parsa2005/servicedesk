<?php

namespace Tests\Feature\Models;

use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleModelTest extends TestCase
{
    use RefreshDatabase;

    private function createRoleGraph(): array
    {
        $company = Company::factory()->create();
        $permission = Permission::create([
            'name' => 'مشاهده داشبورد',
            'slug' => 'dashboard.view',
        ]);
        $user = User::factory()->create(['company_id' => $company->id]);

        $role = Role::create([
            'company_id' => $company->id,
            'name'       => 'مدیر عملیات',
            'slug'       => 'ops-manager',
        ]);

        $role->permissions()->attach($permission->id);
        $role->users()->attach($user->id);

        return compact('company', 'permission', 'user', 'role');
    }

    public function test_role_generates_non_empty_id(): void
    {
        ['role' => $role] = $this->createRoleGraph();

        $this->assertNotEmpty($role->id);
    }

    public function test_role_belongs_to_company(): void
    {
        ['company' => $company, 'role' => $role] = $this->createRoleGraph();

        $this->assertTrue($role->company->is($company));
    }

    public function test_role_belongs_to_many_permissions(): void
    {
        ['permission' => $permission, 'role' => $role] = $this->createRoleGraph();

        $this->assertTrue($role->permissions->contains('id', $permission->id));
    }

    public function test_role_belongs_to_many_users(): void
    {
        ['user' => $user, 'role' => $role] = $this->createRoleGraph();

        $this->assertTrue($role->users->contains('id', $user->id));
    }
}