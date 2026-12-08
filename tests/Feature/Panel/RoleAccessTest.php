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

    public function test_creator_can_create_update_and_delete_role(): void
    {
        $creator = User::factory()->create([
            'level' => 'creator',
        ]);

        $company = Company::factory()->create();
        $permission = Permission::create([
            'name' => 'roles.index',
            'slug' => 'roles.index',
            'display_name' => 'مشاهده لیست نقش‌ها',
            'group' => 'roles',
        ]);

        $slug = 'support-lead-' . Str::random(4);

        $createResponse = $this->actingAs($creator)
            ->post(route('panel.roles.store'), [
                'name' => 'Support Lead',
                'slug' => $slug,
                'company_id' => $company->id,
                'permissions' => [$permission->id],
            ]);

        $createResponse->assertRedirect(route('panel.roles.index'));
        $this->assertDatabaseHas('roles', [
            'name' => 'Support Lead',
            'slug' => $slug,
            'company_id' => $company->id,
        ]);

        $role = Role::where('slug', $slug)->where('company_id', $company->id)->firstOrFail();
        $this->assertTrue($role->permissions->contains($permission->id));

        $updateResponse = $this->actingAs($creator)
            ->put(route('panel.roles.update', $role), [
                'name' => 'Senior Support Lead',
                'slug' => $slug,
                'company_id' => $company->id,
                'permissions' => [],
            ]);

        $updateResponse->assertRedirect(route('panel.roles.index'));
        $this->assertDatabaseHas('roles', [
            'id' => $role->id,
            'name' => 'Senior Support Lead',
        ]);

        $deleteResponse = $this->actingAs($creator)
            ->delete(route('panel.roles.destroy', $role));

        $deleteResponse->assertRedirect(route('panel.roles.index'));
        $this->assertDatabaseMissing('roles', [
            'id' => $role->id,
        ]);
    }

    public function test_admin_with_edit_permission_can_update_own_and_descendant_company_role(): void
    {
        $parentCompany = Company::factory()->create();
        $childCompany = Company::factory()->create(['parent_id' => $parentCompany->id]);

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

        $childRole = Role::create([
            'name' => 'Child Agent',
            'slug' => 'child-agent',
            'company_id' => $childCompany->id,
        ]);

        $ownResponse = $this->actingAs($admin)
            ->put(route('panel.roles.update', $ownRole), [
                'name' => 'Lead Agent',
                'slug' => 'agent',
                'company_id' => $parentCompany->id,
            ]);

        $ownResponse->assertRedirect(route('panel.roles.index'));
        $this->assertDatabaseHas('roles', [
            'id' => $ownRole->id,
            'name' => 'Lead Agent',
        ]);

        $childResponse = $this->actingAs($admin)
            ->put(route('panel.roles.update', $childRole), [
                'name' => 'Updated Child Agent',
                'slug' => 'child-agent',
                'company_id' => $childCompany->id,
            ]);

        $childResponse->assertRedirect(route('panel.roles.index'));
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

    public function test_admin_with_view_permission_sees_only_own_and_descendant_company_roles(): void
    {
        $ownCompany = Company::factory()->create();
        $childCompany = Company::factory()->create(['parent_id' => $ownCompany->id]);
        $foreignCompany = Company::factory()->create();

        $admin = User::factory()->create([
            'level' => 'admin',
            'company_id' => $ownCompany->id,
        ]);

        $this->attachRoleWithPermission($admin, 'role-viewer', 'roles.index', $ownCompany->id);

        $ownRole = Role::create(['name' => 'Own Role', 'slug' => 'own-role', 'company_id' => $ownCompany->id]);
        $childRole = Role::create(['name' => 'Child Role', 'slug' => 'child-role', 'company_id' => $childCompany->id]);
        $foreignRole = Role::create(['name' => 'Foreign Role', 'slug' => 'foreign-role', 'company_id' => $foreignCompany->id]);

        $response = $this->actingAs($admin)->get(route('panel.roles.index'));

        $response->assertOk()
            ->assertViewHas('roles', function ($roles) use ($ownRole, $childRole, $foreignRole) {
                $ids = $roles->pluck('id')->all();

                return in_array($ownRole->id, $ids, true)
                    && in_array($childRole->id, $ids, true)
                    && !in_array($foreignRole->id, $ids, true);
            });
    }

    public function test_duplicate_slug_in_same_company_fails_validation(): void
    {
        $creator = User::factory()->create([
            'level' => 'creator',
        ]);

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