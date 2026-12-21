<?php

namespace Tests\Feature\Panel;

use App\Models\Company;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class DepartmentAccessTest extends TestCase
{
    use RefreshDatabase;

    private function createCreator(): User
    {
        return User::factory()->create([
            'level' => 'creator',
        ]);
    }

    private function createAdmin(Company $company, ?Department $department = null): User
    {
        return User::factory()->create([
            'level' => 'admin',
            'company_id' => $company->id,
            'department_id' => $department?->id,
        ]);
    }

    private function attachRoleWithPermission(User $user, string $roleSlug, ?string $permissionSlug = null): void
    {
        $role = Role::firstOrCreate(
            ['slug' => $roleSlug],
            ['name' => $roleSlug]
        );

        if ($permissionSlug !== null) {
            $permission = Permission::firstOrCreate(
                ['slug' => $permissionSlug],
                ['name' => $permissionSlug]
            );

            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }

        $user->roles()->syncWithoutDetaching([$role->id]);
    }

    public function test_guest_cannot_access_departments_index(): void
    {
        $response = $this->get(route('panel.departments.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_regular_user_cannot_access_departments_index(): void
    {
        $user = User::factory()->create([
            'level' => 'user',
        ]);

        $response = $this->actingAs($user)->get(route('panel.departments.index'));

        $this->assertContains($response->status(), [403, 302]);
    }

    public function test_creator_can_create_department(): void
    {
        $creator = $this->createCreator();
        $company = Company::factory()->create(['name' => 'Main Company']);

        $response = $this->actingAs($creator)
            ->post(route('panel.departments.store'), [
                'company_id' => $company->id,
                'name' => 'IT Support',
                'slug' => 'it-support-' . Str::random(4),
            ]);

        $response->assertRedirect(route('panel.departments.index'));
        $this->assertDatabaseHas('departments', [
            'company_id' => $company->id,
            'name' => 'IT Support',
        ]);
    }

    public function test_creator_can_update_department(): void
    {
        $creator = $this->createCreator();
        $company = Company::factory()->create(['name' => 'Main Company']);
        $department = Department::factory()->create([
            'company_id' => $company->id,
            'name' => 'IT Support',
        ]);

        $response = $this->actingAs($creator)
            ->put(route('panel.departments.update', $department), [
                'company_id' => $company->id,
                'name' => 'IT Operations',
                'slug' => $department->slug,
            ]);

        $response->assertRedirect(route('panel.departments.index'));
        $this->assertDatabaseHas('departments', [
            'id' => $department->id,
            'name' => 'IT Operations',
        ]);
    }

    public function test_creator_can_delete_department(): void
    {
        $creator = $this->createCreator();
        $company = Company::factory()->create(['name' => 'Main Company']);
        $department = Department::factory()->create([
            'company_id' => $company->id,
            'name' => 'IT Operations',
        ]);

        $response = $this->actingAs($creator)
            ->from(route('panel.departments.index'))
            ->delete(route('panel.departments.destroy', $department));

        $response->assertRedirect(route('panel.departments.index'))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('departments', [
            'id' => $department->id,
        ]);
    }

    public function test_admin_without_permission_cannot_view_departments(): void
    {
        $company = Company::factory()->create();
        $admin = $this->createAdmin($company);

        $response = $this->actingAs($admin)->get(route('panel.departments.index'));

        $response->assertForbidden();
    }

    public function test_admin_with_edit_permission_can_update_own_department(): void
    {
        $company = Company::factory()->create();
        $department = Department::factory()->create([
            'company_id' => $company->id,
            'name' => 'Sales',
        ]);

        $admin = $this->createAdmin($company, $department);
        $this->attachRoleWithPermission($admin, 'dept-admin', 'departments.edit');

        $response = $this->actingAs($admin)
            ->put(route('panel.departments.update', $department), [
                'company_id' => $company->id,
                'name' => 'Sales & Marketing',
                'slug' => $department->slug,
            ]);

        $response->assertRedirect(route('panel.departments.index'));
        $this->assertDatabaseHas('departments', [
            'id' => $department->id,
            'name' => 'Sales & Marketing',
        ]);
    }

    public function test_admin_with_edit_permission_cannot_update_other_department_in_same_company(): void
    {
        $company = Company::factory()->create();
        $ownDepartment = Department::factory()->create([
            'company_id' => $company->id,
            'name' => 'Own Dept',
        ]);
        $otherDepartment = Department::factory()->create([
            'company_id' => $company->id,
            'name' => 'Other Dept',
        ]);

        $admin = $this->createAdmin($company, $ownDepartment);
        $this->attachRoleWithPermission($admin, 'dept-admin', 'departments.edit');

        $response = $this->actingAs($admin)
            ->put(route('panel.departments.update', $otherDepartment), [
                'company_id' => $company->id,
                'name' => 'Hacked Dept',
                'slug' => $otherDepartment->slug,
            ]);

        $response->assertForbidden();
        $this->assertDatabaseHas('departments', [
            'id' => $otherDepartment->id,
            'name' => 'Other Dept',
        ]);
    }

    public function test_admin_with_edit_permission_cannot_update_other_company_department(): void
    {
        $ownCompany = Company::factory()->create(['name' => 'Own Company']);
        $otherCompany = Company::factory()->create(['name' => 'Other Company']);
        $ownDepartment = Department::factory()->create([
            'company_id' => $ownCompany->id,
            'name' => 'Own Dept',
        ]);
        $otherDepartment = Department::factory()->create([
            'company_id' => $otherCompany->id,
            'name' => 'Other Dept',
        ]);

        $admin = $this->createAdmin($ownCompany, $ownDepartment);
        $this->attachRoleWithPermission($admin, 'dept-admin', 'departments.edit');

        $response = $this->actingAs($admin)
            ->put(route('panel.departments.update', $otherDepartment), [
                'company_id' => $otherCompany->id,
                'name' => 'Hacked Dept',
                'slug' => $otherDepartment->slug,
            ]);

        $response->assertForbidden();
        $this->assertDatabaseHas('departments', [
            'id' => $otherDepartment->id,
            'name' => 'Other Dept',
        ]);
    }

    public function test_company_manager_can_update_descendant_company_department(): void
    {
        $parentCompany = Company::factory()->create(['name' => 'Parent Holding']);
        $childCompany = Company::factory()->create([
            'name' => 'Subsidiary',
            'parent_id' => $parentCompany->id,
        ]);
        $childDepartment = Department::factory()->create([
            'company_id' => $childCompany->id,
            'name' => 'HR',
        ]);

        $manager = $this->createAdmin($parentCompany);
        $this->attachRoleWithPermission($manager, 'company-manager');

        $response = $this->actingAs($manager)
            ->put(route('panel.departments.update', $childDepartment), [
                'company_id' => $childCompany->id,
                'name' => 'Human Resources',
                'slug' => $childDepartment->slug,
            ]);

        $response->assertRedirect(route('panel.departments.index'));
        $this->assertDatabaseHas('departments', [
            'id' => $childDepartment->id,
            'name' => 'Human Resources',
        ]);
    }

    public function test_company_manager_cannot_update_foreign_company_department(): void
    {
        $parentCompany = Company::factory()->create(['name' => 'Parent Holding']);
        $foreignCompany = Company::factory()->create(['name' => 'Foreign Company']);
        $foreignDepartment = Department::factory()->create([
            'company_id' => $foreignCompany->id,
            'name' => 'Foreign Dept',
        ]);

        $manager = $this->createAdmin($parentCompany);
        $this->attachRoleWithPermission($manager, 'company-manager');

        $response = $this->actingAs($manager)
            ->put(route('panel.departments.update', $foreignDepartment), [
                'company_id' => $foreignCompany->id,
                'name' => 'Hacked Dept',
                'slug' => $foreignDepartment->slug,
            ]);

        $response->assertForbidden();
        $this->assertDatabaseHas('departments', [
            'id' => $foreignDepartment->id,
            'name' => 'Foreign Dept',
        ]);
    }

    public function test_company_manager_sees_descendant_department_in_index(): void
    {
        $parentCompany = Company::factory()->create(['name' => 'Parent Holding']);
        $childCompany = Company::factory()->create([
            'name' => 'Subsidiary',
            'parent_id' => $parentCompany->id,
        ]);

        $childDepartment = Department::factory()->create(['company_id' => $childCompany->id]);

        $manager = $this->createAdmin($parentCompany);
        $this->attachRoleWithPermission($manager, 'company-manager');

        $response = $this->actingAs($manager)->get(route('panel.departments.index'));

        $response->assertOk()
            ->assertViewHas('departments', function ($departments) use ($childDepartment) {
                return in_array($childDepartment->id, $departments->pluck('id')->all(), true);
            });
    }

    public function test_company_manager_does_not_see_foreign_department_in_index(): void
    {
        $parentCompany = Company::factory()->create(['name' => 'Parent Holding']);
        $foreignCompany = Company::factory()->create(['name' => 'Foreign Company']);
        $foreignDepartment = Department::factory()->create(['company_id' => $foreignCompany->id]);

        $manager = $this->createAdmin($parentCompany);
        $this->attachRoleWithPermission($manager, 'company-manager');

        $response = $this->actingAs($manager)->get(route('panel.departments.index'));

        $response->assertOk()
            ->assertViewHas('departments', function ($departments) use ($foreignDepartment) {
                return !in_array($foreignDepartment->id, $departments->pluck('id')->all(), true);
            });
    }

    public function test_department_creation_fails_with_invalid_company_and_missing_name(): void
    {
        $creator = $this->createCreator();

        $response = $this->actingAs($creator)
            ->post(route('panel.departments.store'), [
                'company_id' => 999999,
                'name' => '',
            ]);

        $response->assertSessionHasErrors(['company_id', 'name']);
    }

    public function test_department_creation_failure_leaves_database_empty(): void
    {
        $creator = $this->createCreator();

        $this->actingAs($creator)
            ->post(route('panel.departments.store'), [
                'company_id' => 999999,
                'name' => '',
            ]);

        $this->assertDatabaseCount('departments', 0);
    }

    public function test_admin_cannot_create_department_for_another_company(): void
    {
        $ownCompany = Company::factory()->create();
        $otherCompany = Company::factory()->create();

        $admin = $this->createAdmin($ownCompany);
        $this->attachRoleWithPermission($admin, 'dept-admin', 'departments.create');

        $response = $this->actingAs($admin)
            ->post(route('panel.departments.store'), [
                'company_id' => $otherCompany->id,
                'name' => 'Unauthorized Dept',
            ]);

        $response->assertSessionHasErrors(['company_id']);
        $this->assertDatabaseMissing('departments', [
            'name' => 'Unauthorized Dept',
        ]);
    }

    public function test_company_manager_cannot_create_department_outside_descendants(): void
    {
        $parentCompany = Company::factory()->create();
        $foreignCompany = Company::factory()->create();

        $manager = $this->createAdmin($parentCompany);
        $this->attachRoleWithPermission($manager, 'company-manager', 'departments.create');

        $response = $this->actingAs($manager)
            ->post(route('panel.departments.store'), [
                'company_id' => $foreignCompany->id,
                'name' => 'Outside Scope Dept',
            ]);

        $response->assertSessionHasErrors(['company_id']);
        $this->assertDatabaseMissing('departments', [
            'name' => 'Outside Scope Dept',
        ]);
    }

    public function test_department_creation_auto_generates_slug_when_omitted(): void
    {
        $creator = $this->createCreator();
        $company = Company::factory()->create();

        $response = $this->actingAs($creator)
            ->post(route('panel.departments.store'), [
                'company_id' => $company->id,
                'name' => 'Customer Success Team',
            ]);

        $response->assertRedirect(route('panel.departments.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('departments', [
            'company_id' => $company->id,
            'name' => 'Customer Success Team',
            'slug' => 'customer-success-team',
        ]);
    }

    public function test_admin_without_permission_cannot_store_department(): void
    {
        $company = Company::factory()->create();
        $admin = $this->createAdmin($company);

        $this->actingAs($admin)
            ->post(route('panel.departments.store'), [
                'company_id' => $company->id,
                'name' => 'Blocked Dept',
            ])
            ->assertForbidden();
    }
}