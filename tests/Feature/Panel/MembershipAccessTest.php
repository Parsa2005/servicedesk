<?php

namespace Tests\Feature\Panel;

use App\Models\Company;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MembershipAccessTest extends TestCase
{
    use RefreshDatabase;

    private function createCreator(): User
    {
        return User::factory()->create([
            'level' => 'creator',
        ]);
    }

    private function createAdmin(Company $company): User
    {
        return User::factory()->create([
            'level' => 'admin',
            'company_id' => $company->id,
        ]);
    }

    private function createUserInCompany(Company $company): User
    {
        return User::factory()->create([
            'level' => 'user',
            'company_id' => $company->id,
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

    public function test_guest_cannot_access_membership_index(): void
    {
        $response = $this->get(route('panel.membership.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_regular_user_cannot_access_membership_index(): void
    {
        $user = User::factory()->create([
            'level' => 'user',
        ]);

        $response = $this->actingAs($user)->get(route('panel.membership.index'));

        $this->assertContains($response->status(), [403, 302]);
    }

    public function test_admin_without_permission_cannot_view_membership_index(): void
    {
        $company = Company::factory()->create();
        $admin = $this->createAdmin($company);

        $response = $this->actingAs($admin)->get(route('panel.membership.index'));

        $response->assertForbidden();
    }

    public function test_creator_can_assign_registered_user_to_company_and_department(): void
    {
        $creator = $this->createCreator();
        $company = Company::factory()->create();
        $department = Department::factory()->create(['company_id' => $company->id]);
        $registeredUser = $this->createUserInCompany($company);

        $response = $this->actingAs($creator)
            ->put(route('panel.membership.update', $registeredUser), [
                'company_id' => $company->id,
                'department_id' => $department->id,
            ]);

        $response->assertRedirect(route('panel.membership.index'));
        $this->assertDatabaseHas('users', [
            'id' => $registeredUser->id,
            'level' => 'user',
            'company_id' => $company->id,
            'department_id' => $department->id,
        ]);
    }

    public function test_update_redirects_back_when_department_is_missing(): void
    {
        $creator = $this->createCreator();
        $company = Company::factory()->create();
        $registeredUser = $this->createUserInCompany($company);

        $response = $this->actingAs($creator)
            ->from(route('panel.membership.edit', $registeredUser))
            ->put(route('panel.membership.update', $registeredUser), [
                'company_id' => $company->id,
            ]);

        $response->assertRedirect(route('panel.membership.edit', $registeredUser));
    }

    public function test_update_returns_validation_error_when_department_is_missing(): void
    {
        $creator = $this->createCreator();
        $company = Company::factory()->create();
        $registeredUser = $this->createUserInCompany($company);

        $response = $this->actingAs($creator)
            ->from(route('panel.membership.edit', $registeredUser))
            ->put(route('panel.membership.update', $registeredUser), [
                'company_id' => $company->id,
            ]);

        $response->assertSessionHasErrors('department_id');
    }

    public function test_assigning_department_belongs_to_selected_company_succeeds(): void
    {
        $creator = $this->createCreator();
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();

        $departmentA = Department::factory()->create(['company_id' => $companyA->id]);
        Department::factory()->create(['company_id' => $companyB->id]);

        $registeredUser = $this->createUserInCompany($companyA);

        $response = $this->actingAs($creator)
            ->put(route('panel.membership.update', $registeredUser), [
                'company_id' => $companyA->id,
                'department_id' => $departmentA->id,
            ]);

        $response->assertRedirect(route('panel.membership.index'));
        $this->assertDatabaseHas('users', [
            'id' => $registeredUser->id,
            'company_id' => $companyA->id,
            'department_id' => $departmentA->id,
        ]);
    }

    public function test_admin_with_edit_permission_can_assign_user_department_in_own_company(): void
    {
        $company = Company::factory()->create();
        $department = Department::factory()->create(['company_id' => $company->id]);

        $admin = $this->createAdmin($company);
        $registeredUser = $this->createUserInCompany($company);

        $this->attachRoleWithPermission($admin, 'member-admin', 'users.edit');

        $response = $this->actingAs($admin)
            ->put(route('panel.membership.update', $registeredUser), [
                'department_id' => $department->id,
            ]);

        $response->assertRedirect(route('panel.membership.index'));
        $this->assertDatabaseHas('users', [
            'id' => $registeredUser->id,
            'company_id' => $company->id,
            'department_id' => $department->id,
        ]);
    }

    public function test_admin_with_edit_permission_cannot_update_user_in_other_company(): void
    {
        $ownCompany = Company::factory()->create();
        $otherCompany = Company::factory()->create();
        $otherDepartment = Department::factory()->create(['company_id' => $otherCompany->id]);

        $admin = $this->createAdmin($ownCompany);
        $foreignUser = $this->createUserInCompany($otherCompany);

        $this->attachRoleWithPermission($admin, 'member-admin', 'users.edit');

        $response = $this->actingAs($admin)
            ->put(route('panel.membership.update', $foreignUser), [
                'department_id' => $otherDepartment->id,
            ]);

        $response->assertForbidden();
    }

    public function test_company_manager_can_assign_user_to_descendant_company_and_department(): void
    {
        $parentCompany = Company::factory()->create();
        $childCompany = Company::factory()->create(['parent_id' => $parentCompany->id]);
        $childDepartment = Department::factory()->create(['company_id' => $childCompany->id]);

        $manager = $this->createAdmin($parentCompany);
        $childUser = $this->createUserInCompany($childCompany);

        $this->attachRoleWithPermission($manager, 'company-manager');

        $response = $this->actingAs($manager)
            ->put(route('panel.membership.update', $childUser), [
                'company_id' => $childCompany->id,
                'department_id' => $childDepartment->id,
            ]);

        $response->assertRedirect(route('panel.membership.index'));
        $this->assertDatabaseHas('users', [
            'id' => $childUser->id,
            'company_id' => $childCompany->id,
            'department_id' => $childDepartment->id,
        ]);
    }

    public function test_company_manager_cannot_update_user_in_foreign_company(): void
    {
        $parentCompany = Company::factory()->create();
        $foreignCompany = Company::factory()->create();
        $foreignDepartment = Department::factory()->create(['company_id' => $foreignCompany->id]);

        $manager = $this->createAdmin($parentCompany);
        $foreignUser = $this->createUserInCompany($foreignCompany);

        $this->attachRoleWithPermission($manager, 'company-manager');

        $response = $this->actingAs($manager)
            ->put(route('panel.membership.update', $foreignUser), [
                'department_id' => $foreignDepartment->id,
            ]);

        $response->assertForbidden();
    }

    public function test_company_manager_sees_descendant_user_in_index(): void
    {
        $parentCompany = Company::factory()->create();
        $childCompany = Company::factory()->create(['parent_id' => $parentCompany->id]);

        $manager = $this->createAdmin($parentCompany);
        $childUser = $this->createUserInCompany($childCompany);

        $this->attachRoleWithPermission($manager, 'company-manager');

        $response = $this->actingAs($manager)->get(route('panel.membership.index'));

        $response->assertOk()
            ->assertViewHas('users', function ($users) use ($childUser) {
                return in_array($childUser->id, $users->pluck('id')->all(), true);
            });
    }

    public function test_company_manager_does_not_see_foreign_user_in_index(): void
    {
        $parentCompany = Company::factory()->create();
        $foreignCompany = Company::factory()->create();

        $manager = $this->createAdmin($parentCompany);
        $foreignUser = $this->createUserInCompany($foreignCompany);

        $this->attachRoleWithPermission($manager, 'company-manager');

        $response = $this->actingAs($manager)->get(route('panel.membership.index'));

        $response->assertOk()
            ->assertViewHas('users', function ($users) use ($foreignUser) {
                return !in_array($foreignUser->id, $users->pluck('id')->all(), true);
            });
    }
}