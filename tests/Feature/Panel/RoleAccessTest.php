<?php

namespace Tests\Feature\Panel;

use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    private function createCreator(): User
    {
        return User::factory()->create([
            'level' => 'creator',
        ]);
    }

    private function attachRoleWithPermission(User $user, string $roleSlug, ?string $permissionSlug = null, ?int $companyId = null): Role
    {
        $role = Role::firstOrCreate(
            ['slug' => $roleSlug, 'company_id' => $companyId],
            ['name' => $roleSlug]
        );

        if ($permissionSlug !== null) {
            $permission = Permission::firstOrCreate(
                ['slug' => $permissionSlug],
                ['name' => $permissionSlug, 'group' => 'roles']
            );

            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }

        $user->roles()->syncWithoutDetaching([$role->id]);

        return $role;
    }

    public function test_guest_cannot_access_roles_index(): void
    {
        $response = $this->get(route('panel.roles.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_regular_user_cannot_access_roles_index(): void
    {
        $user = User::factory()->create([
            'level' => 'user',
        ]);

        $response = $this->actingAs($user)->get(route('panel.roles.index'));

        $this->assertContains($response->status(), [403, 302]);
    }

    public function test_admin_without_permission_cannot_view_roles_index(): void
    {
        $company = Company::factory()->create();
        $admin = User::factory()->create([
            'level' => 'admin',
            'company_id' => $company->id,
        ]);

        $response = $this->actingAs($admin)->get(route('panel.roles.index'));

        $response->assertForbidden();
    }

    public function test_creator_can_create_role(): void
    {
        $creator = $this->createCreator();
        $company = Company::factory()->create();
        $permission = Permission::create([
            'name' => 'roles.index',
            'slug' => 'roles.index',
            'display_name' => 'مشاهده لیست نقش‌ها',
            'group' => 'roles',
        ]);

        $slug = 'support-lead-' . Str::random(4);

        $response = $this->actingAs($creator)
            ->post(route('panel.roles.store'), [
                'name' => 'Support Lead',
                'slug' => $slug,
                'company_id' => $company->id,
                'permissions' => [$permission->id],
            ]);

        $response->assertRedirect(route('panel.roles.index'));
        $this->assertDatabaseHas('roles', [
            'name' => 'Support Lead',
            'slug' => $slug,
            'company_id' => $company->id,
        ]);
    }

    public function test_creator_can_sync_permissions_when_creating_role(): void
    {
        $creator = $this->createCreator();
        $company = Company::factory()->create();
        $permission = Permission::create([
            'name' => 'roles.index',
            'slug' => 'roles.index',
            'display_name' => 'مشاهده لیست نقش‌ها',
            'group' => 'roles',
        ]);

        $slug = 'support-lead-' . Str::random(4);

        $response = $this->actingAs($creator)
            ->post(route('panel.roles.store'), [
                'name' => 'Support Lead',
                'slug' => $slug,
                'company_id' => $company->id,
                'permissions' => [$permission->id],
            ]);

        $response->assertRedirect(route('panel.roles.index'));

        $role = Role::where('slug', $slug)->where('company_id', $company->id)->firstOrFail();
        $this->assertTrue($role->permissions->contains($permission->id));
    }

    public function test_creator_can_update_role(): void
    {
        $creator = $this->createCreator();
        $company = Company::factory()->create();
        $role = Role::create([
            'name' => 'Support Lead',
            'slug' => 'support-lead-' . Str::random(4),
            'company_id' => $company->id,
        ]);

        $response = $this->actingAs($creator)
            ->put(route('panel.roles.update', $role), [
                'name' => 'Senior Support Lead',
                'slug' => $role->slug,
                'company_id' => $company->id,
                'permissions' => [],
            ]);

        $response->assertRedirect(route('panel.roles.index'));
        $this->assertDatabaseHas('roles', [
            'id' => $role->id,
            'name' => 'Senior Support Lead',
        ]);
    }

    public function test_creator_can_delete_role(): void
    {
        $creator = $this->createCreator();
        $company = Company::factory()->create();
        $role = Role::create([
            'name' => 'Support Lead',
            'slug' => 'support-lead-' . Str::random(4),
            'company_id' => $company->id,
        ]);

        $response = $this->actingAs($creator)
            ->delete(route('panel.roles.destroy', $role));

        $response->assertRedirect(route('panel.roles.index'));
        $this->assertDatabaseMissing('roles', [
            'id' => $role->id,
        ]);
    }

    public function test_admin_with_edit_permission_can_update_own_company_role(): void
    {
        $parentCompany = Company::factory()->create();

        $admin = User::factory()->create([
            'level' => 'admin',
            'company_id' => $parentCompany->id,
        ]);

        $this->attachRoleWithPermission($admin, 'role-admin', 'roles.edit', $parentCompany->id);

        $ownRole = Role::create([
            'name' => 'Agent',
            'slug' => 'agent',
            'company_id' => $parentCompany->id,
        ]);

        $response = $this->actingAs($admin)
            ->put(route('panel.roles.update', $ownRole), [
                'name' => 'Lead Agent',
                'slug' => 'agent',
                'company_id' => $parentCompany->id,
            ]);

        $response->assertRedirect(route('panel.roles.index'));
        $this->assertDatabaseHas('roles', [
            'id' => $ownRole->id,
            'name' => 'Lead Agent',
        ]);
    }

    public function test_admin_with_edit_permission_can_update_descendant_company_role(): void
    {
        $parentCompany = Company::factory()->create();
        $childCompany = Company::factory()->create(['parent_id' => $parentCompany->id]);

        $admin = User::factory()->create([
            'level' => 'admin',
            'company_id' => $parentCompany->id,
        ]);

        $this->attachRoleWithPermission($admin, 'role-admin', 'roles.edit', $parentCompany->id);

        $childRole = Role::create([
            'name' => 'Child Agent',
            'slug' => 'child-agent',
            'company_id' => $childCompany->id,
        ]);

        $response = $this->actingAs($admin)
            ->put(route('panel.roles.update', $childRole), [
                'name' => 'Updated Child Agent',
                'slug' => 'child-agent',
                'company_id' => $childCompany->id,
            ]);

        $response->assertRedirect(route('panel.roles.index'));
        $this->assertDatabaseHas('roles', [
            'id' => $childRole->id,
            'name' => 'Updated Child Agent',
        ]);
    }

    public function test_admin_with_edit_permission_cannot_update_other_company_role(): void
    {
        $ownCompany = Company::factory()->create();
        $otherCompany = Company::factory()->create();

        $admin = User::factory()->create([
            'level' => 'admin',
            'company_id' => $ownCompany->id,
        ]);

        $this->attachRoleWithPermission($admin, 'role-admin', 'roles.edit', $ownCompany->id);

        $foreignRole = Role::create([
            'name' => 'Foreign Role',
            'slug' => 'foreign-role',
            'company_id' => $otherCompany->id,
        ]);

        $response = $this->actingAs($admin)
            ->put(route('panel.roles.update', $foreignRole), [
                'name' => 'Hacked Role',
                'slug' => 'foreign-role',
                'company_id' => $otherCompany->id,
            ]);

        $response->assertForbidden();
        $this->assertDatabaseHas('roles', [
            'id' => $foreignRole->id,
            'name' => 'Foreign Role',
        ]);
    }

    public function test_admin_with_view_permission_sees_own_and_descendant_company_roles(): void
    {
        $ownCompany = Company::factory()->create();
        $childCompany = Company::factory()->create(['parent_id' => $ownCompany->id]);

        $admin = User::factory()->create([
            'level' => 'admin',
            'company_id' => $ownCompany->id,
        ]);

        $this->attachRoleWithPermission($admin, 'role-viewer', 'roles.index', $ownCompany->id);

        $ownRole = Role::create(['name' => 'Own Role', 'slug' => 'own-role', 'company_id' => $ownCompany->id]);
        $childRole = Role::create(['name' => 'Child Role', 'slug' => 'child-role', 'company_id' => $childCompany->id]);

        $response = $this->actingAs($admin)->get(route('panel.roles.index'));

        $response->assertOk()
            ->assertViewHas('roles', function ($roles) use ($ownRole, $childRole) {
                $ids = $roles->pluck('id')->all();

                return in_array($ownRole->id, $ids, true)
                    && in_array($childRole->id, $ids, true);
            });
    }

    public function test_admin_with_view_permission_does_not_see_foreign_company_role(): void
    {
        $ownCompany = Company::factory()->create();
        $foreignCompany = Company::factory()->create();

        $admin = User::factory()->create([
            'level' => 'admin',
            'company_id' => $ownCompany->id,
        ]);

        $this->attachRoleWithPermission($admin, 'role-viewer', 'roles.index', $ownCompany->id);

        $foreignRole = Role::create(['name' => 'Foreign Role', 'slug' => 'foreign-role', 'company_id' => $foreignCompany->id]);

        $response = $this->actingAs($admin)->get(route('panel.roles.index'));

        $response->assertOk()
            ->assertViewHas('roles', function ($roles) use ($foreignRole) {
                return !in_array($foreignRole->id, $roles->pluck('id')->all(), true);
            });
    }

    public function test_duplicate_slug_in_same_company_fails_validation(): void
    {
        $creator = $this->createCreator();
        $company = Company::factory()->create();

        Role::create([
            'name' => 'Existing Role',
            'slug' => 'supervisor',
            'company_id' => $company->id,
        ]);

        $response = $this->actingAs($creator)
            ->from(route('panel.roles.create'))
            ->post(route('panel.roles.store'), [
                'name' => 'Duplicate Supervisor',
                'slug' => 'supervisor',
                'company_id' => $company->id,
            ]);

        $response->assertRedirect(route('panel.roles.create'))
            ->assertSessionHasErrors('slug');
    }
}