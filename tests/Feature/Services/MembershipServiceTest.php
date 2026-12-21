<?php

namespace Tests\Feature\Services;

use App\Models\Company;
use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use App\Services\MembershipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Tests\TestCase;

class MembershipServiceTest extends TestCase
{
    use RefreshDatabase;

    private MembershipService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new MembershipService();
    }

    private function makeDepartment(Company $company, string $suffix = 'dept'): Department
    {
        return Department::create([
            'company_id' => $company->id,
            'name'       => 'دپارتمان',
            'slug'       => $suffix . '-' . $company->id . '-' . uniqid(),
        ]);
    }

    private function makeRole(?int $companyId, string $suffix = 'role'): Role
    {
        return Role::create([
            'company_id' => $companyId,
            'name'       => 'نقش',
            'slug'       => $suffix . '-' . uniqid(),
        ]);
    }

    public function test_creator_scope_and_company_access(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);
        $companyB = Company::factory()->create(['is_active' => true]);

        $this->assertTrue($this->service->isCreator($creator));
        $this->assertNull($this->service->resolveCompanyScope($creator));
        $this->assertTrue($this->service->canAccessCompany($creator, (int) $companyB->id));
    }

    public function test_regular_user_scope_and_company_access(): void
    {
        $companyA = Company::factory()->create(['is_active' => true]);
        $companyB = Company::factory()->create(['is_active' => true]);
        $userA = User::factory()->create(['level' => 'user', 'company_id' => $companyA->id]);

        $this->assertEquals((int) $companyA->id, $this->service->resolveCompanyScope($userA));
        $this->assertTrue($this->service->canAccessCompany($userA, (int) $companyA->id));
        $this->assertFalse($this->service->canAccessCompany($userA, (int) $companyB->id));
        $this->assertFalse($this->service->canAccessCompany($userA, null));
    }

    public function test_assignable_roles_includes_company_and_global_roles(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();
        $targetUser = User::factory()->create(['level' => 'user', 'company_id' => $companyA->id]);

        $roleA = $this->makeRole($companyA->id, 'role-a');
        $roleB = $this->makeRole($companyB->id, 'role-b');
        $globalRole = $this->makeRole(null, 'role-global');

        $assignable = $this->service->getAssignableRolesForUser($targetUser);

        $this->assertTrue($assignable->contains('id', $roleA->id));
        $this->assertTrue($assignable->contains('id', $globalRole->id));
        $this->assertFalse($assignable->contains('id', $roleB->id));
    }

    public function test_role_validation_rejects_foreign_company_roles(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();

        $roleA = $this->makeRole($companyA->id, 'role-a');
        $roleB = $this->makeRole($companyB->id, 'role-b');
        $globalRole = $this->makeRole(null, 'role-global');

        $this->assertFalse($this->service->hasInvalidRolesForCompany([$roleA->id, $globalRole->id], (int) $companyA->id));
        $this->assertTrue($this->service->hasInvalidRolesForCompany([$roleA->id, $roleB->id], (int) $companyA->id));
    }

    public function test_update_membership_updates_company_department_and_roles_for_creator(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();

        $deptA = $this->makeDepartment($companyA, 'a');
        $deptB = $this->makeDepartment($companyB, 'b');

        $roleB = $this->makeRole($companyB->id, 'b');

        $targetUser = User::factory()->create([
            'name'          => 'نام قدیم',
            'email'         => 'old@example.com',
            'level'         => 'user',
            'company_id'    => $companyA->id,
            'department_id' => $deptA->id,
        ]);

        $request = Request::create('/panel/memberships/' . $targetUser->id, 'PUT', [
            'name'          => 'نام جدید',
            'email'         => 'new@example.com',
            'company_id'    => $companyB->id,
            'department_id' => $deptB->id,
            'roles'         => [$roleB->id],
        ]);

        $this->service->updateMembership($request, $creator, $targetUser);
        $targetUser->refresh();

        $this->assertEquals('نام جدید', $targetUser->name);
        $this->assertEquals('new@example.com', $targetUser->email);
        $this->assertEquals((int) $companyB->id, (int) $targetUser->company_id);
        $this->assertEquals((int) $deptB->id, (int) $targetUser->department_id);
        $this->assertTrue($targetUser->roles()->where('roles.id', $roleB->id)->exists());
    }

    public function test_update_membership_throws_when_department_does_not_belong_to_company(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();

        $deptA = $this->makeDepartment($companyA, 'a');
        $deptB = $this->makeDepartment($companyB, 'b');

        $targetUser = User::factory()->create([
            'level'         => 'user',
            'company_id'    => $companyA->id,
            'department_id' => $deptA->id,
        ]);

        $request = Request::create('/panel/memberships/' . $targetUser->id, 'PUT', [
            'company_id'    => $companyA->id,
            'department_id' => $deptB->id,
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->service->updateMembership($request, $creator, $targetUser);
    }
}