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

    public function test_creator_can_perform_all_company_actions(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);
        $company = Company::factory()->create();

        $this->assertTrue($this->policy->viewAny($creator));
        $this->assertTrue($this->policy->create($creator));
        $this->assertTrue($this->policy->update($creator, $company));
        $this->assertTrue($this->policy->delete($creator, $company));
    }

    public function test_user_without_company_cannot_update_or_delete_company(): void
    {
        $company = Company::factory()->create();
        $user = User::factory()->create([
            'level'      => 'admin',
            'company_id' => null,
        ]);

        $this->assertFalse($this->policy->update($user, $company));
        $this->assertFalse($this->policy->delete($user, $company));
    }

    public function test_company_scope_respects_descendant_companies(): void
    {
        $parentCompany = Company::factory()->create();
        $childCompany = Company::factory()->create([
            'parent_id' => $parentCompany->id,
        ]);
        $unrelatedCompany = Company::factory()->create();

        $user = User::factory()->create([
            'level'      => 'admin',
            'company_id' => $parentCompany->id,
        ]);

        $this->assertFalse($this->policy->update($user, $childCompany));
        $this->assertFalse($this->policy->delete($user, $childCompany));
        $this->assertFalse($this->policy->update($user, $unrelatedCompany));
    }
}