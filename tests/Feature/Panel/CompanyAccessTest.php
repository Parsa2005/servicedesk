<?php

namespace Tests\Feature\Panel;

use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CompanyAccessTest extends TestCase
{
    use RefreshDatabase;

    private function createCreator(): User
    {
        return User::factory()->create([
            'level' => 'creator',
        ]);
    }

    private function givePermissionToAdmin(User $admin, string $permissionSlug): void
    {
        $role = Role::create([
            'name' => 'Role ' . Str::random(6),
            'slug' => 'role-' . Str::random(8),
        ]);

        $permission = Permission::firstOrCreate(
            ['slug' => $permissionSlug],
            ['name' => $permissionSlug]
        );

        $role->permissions()->attach($permission->id);
        $admin->roles()->attach($role->id);
    }

    public function test_guest_cannot_access_companies_index(): void
    {
        $response = $this->get(route('panel.companies.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_regular_user_cannot_access_companies_index(): void
    {
        $user = User::factory()->create([
            'level' => 'user',
        ]);

        $response = $this->actingAs($user)->get(route('panel.companies.index'));

        $this->assertContains($response->status(), [403, 302]);
    }

    public function test_creator_can_view_companies_index(): void
    {
        $creator = $this->createCreator();

        $this->actingAs($creator)
            ->get(route('panel.companies.index'))
            ->assertOk();
    }

    public function test_creator_can_create_company(): void
    {
        $creator = $this->createCreator();

        $payload = [
            'name' => 'Test Holding',
            'slug' => 'test-holding',
            'is_active' => 1,
        ];

        $response = $this->actingAs($creator)
            ->post(route('panel.companies.store'), $payload);

        $response->assertRedirect(route('panel.companies.index'));
        $this->assertDatabaseHas('companies', [
            'name' => 'Test Holding',
        ]);
    }

    public function test_creator_can_update_company(): void
    {
        $creator = $this->createCreator();

        $company = Company::factory()->create([
            'name' => 'Old Company Name',
            'slug' => 'old-company-name',
        ]);

        $response = $this->actingAs($creator)
            ->put(route('panel.companies.update', $company), [
                'name' => 'Updated Company Name',
                'slug' => $company->slug,
                'is_active' => 1,
            ]);

        $response->assertRedirect(route('panel.companies.index'));
        $this->assertDatabaseHas('companies', [
            'id' => $company->id,
            'name' => 'Updated Company Name',
        ]);
    }

    public function test_creator_cannot_delete_company_that_has_children(): void
    {
        $creator = $this->createCreator();

        $parent = Company::factory()->create(['name' => 'Parent Corp']);
        Company::factory()->create([
            'name' => 'Child Corp',
            'parent_id' => $parent->id,
        ]);

        $response = $this->actingAs($creator)
            ->from(route('panel.companies.index'))
            ->delete(route('panel.companies.destroy', $parent));

        $response->assertRedirect(route('panel.companies.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('companies', [
            'id' => $parent->id,
        ]);
    }

    public function test_creator_can_delete_company_without_children(): void
    {
        $creator = $this->createCreator();

        $company = Company::factory()->create(['name' => 'Leaf Company']);

        $response = $this->actingAs($creator)
            ->from(route('panel.companies.index'))
            ->delete(route('panel.companies.destroy', $company));

        $response->assertRedirect(route('panel.companies.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('companies', [
            'id' => $company->id,
        ]);
    }

    public function test_admin_without_permission_cannot_view_companies(): void
    {
        $admin = User::factory()->create([
            'level' => 'admin',
        ]);

        $response = $this->actingAs($admin)->get(route('panel.companies.index'));

        $response->assertForbidden();
    }

    public function test_admin_with_permission_sees_own_and_child_companies(): void
    {
        $rootCompany = Company::factory()->create(['name' => 'Root Group']);
        $childCompany = Company::factory()->create([
            'name' => 'Child Branch',
            'parent_id' => $rootCompany->id,
        ]);

        $admin = User::factory()->create([
            'level' => 'admin',
            'company_id' => $rootCompany->id,
        ]);

        $this->givePermissionToAdmin($admin, 'companies.index');

        $response = $this->actingAs($admin)->get(route('panel.companies.index'));

        $response->assertOk()
            ->assertViewHas('companies', function ($companies) use ($rootCompany, $childCompany) {
                $ids = $companies->pluck('id')->all();

                return in_array($rootCompany->id, $ids, true)
                    && in_array($childCompany->id, $ids, true);
            });
    }

    public function test_admin_with_permission_does_not_see_foreign_company(): void
    {
        $rootCompany = Company::factory()->create(['name' => 'Root Group']);
        $foreignCompany = Company::factory()->create(['name' => 'Foreign Corp']);

        $admin = User::factory()->create([
            'level' => 'admin',
            'company_id' => $rootCompany->id,
        ]);

        $this->givePermissionToAdmin($admin, 'companies.index');

        $response = $this->actingAs($admin)->get(route('panel.companies.index'));

        $response->assertOk()
            ->assertViewHas('companies', function ($companies) use ($foreignCompany) {
                return !in_array($foreignCompany->id, $companies->pluck('id')->all(), true);
            });
    }

    public function test_admin_with_edit_permission_can_update_child_company_in_scope(): void
    {
        $rootCompany = Company::factory()->create(['name' => 'Root Group']);
        $childCompany = Company::factory()->create([
            'name' => 'Child Branch',
            'parent_id' => $rootCompany->id,
        ]);

        $admin = User::factory()->create([
            'level' => 'admin',
            'company_id' => $rootCompany->id,
        ]);

        $this->givePermissionToAdmin($admin, 'companies.edit');

        $response = $this->actingAs($admin)
            ->put(route('panel.companies.update', $childCompany), [
                'name' => 'Child Branch Updated',
                'slug' => $childCompany->slug,
                'parent_id' => $rootCompany->id,
                'is_active' => 1,
            ]);

        $response->assertRedirect(route('panel.companies.index'));
        $this->assertDatabaseHas('companies', [
            'id' => $childCompany->id,
            'name' => 'Child Branch Updated',
        ]);
    }

    public function test_admin_with_edit_permission_cannot_update_company_outside_scope(): void
    {
        $adminCompany = Company::factory()->create(['name' => 'Admin Company']);
        $foreignCompany = Company::factory()->create(['name' => 'Foreign Company']);

        $admin = User::factory()->create([
            'level' => 'admin',
            'company_id' => $adminCompany->id,
        ]);

        $this->givePermissionToAdmin($admin, 'companies.edit');

        $response = $this->actingAs($admin)
            ->put(route('panel.companies.update', $foreignCompany), [
                'name' => 'Hacked Name',
                'slug' => $foreignCompany->slug,
                'is_active' => 1,
            ]);

        $response->assertForbidden();
        $this->assertDatabaseHas('companies', [
            'id' => $foreignCompany->id,
            'name' => 'Foreign Company',
        ]);
    }

    public function test_creator_can_view_create_page(): void
    {
        $creator = $this->createCreator();

        $this->actingAs($creator)
            ->get(route('panel.companies.create'))
            ->assertOk()
            ->assertViewIs('panel.companies.create');
    }

    public function test_creator_can_view_edit_page(): void
    {
        $creator = $this->createCreator();
        $company = Company::factory()->create();

        $this->actingAs($creator)
            ->get(route('panel.companies.edit', $company))
            ->assertOk()
            ->assertViewIs('panel.companies.edit');
    }

    public function test_admin_without_permission_cannot_access_create_page(): void
    {
        $admin = User::factory()->create([
            'level' => 'admin',
        ]);

        $this->actingAs($admin)
            ->get(route('panel.companies.create'))
            ->assertForbidden();
    }

    public function test_admin_without_permission_cannot_store_company(): void
    {
        $admin = User::factory()->create([
            'level' => 'admin',
        ]);

        $this->actingAs($admin)
            ->post(route('panel.companies.store'), [
                'name' => 'Blocked Company',
                'is_active' => 1,
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('companies', [
            'name' => 'Blocked Company',
        ]);
    }

    public function test_company_store_validates_unique_fields_and_parent_id(): void
    {
        $creator = $this->createCreator();

        $existing = Company::factory()->create([
            'name' => 'Alpha Corp',
            'slug' => 'alpha-corp',
        ]);

        $this->actingAs($creator)
            ->post(route('panel.companies.store'), [
                'name' => 'Alpha Corp',
                'slug' => 'alpha-corp',
                'parent_id' => 999999,
            ])
            ->assertSessionHasErrors(['name', 'slug', 'parent_id']);

        $this->assertDatabaseMissing('companies', [
            'slug' => 'alpha-corp-2',
        ]);
        $this->assertDatabaseHas('companies', [
            'id' => $existing->id,
        ]);
    }

    public function test_company_update_rejects_self_parent(): void
    {
        $creator = $this->createCreator();

        $target = Company::factory()->create([
            'name' => 'Beta Corp',
            'slug' => 'beta-corp',
        ]);

        $this->actingAs($creator)
            ->put(route('panel.companies.update', $target), [
                'name' => $target->name,
                'slug' => $target->slug,
                'parent_id' => $target->id,
            ])
            ->assertSessionHasErrors(['parent_id']);
    }

    public function test_company_creation_auto_generates_slug(): void
    {
        $creator = $this->createCreator();

        $response = $this->actingAs($creator)
            ->post(route('panel.companies.store'), [
                'name' => 'Cloud Core Systems',
            ]);

        $response->assertRedirect(route('panel.companies.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('companies', [
            'name' => 'Cloud Core Systems',
            'slug' => 'cloud-core-systems',
        ]);
    }

    public function test_company_creation_defaults_is_active_to_false(): void
    {
        $creator = $this->createCreator();

        $response = $this->actingAs($creator)
            ->post(route('panel.companies.store'), [
                'name' => 'Cloud Core Systems',
            ]);

        $response->assertRedirect(route('panel.companies.index'));

        $this->assertDatabaseHas('companies', [
            'name' => 'Cloud Core Systems',
            'is_active' => 0,
        ]);
    }
}