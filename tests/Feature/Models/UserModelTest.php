<?php

namespace Tests\Feature\Models;

use App\Models\Company;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_relationships_and_creator_flag(): void
    {
        $company = Company::factory()->create();
        $department = Department::create([
            'company_id' => $company->id,
            'name'       => 'پشتیبانی',
            'slug'       => 'support-' . uniqid(),
        ]);

        $creator = User::factory()->create([
            'level'         => 'creator',
            'company_id'    => $company->id,
            'department_id' => $department->id,
        ]);

        $role = Role::create([
            'company_id' => $company->id,
            'name'       => 'مدیر',
            'slug'       => 'manager-' . uniqid(),
        ]);

        $creator->roles()->attach($role->id);

        $this->assertTrue($creator->isCreator());
        $this->assertTrue($creator->company->is($company));
        $this->assertTrue($creator->department->is($department));
        $this->assertTrue($creator->roles->contains('id', $role->id));
    }

    public function test_has_permission_respects_level_creator_and_role_permissions(): void
    {
        $company = Company::factory()->create();

        $permission = Permission::create([
            'name' => 'ویرایش تیکت',
            'slug' => 'tickets.edit',
        ]);

        $roleWithPermission = Role::create([
            'company_id' => $company->id,
            'name'       => 'ادمین مجاز',
            'slug'       => 'admin-allowed-' . uniqid(),
        ]);
        $roleWithPermission->permissions()->attach($permission->id);

        $roleWithoutPermission = Role::create([
            'company_id' => $company->id,
            'name'       => 'ادمین بدون مجوز',
            'slug'       => 'admin-empty-' . uniqid(),
        ]);

        $creator = User::factory()->create([
            'level'      => 'creator',
            'company_id' => $company->id,
        ]);

        $regularUser = User::factory()->create([
            'level'      => 'user',
            'company_id' => $company->id,
        ]);
        $regularUser->roles()->attach($roleWithPermission->id);

        $adminWithPerm = User::factory()->create([
            'level'      => 'admin',
            'company_id' => $company->id,
        ]);
        $adminWithPerm->roles()->attach($roleWithPermission->id);

        $adminWithoutPerm = User::factory()->create([
            'level'      => 'admin',
            'company_id' => $company->id,
        ]);
        $adminWithoutPerm->roles()->attach($roleWithoutPermission->id);

        $this->assertTrue($creator->hasPermission('any.random.permission'));
        $this->assertFalse($regularUser->hasPermission('tickets.edit'));
        $this->assertTrue($adminWithPerm->hasPermission('tickets.edit'));
        $this->assertFalse($adminWithPerm->hasPermission('tickets.delete'));
        $this->assertFalse($adminWithoutPerm->hasPermission('tickets.edit'));
    }
}