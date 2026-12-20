<?php

namespace Tests\Feature\Policies;

use App\Models\Company;
use App\Models\User;
use App\Policies\MembershipPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MembershipPolicyTest extends TestCase
{
    use RefreshDatabase;

    private MembershipPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new MembershipPolicy();
    }

    public function test_creator_can_view_any_and_update_any_user(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);
        $target = User::factory()->create(['level' => 'user']);

        $this->assertTrue($this->policy->viewAny($creator));
        $this->assertTrue($this->policy->update($creator, $target));
    }

    public function test_regular_user_cannot_view_any_membership(): void
    {
        $company = Company::factory()->create();
        $user = User::factory()->create([
            'level'      => 'user',
            'company_id' => $company->id,
        ]);

        $this->assertFalse($this->policy->viewAny($user));
    }

    public function test_regular_user_cannot_update_other_company_user(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();

        $userA = User::factory()->create([
            'level'      => 'user',
            'company_id' => $companyA->id,
        ]);
        $userB = User::factory()->create([
            'level'      => 'user',
            'company_id' => $companyB->id,
        ]);

        $this->assertFalse($this->policy->update($userA, $userB));
    }

    public function test_user_in_same_company_without_edit_permission_cannot_update(): void
    {
        $company = Company::factory()->create();

        $authUser = User::factory()->create([
            'level'      => 'user',
            'company_id' => $company->id,
        ]);
        $targetUser = User::factory()->create([
            'level'      => 'user',
            'company_id' => $company->id,
        ]);

        $this->assertFalse($this->policy->update($authUser, $targetUser));
    }
}