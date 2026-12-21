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

    private function createUserWithRelations(): array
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

        return compact('company', 'department', 'creator', 'role');
    }

    private function createPermissionFixture(): array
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

        $creator = User::factory()->create(['level' => 'creator', 'company_id' => $company->id]);
        $regularUser = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);
        $regularUser->roles()->attach($roleWithPermission->id);

        $adminWithPerm = User::factory()->create(['level' => 'admin', 'company_id' => $company->id]);
        $adminWithPerm->roles()->attach($roleWithPermission->id);

        $adminWithoutPerm = User::factory()->create(['level' => 'admin', 'company_id' => $company->id]);
        $adminWithoutPerm->roles()->attach($roleWithoutPermission->id);

        return compact('creator', 'regularUser', 'adminWithPerm', 'adminWithoutPerm');
    }

    public function test_user_is_creator_returns_true_for_creator_level(): void
    {
        ['creator' => $creator] = $this->createUserWithRelations();

        $this->assertTrue($creator->isCreator());
    }

    public function test_user_resolves_company_and_department_relationships(): void
    {
        ['company' => $company, 'department' => $department, 'creator' => $creator] = $this->createUserWithRelations();

        $this->assertTrue($creator->company->is($company));
        $this->assertTrue($creator->department->is($department));
    }

    public function test_user_resolves_roles_relationship(): void
    {
        ['creator' => $creator, 'role' => $role] = $this->createUserWithRelations();

        $this->assertTrue($creator->roles->contains('id', $role->id));
    }

    public function test_creator_has_any_permission(): void
    {
        ['creator' => $creator] = $this->createPermissionFixture();

        $this->assertTrue($creator->hasPermission('any.random.permission'));
    }

    public function test_regular_user_does_not_have_role_permission(): void
    {
        ['regularUser' => $regularUser] = $this->createPermissionFixture();

        $this->assertFalse($regularUser->hasPermission('tickets.edit'));
    }

    public function test_admin_with_role_has_assigned_permission(): void
    {
        ['adminWithPerm' => $adminWithPerm] = $this->createPermissionFixture();

        $this->assertTrue($adminWithPerm->hasPermission('tickets.edit'));
    }

    public function test_admin_with_role_lacks_unassigned_permission(): void
    {
        ['adminWithPerm' => $adminWithPerm] = $this->createPermissionFixture();

        $this->assertFalse($adminWithPerm->hasPermission('tickets.delete'));
    }

    public function test_admin_without_permission_in_role_lacks_permission(): void
    {
        ['adminWithoutPerm' => $adminWithoutPerm] = $this->createPermissionFixture();

        $this->assertFalse($adminWithoutPerm->hasPermission('tickets.edit'));
    }
}