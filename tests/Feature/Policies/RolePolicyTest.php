<?php

namespace Tests\Feature\Policies;

use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use App\Policies\RolePolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RolePolicyTest extends TestCase
{
    use RefreshDatabase;

    private RolePolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new RolePolicy();
    }

    private function makeRole(?int $companyId, string $suffix = 'role'): Role
    {
        return Role::create([
            'company_id' => $companyId,
            'name'       => 'نقش تست',
            'slug'       => $suffix . '-' . uniqid(),
        ]);
    }

    public function test_creator_can_view_any_and_create_roles(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);

        $this->assertTrue($this->policy->viewAny($creator));
        $this->assertTrue($this->policy->create($creator));
    }

    public function test_creator_can_view_update_and_delete_role(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);
        $company = Company::factory()->create();
        $role = $this->makeRole($company->id);

        $this->assertTrue($this->policy->view($creator, $role));
        $this->assertTrue($this->policy->update($creator, $role));
        $this->assertTrue($this->policy->delete($creator, $role));
    }

    public function test_user_without_permissions_cannot_view_any_or_create_roles(): void
    {
        $company = Company::factory()->create();
        $user = User::factory()->create([
            'level'      => 'user',
            'company_id' => $company->id,
        ]);

        $this->assertFalse($this->policy->viewAny($user));
        $this->assertFalse($this->policy->create($user));
    }

    public function test_user_without_permissions_cannot_manage_own_company_role(): void
    {
        $company = Company::factory()->create();
        $user = User::factory()->create([
            'level'      => 'user',
            'company_id' => $company->id,
        ]);
        $role = $this->makeRole($company->id, 'role-a');

        $this->assertFalse($this->policy->view($user, $role));
        $this->assertFalse($this->policy->update($user, $role));
        $this->assertFalse($this->policy->delete($user, $role));
    }

    public function test_user_without_permissions_cannot_view_other_or_global_roles(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();
        $user = User::factory()->create([
            'level'      => 'user',
            'company_id' => $companyA->id,
        ]);

        $roleB = $this->makeRole($companyB->id, 'role-b');
        $globalRole = $this->makeRole(null, 'global-role');

        $this->assertFalse($this->policy->view($user, $roleB));
        $this->assertFalse($this->policy->view($user, $globalRole));
    }

    public function test_user_without_company_cannot_access_company_scoped_role(): void
    {
        $company = Company::factory()->create();
        $role = $this->makeRole($company->id);

        $userWithoutCompany = User::factory()->create([
            'level'      => 'admin',
            'company_id' => null,
        ]);

        $this->assertFalse($this->policy->view($userWithoutCompany, $role));
        $this->assertFalse($this->policy->update($userWithoutCompany, $role));
        $this->assertFalse($this->policy->delete($userWithoutCompany, $role));
    }
}