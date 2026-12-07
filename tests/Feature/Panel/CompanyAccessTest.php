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

    public function test_creator_can_view_and_create_company(): void
    {
        $creator = User::factory()->create([
            'level' => 'creator',
        ]);

        $this->actingAs($creator)
            ->get(route('panel.companies.index'))
            ->assertOk();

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
        $creator = User::factory()->create([
            'level' => 'creator',
        ]);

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
        $creator = User::factory()->create([
            'level' => 'creator',
        ]);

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
        $creator = User::factory()->create([
            'level' => 'creator',
        ]);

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

    public function test_admin_with_permission_sees_only_companies_in_scope(): void
    {
        $rootCompany = Company::factory()->create(['name' => 'Root Group']);
        $childCompany = Company::factory()->create([
            'name' => 'Child Branch',
            'parent_id' => $rootCompany->id,
        ]);
        $foreignCompany = Company::factory()->create(['name' => 'Foreign Corp']);

        $admin = User::factory()->create([
            'level' => 'admin',
            'company_id' => $rootCompany->id,
        ]);

        $this->givePermissionToAdmin($admin, 'companies.index');

        $response = $this->actingAs($admin)->get(route('panel.companies.index'));

        $response->assertOk()
            ->assertViewHas('companies', function ($companies) use ($rootCompany, $childCompany, $foreignCompany) {
                $ids = $companies->pluck('id')->all();

                return in_array($rootCompany->id, $ids, true)
                    && in_array($childCompany->id, $ids, true)
                    && !in_array($foreignCompany->id, $ids, true);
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
}