<?php

namespace Tests\Feature\Policies;

use App\Models\Company;
use App\Models\User;
use App\Policies\CompanyPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyPolicyTest extends TestCase
{
    use RefreshDatabase;

    private CompanyPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new CompanyPolicy();
    }

    public function test_creator_can_view_and_create_companies(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);

        $this->assertTrue($this->policy->viewAny($creator));
        $this->assertTrue($this->policy->create($creator));
    }

    public function test_creator_can_update_and_delete_company(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);
        $company = Company::factory()->create();

        $this->assertTrue($this->policy->update($creator, $company));
        $this->assertTrue($this->policy->delete($creator, $company));
    }

    public function test_user_without_company_cannot_update_company(): void
    {
        $company = Company::factory()->create();
        $user = User::factory()->create([
            'level'      => 'admin',
            'company_id' => null,
        ]);

        $this->assertFalse($this->policy->update($user, $company));
    }

    public function test_user_without_company_cannot_delete_company(): void
    {
        $company = Company::factory()->create();
        $user = User::factory()->create([
            'level'      => 'admin',
            'company_id' => null,
        ]);

        $this->assertFalse($this->policy->delete($user, $company));
    }

    public function test_admin_cannot_update_or_delete_descendant_company_without_permission(): void
    {
        $parentCompany = Company::factory()->create();
        $childCompany = Company::factory()->create([
            'parent_id' => $parentCompany->id,
        ]);

        $user = User::factory()->create([
            'level'      => 'admin',
            'company_id' => $parentCompany->id,
        ]);

        $this->assertFalse($this->policy->update($user, $childCompany));
        $this->assertFalse($this->policy->delete($user, $childCompany));
    }

    public function test_admin_cannot_update_unrelated_company(): void
    {
        $parentCompany = Company::factory()->create();
        $unrelatedCompany = Company::factory()->create();

        $user = User::factory()->create([
            'level'      => 'admin',
            'company_id' => $parentCompany->id,
        ]);

        $this->assertFalse($this->policy->update($user, $unrelatedCompany));
    }
}