<?php

namespace Tests\Feature\Panel;

use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    private function attachRoleWithPermission(User $user, string $roleSlug, ?string $permissionSlug = null): Role
    {
        $role = Role::firstOrCreate(
            ['slug' => $roleSlug],
            ['name' => $roleSlug]
        );

        if ($permissionSlug !== null) {
            $permission = Permission::firstOrCreate(
                ['slug' => $permissionSlug],
                ['name' => $permissionSlug, 'group' => 'users']
            );

            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }

        $user->roles()->syncWithoutDetaching([$role->id]);

        return $role;
    }

    private function createCreator(): User
    {
        return User::factory()->create([
            'level' => 'creator',
        ]);
    }

    private function createAdmin(?int $companyId = null): User
    {
        $company = $companyId !== null
            ? Company::findOrFail($companyId)
            : Company::factory()->create();

        return User::factory()->create([
            'level' => 'admin',
            'company_id' => $company->id,
        ]);
    }

    public function test_guest_cannot_access_users_index(): void
    {
        $response = $this->get(route('panel.users.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_regular_user_cannot_access_users_index(): void
    {
        $user = User::factory()->create([
            'level' => 'user',
        ]);

        $response = $this->actingAs($user)->get(route('panel.users.index'));

        $this->assertContains($response->status(), [403, 302]);
    }

    public function test_admin_without_permission_cannot_view_users_index(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)->get(route('panel.users.index'));

        $response->assertForbidden();
    }

    public function test_creator_can_promote_user_to_admin(): void
    {
        $creator = $this->createCreator();
        $company = Company::factory()->create();
        $targetUser = User::factory()->create([
            'level' => 'user',
            'company_id' => $company->id,
        ]);

        $response = $this->actingAs($creator)
            ->put(route('panel.users.update', $targetUser), [
                'level' => 'admin',
                'roles' => [],
            ]);

        $response->assertRedirect(route('panel.users.index'));
        $this->assertDatabaseHas('users', [
            'id' => $targetUser->id,
            'level' => 'admin',
        ]);
    }

    public function test_creator_can_assign_roles_to_promoted_user(): void
    {
        $creator = $this->createCreator();
        $company = Company::factory()->create();
        $targetUser = User::factory()->create([
            'level' => 'user',
            'company_id' => $company->id,
        ]);

        $roleA = Role::firstOrCreate(['slug' => 'support-agent'], ['name' => 'Support Agent']);
        $roleB = Role::firstOrCreate(['slug' => 'ticket-reviewer'], ['name' => 'Ticket Reviewer']);

        $response = $this->actingAs($creator)
            ->put(route('panel.users.update', $targetUser), [
                'level' => 'admin',
                'roles' => [$roleA->id, $roleB->id],
            ]);

        $response->assertRedirect(route('panel.users.index'));

        $freshUser = $targetUser->fresh();
        $this->assertTrue($freshUser->roles->contains($roleA->id));
        $this->assertTrue($freshUser->roles->contains($roleB->id));
    }

    public function test_demoting_user_from_admin_to_user_detaches_roles(): void
    {
        $creator = $this->createCreator();
        $company = Company::factory()->create();
        $targetUser = User::factory()->create([
            'level' => 'admin',
            'company_id' => $company->id,
        ]);

        $role = Role::firstOrCreate(['slug' => 'temp-admin-role'], ['name' => 'Temp Admin Role']);
        $targetUser->roles()->sync([$role->id]);

        $response = $this->actingAs($creator)
            ->put(route('panel.users.update', $targetUser), [
                'level' => 'user',
                'roles' => [$role->id],
            ]);

        $response->assertRedirect(route('panel.users.index'));

        $this->assertDatabaseHas('users', [
            'id' => $targetUser->id,
            'level' => 'user',
        ]);

        $this->assertCount(0, $targetUser->fresh()->roles);
    }

    public function test_admin_with_edit_permission_can_update_user_level_in_own_company(): void
    {
        $company = Company::factory()->create();
        $admin = $this->createAdmin($company->id);
        $this->attachRoleWithPermission($admin, 'user-admin', 'users.edit');

        $targetUser = User::factory()->create([
            'level' => 'user',
            'company_id' => $company->id,
        ]);

        $response = $this->actingAs($admin)
            ->put(route('panel.users.update', $targetUser), [
                'level' => 'admin',
                'roles' => [],
            ]);

        $response->assertRedirect(route('panel.users.index'));
        $this->assertDatabaseHas('users', [
            'id' => $targetUser->id,
            'level' => 'admin',
        ]);
    }

    public function test_admin_with_edit_permission_can_assign_role_in_own_company(): void
    {
        $company = Company::factory()->create();
        $admin = $this->createAdmin($company->id);
        $this->attachRoleWithPermission($admin, 'user-admin', 'users.edit');

        $targetUser = User::factory()->create([
            'level' => 'user',
            'company_id' => $company->id,
        ]);

        $role = Role::firstOrCreate(['slug' => 'department-staff'], ['name' => 'Department Staff']);

        $response = $this->actingAs($admin)
            ->put(route('panel.users.update', $targetUser), [
                'level' => 'admin',
                'roles' => [$role->id],
            ]);

        $response->assertRedirect(route('panel.users.index'));
        $this->assertTrue($targetUser->fresh()->roles->contains($role->id));
    }

    public function test_admin_with_edit_permission_cannot_update_user_in_other_company(): void
    {
        $ownCompany = Company::factory()->create();
        $otherCompany = Company::factory()->create();

        $admin = $this->createAdmin($ownCompany->id);
        $this->attachRoleWithPermission($admin, 'user-admin', 'users.edit');

        $foreignUser = User::factory()->create([
            'level' => 'user',
            'company_id' => $otherCompany->id,
        ]);

        $response = $this->actingAs($admin)
            ->put(route('panel.users.update', $foreignUser), [
                'level' => 'admin',
                'roles' => [],
            ]);

        $response->assertForbidden();
        $this->assertDatabaseHas('users', [
            'id' => $foreignUser->id,
            'level' => 'user',
        ]);
    }

    public function test_company_manager_can_promote_user_in_descendant_company(): void
    {
        $parentCompany = Company::factory()->create();
        $childCompany = Company::factory()->create(['parent_id' => $parentCompany->id]);

        $manager = $this->createAdmin($parentCompany->id);
        $this->attachRoleWithPermission($manager, 'company-manager');

        $childUser = User::factory()->create([
            'level' => 'user',
            'company_id' => $childCompany->id,
        ]);

        $response = $this->actingAs($manager)
            ->put(route('panel.users.update', $childUser), [
                'level' => 'admin',
                'roles' => [],
            ]);

        $response->assertRedirect(route('panel.users.index'));
        $this->assertDatabaseHas('users', [
            'id' => $childUser->id,
            'level' => 'admin',
        ]);
    }

    public function test_company_manager_can_assign_role_in_descendant_company(): void
    {
        $parentCompany = Company::factory()->create();
        $childCompany = Company::factory()->create(['parent_id' => $parentCompany->id]);

        $manager = $this->createAdmin($parentCompany->id);
        $this->attachRoleWithPermission($manager, 'company-manager');

        $childUser = User::factory()->create([
            'level' => 'user',
            'company_id' => $childCompany->id,
        ]);

        $role = Role::firstOrCreate(['slug' => 'child-operator'], ['name' => 'Child Operator']);

        $response = $this->actingAs($manager)
            ->put(route('panel.users.update', $childUser), [
                'level' => 'admin',
                'roles' => [$role->id],
            ]);

        $response->assertRedirect(route('panel.users.index'));
        $this->assertTrue($childUser->fresh()->roles->contains($role->id));
    }

    public function test_user_cannot_delete_own_account(): void
    {
        $company = Company::factory()->create();
        $admin = $this->createAdmin($company->id);
        $this->attachRoleWithPermission($admin, 'user-deleter', 'users.delete');

        $response = $this->actingAs($admin)
            ->delete(route('panel.users.destroy', $admin));

        $response->assertForbidden();
        $this->assertDatabaseHas('users', [
            'id' => $admin->id,
        ]);
    }

    public function test_update_user_fails_with_invalid_level(): void
    {
        $creator = $this->createCreator();
        $company = Company::factory()->create();
        $targetUser = User::factory()->create([
            'level' => 'user',
            'company_id' => $company->id,
        ]);

        // level='creator' در قوانین مجاز نیست (فقط user یا admin)
        $response = $this->actingAs($creator)
            ->put(route('panel.users.update', $targetUser), [
                'level' => 'creator',
                'roles' => [],
            ]);

        $response->assertSessionHasErrors(['level']);
        $this->assertDatabaseHas('users', [
            'id' => $targetUser->id,
            'level' => 'user',
        ]);
    }

    public function test_update_user_fails_with_nonexistent_role(): void
    {
        $creator = $this->createCreator();
        $company = Company::factory()->create();
        $targetUser = User::factory()->create([
            'level' => 'user',
            'company_id' => $company->id,
        ]);

        $response = $this->actingAs($creator)
            ->put(route('panel.users.update', $targetUser), [
                'level' => 'admin',
                'roles' => [999999],
            ]);

        $response->assertSessionHasErrors(['roles.0']);
        $this->assertDatabaseHas('users', [
            'id' => $targetUser->id,
            'level' => 'user',
        ]);
    }

    public function test_update_user_fails_when_level_is_missing_or_roles_is_not_array(): void
    {
        $creator = $this->createCreator();
        $targetUser = User::factory()->create([
            'level' => 'user',
        ]);

        $response = $this->actingAs($creator)
            ->put(route('panel.users.update', $targetUser), [
                'roles' => 'invalid-string',
            ]);

        $response->assertSessionHasErrors(['level', 'roles']);
    }

    public function test_creator_can_view_edit_page(): void
    {
        $creator = $this->createCreator();
        $targetUser = User::factory()->create([
            'level' => 'user',
        ]);

        $this->actingAs($creator)
            ->get(route('panel.users.edit', $targetUser))
            ->assertOk()
            ->assertViewIs('panel.users.edit');
    }

    public function test_creator_can_delete_other_user(): void
    {
        $creator = $this->createCreator();
        $targetUser = User::factory()->create([
            'level' => 'user',
        ]);

        $this->actingAs($creator)
            ->delete(route('panel.users.destroy', $targetUser))
            ->assertRedirect(route('panel.users.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('users', [
            'id' => $targetUser->id,
        ]);
    }

    public function test_admin_without_edit_permission_cannot_view_edit_page(): void
    {
        $company = Company::factory()->create();
        $admin = $this->createAdmin($company->id);

        $targetUser = User::factory()->create([
            'level' => 'user',
            'company_id' => $company->id,
        ]);

        $this->actingAs($admin)
            ->get(route('panel.users.edit', $targetUser))
            ->assertForbidden();
    }
}