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

    public function test_role_uses_uuid_and_resolves_company_permissions_and_users(): void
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

        $this->assertNotEmpty($role->id);
        $this->assertTrue($role->company->is($company));
        $this->assertTrue($role->permissions->contains('id', $permission->id));
        $this->assertTrue($role->users->contains('id', $user->id));
    }
}