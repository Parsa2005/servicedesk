<?php

namespace Tests\Feature\Services;

use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use App\Services\AdminService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AdminServiceTest extends TestCase
{
    use RefreshDatabase;

    private AdminService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new AdminService();
    }

    private function makeRole(Company $company, string $name, string $prefix): Role
    {
        return Role::create([
            'company_id' => $company->id,
            'name'       => $name,
            'slug'       => $prefix . '-' . uniqid(),
        ]);
    }

    public function test_creator_can_filter_users_by_search_and_company(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();

        $userA = User::factory()->create([
            'name'       => 'Ali Rezaei',
            'email'      => 'ali.a@example.com',
            'company_id' => $companyA->id,
            'level'      => 'user',
        ]);

        User::factory()->create([
            'name'       => 'Sara Mohammadi',
            'email'      => 'sara.b@example.com',
            'company_id' => $companyB->id,
            'level'      => 'user',
        ]);

        $request = Request::create('/panel/users', 'GET', [
            'search'     => 'Ali',
            'company_id' => $companyA->id,
        ]);

        $paginator = $this->service->getFilteredUsers($request, $creator);

        $this->assertCount(1, $paginator->items());
        $this->assertEquals($userA->id, $paginator->first()->id);
    }

    public function test_regular_user_scope_is_restricted_to_own_company(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();

        $authUser = User::factory()->create([
            'level'      => 'user',
            'company_id' => $companyA->id,
        ]);

        $sameCompanyUser = User::factory()->create([
            'level'      => 'user',
            'company_id' => $companyA->id,
        ]);

        User::factory()->create([
            'level'      => 'user',
            'company_id' => $companyB->id,
        ]);

        $paginator = $this->service->getFilteredUsers(Request::create('/panel/users', 'GET'), $authUser);
        $ids = collect($paginator->items())->pluck('id')->all();

        $this->assertContains($authUser->id, $ids);
        $this->assertContains($sameCompanyUser->id, $ids);
        $this->assertCount(2, $ids);
    }

    public function test_update_user_syncs_roles_for_admin(): void
    {
        $company = Company::factory()->create();
        $actor = User::factory()->create([
            'level'      => 'admin',
            'company_id' => $company->id,
        ]);
        $user = User::factory()->create([
            'level'      => 'user',
            'company_id' => $company->id,
        ]);
        $role = $this->makeRole($company, 'پشتیبانی', 'support');

        $adminRequest = Request::create('/panel/users/' . $user->id, 'PUT', [
            'level' => 'admin',
            'roles' => [$role->id],
        ]);
        $adminRequest->setUserResolver(fn () => $actor);

        $this->service->updateUser($adminRequest, $user);
        $user->refresh();

        $this->assertEquals('admin', $user->level);
        $this->assertTrue($user->roles()->where('roles.id', $role->id)->exists());
    }

    public function test_update_user_rejects_roles_outside_allowed_company_scope(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();

        $actor = User::factory()->create([
            'level'      => 'admin',
            'company_id' => $companyA->id,
        ]);
        $user = User::factory()->create([
            'level'      => 'user',
            'company_id' => $companyA->id,
        ]);
        $roleB = $this->makeRole($companyB, 'نقش شرکت ب', 'role-b');

        $request = Request::create('/panel/users/' . $user->id, 'PUT', [
            'level' => 'admin',
            'roles' => [$roleB->id],
        ]);
        $request->setUserResolver(fn () => $actor);

        $this->expectException(ValidationException::class);

        $this->service->updateUser($request, $user);
    }

    public function test_creator_can_sync_roles_from_any_company(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();

        $user = User::factory()->create([
            'level'      => 'user',
            'company_id' => $companyA->id,
        ]);
        $roleB = $this->makeRole($companyB, 'نقش سراسری/شرکت ب', 'role-b');

        $request = Request::create('/panel/users/' . $user->id, 'PUT', [
            'level' => 'admin',
            'roles' => [$roleB->id],
        ]);
        $request->setUserResolver(fn () => $creator);

        $this->service->updateUser($request, $user);
        $user->refresh();

        $this->assertTrue($user->roles()->where('roles.id', $roleB->id)->exists());
    }

    public function test_update_user_detaches_roles_when_downgraded_to_user(): void
    {
        $company = Company::factory()->create();
        $actor = User::factory()->create([
            'level'      => 'admin',
            'company_id' => $company->id,
        ]);
        $user = User::factory()->create([
            'level'      => 'admin',
            'company_id' => $company->id,
        ]);
        $role = $this->makeRole($company, 'پشتیبانی', 'support');
        $user->roles()->attach($role->id);

        $downgradeRequest = Request::create('/panel/users/' . $user->id, 'PUT', [
            'level' => 'user',
        ]);
        $downgradeRequest->setUserResolver(fn () => $actor);

        $this->service->updateUser($downgradeRequest, $user);
        $user->refresh();

        $this->assertEquals('user', $user->level);
        $this->assertCount(0, $user->roles);
    }

    public function test_delete_user_detaches_roles_and_deletes_record(): void
    {
        $company = Company::factory()->create();
        $user = User::factory()->create([
            'level'      => 'admin',
            'company_id' => $company->id,
        ]);
        $role = $this->makeRole($company, 'اپراتور', 'operator');
        $user->roles()->attach($role->id);

        $this->service->deleteUser($user);

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('role_user', [
            'user_id' => $user->id,
            'role_id' => $role->id,
        ]);
    }
}