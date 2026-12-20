<?php

namespace Tests\Feature\Policies;

use App\Models\Company;
use App\Models\User;
use App\Policies\SlaPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SlaPolicyTest extends TestCase
{
    use RefreshDatabase;

    private SlaPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new SlaPolicy();
    }

    public function test_creator_can_view_any_sla(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);

        $this->assertTrue($this->policy->viewAny($creator));
    }

    public function test_creator_can_manage_any_company_sla(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();

        $this->assertTrue($this->policy->manageCompany($creator, (int) $companyA->id));
        $this->assertTrue($this->policy->manageCompany($creator, (int) $companyB->id));
    }

    public function test_regular_user_cannot_view_any_sla(): void
    {
        $company = Company::factory()->create();
        $user = User::factory()->create([
            'level'      => 'user',
            'company_id' => $company->id,
        ]);

        $this->assertFalse($this->policy->viewAny($user));
    }

    public function test_regular_user_cannot_manage_company_sla(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();

        $user = User::factory()->create([
            'level'      => 'user',
            'company_id' => $companyA->id,
        ]);

        $this->assertFalse($this->policy->manageCompany($user, (int) $companyA->id));
        $this->assertFalse($this->policy->manageCompany($user, (int) $companyB->id));
    }

    public function test_manage_company_rejects_different_company_id(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();

        $user = User::factory()->create([
            'level'      => 'admin',
            'company_id' => $companyA->id,
        ]);

        $this->assertFalse($this->policy->manageCompany($user, (int) $companyB->id));
    }
}