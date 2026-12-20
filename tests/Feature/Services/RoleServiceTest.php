<?php

namespace Tests\Feature\Services;

use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class RoleServiceTest extends TestCase
{
    use RefreshDatabase;

    private RoleService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new RoleService();
    }

    private function makePermission(string $slug, string $group = 'tickets'): Permission
    {
        return Permission::create([
            'name'  => 'مجوز ' . $slug,
            'slug'  => $slug . '-' . uniqid(),
            'group' => $group,
        ]);
    }

    public function test_creator_gets_all_companies_for_form(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);
        $companyA = Company::factory()->create(['name' => 'شرکت الف']);
        $companyB = Company::factory()->create(['name' => 'شرکت ب']);

        $companies = $this->service->getCompaniesForForm($creator);

        $this->assertTrue($companies->contains('id', $companyA->id));
        $this->assertTrue($companies->contains('id', $companyB->id));
    }

    public function test_get_grouped_permissions_groups_by_module(): void
    {
        $permA = $this->makePermission('tickets.view', 'tickets');
        $permB = $this->makePermission('users.index', 'users');

        $grouped = $this->service->getGroupedPermissions();

        $this->assertTrue($grouped->has('tickets'));
        $this->assertTrue($grouped->has('users'));
        $this->assertTrue($grouped['tickets']->contains('id', $permA->id));
        $this->assertTrue($grouped['users']->contains('id', $permB->id));
    }

    public function test_get_paginated_roles_filters_global_roles_for_creator(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);
        $companyA = Company::factory()->create();

        $globalRole = Role::create([
            'company_id' => null,
            'name'       => 'نقش عمومی',
            'slug'       => 'global-role-' . uniqid(),
        ]);

        Role::create([
            'company_id' => $companyA->id,
            'name'       => 'نقش شرکت الف',
            'slug'       => 'role-a-' . uniqid(),
        ]);

        $paginator = $this->service->getPaginatedRoles(
            Request::create('/panel/roles', 'GET', ['company_id' => 'global']),
            $creator
        );

        $this->assertCount(1, $paginator->items());
        $this->assertEquals($globalRole->id, $paginator->first()->id);
    }

    public function test_get_paginated_roles_scopes_to_company_for_regular_user(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();

        $regularUser = User::factory()->create([
            'level'      => 'user',
            'company_id' => $companyA->id,
        ]);

        $globalRole = Role::create([
            'company_id' => null,
            'name'       => 'نقش عمومی',
            'slug'       => 'global-role-' . uniqid(),
        ]);

        $roleA = Role::create([
            'company_id' => $companyA->id,
            'name'       => 'نقش شرکت الف',
            'slug'       => 'role-a-' . uniqid(),
        ]);

        $roleB = Role::create([
            'company_id' => $companyB->id,
            'name'       => 'نقش شرکت ب',
            'slug'       => 'role-b-' . uniqid(),
        ]);

        $paginator = $this->service->getPaginatedRoles(
            Request::create('/panel/roles', 'GET'),
            $regularUser
        );

        $ids = collect($paginator->items())->pluck('id')->all();
        $this->assertContains($roleA->id, $ids);
        $this->assertNotContains($roleB->id, $ids);
        $this->assertNotContains($globalRole->id, $ids);
    }

    public function test_resolve_target_company_id_respects_user_scope(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();

        $userA = User::factory()->create([
            'level'      => 'user',
            'company_id' => $companyA->id,
        ]);

        $requestWithOutOfScopeCompany = Request::create('/panel/roles', 'POST', [
            'company_id' => $companyB->id,
        ]);

        $resolved = $this->service->resolveTargetCompanyId($requestWithOutOfScopeCompany, $userA);
        $this->assertEquals((int) $companyA->id, $resolved);
    }

    public function test_create_role_saves_record_and_attaches_permissions(): void
    {
        $company = Company::factory()->create();
        $perm1 = $this->makePermission('roles.view', 'roles');

        $role = $this->service->createRole([
            'name'       => 'مدیر محتوا',
            'slug'       => 'content-manager-' . uniqid(),
            'company_id' => $company->id,
        ], [$perm1->id]);

        $this->assertDatabaseHas('roles', ['id' => $role->id, 'name' => 'مدیر محتوا']);
        $this->assertTrue($role->permissions()->where('permissions.id', $perm1->id)->exists());
    }

    public function test_update_role_updates_attributes_and_syncs_permissions(): void
    {
        $company = Company::factory()->create();
        $perm1 = $this->makePermission('roles.view', 'roles');
        $perm2 = $this->makePermission('roles.edit', 'roles');

        $role = $this->service->createRole([
            'name'       => 'مدیر محتوا',
            'slug'       => 'content-manager-' . uniqid(),
            'company_id' => $company->id,
        ], [$perm1->id]);

        $this->service->updateRole($role, [
            'name'       => 'مدیر ارشد محتوا',
            'slug'       => $role->slug,
            'company_id' => $company->id,
        ], [$perm2->id]);

        $role->refresh();
        $this->assertEquals('مدیر ارشد محتوا', $role->name);
        $this->assertFalse($role->permissions()->where('permissions.id', $perm1->id)->exists());
        $this->assertTrue($role->permissions()->where('permissions.id', $perm2->id)->exists());
    }

    public function test_delete_role_removes_role_and_detaches_relations(): void
    {
        $company = Company::factory()->create();
        $perm1 = $this->makePermission('roles.view', 'roles');
        $user = User::factory()->create(['company_id' => $company->id]);

        $role = $this->service->createRole([
            'name'       => 'مدیر محتوا',
            'slug'       => 'content-manager-' . uniqid(),
            'company_id' => $company->id,
        ], [$perm1->id]);
        $role->users()->attach($user->id);

        $this->service->deleteRole($role);

        $this->assertDatabaseMissing('roles', ['id' => $role->id]);
        $this->assertEquals(0, $role->permissions()->count());
        $this->assertEquals(0, $role->users()->count());
    }
}