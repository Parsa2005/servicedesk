<?php

namespace Tests\Feature\Policies;

use App\Models\Company;
use App\Models\User;
use App\Policies\UserPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserPolicyTest extends TestCase
{
    use RefreshDatabase;

    private UserPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new UserPolicy();
    }

    public function test_creator_can_view_any_update_and_delete_other_users(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);
        $company = Company::factory()->create();
        $target = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);

        $this->assertTrue($this->policy->viewAny($creator));
        $this->assertTrue($this->policy->update($creator, $target));
        $this->assertTrue($this->policy->delete($creator, $target));
    }

    public function test_creator_cannot_delete_self(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);

        $this->assertFalse($this->policy->delete($creator, $creator));
    }

    public function test_regular_user_cannot_view_any_users(): void
    {
        $company = Company::factory()->create();
        $user = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);

        $this->assertFalse($this->policy->viewAny($user));
    }

    public function test_regular_user_cannot_update_or_delete_same_company_user(): void
    {
        $company = Company::factory()->create();
        $user = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);
        $target = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);

        $this->assertFalse($this->policy->update($user, $target));
        $this->assertFalse($this->policy->delete($user, $target));
    }

    public function test_regular_user_cannot_update_or_delete_other_company_user(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();
        $userA = User::factory()->create(['level' => 'user', 'company_id' => $companyA->id]);
        $targetB = User::factory()->create(['level' => 'user', 'company_id' => $companyB->id]);

        $this->assertFalse($this->policy->update($userA, $targetB));
        $this->assertFalse($this->policy->delete($userA, $targetB));
    }

    public function test_user_without_company_cannot_update_or_delete_company_user(): void
    {
        $company = Company::factory()->create();
        $authWithoutCompany = User::factory()->create(['level' => 'admin', 'company_id' => null]);
        $targetUser = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);

        $this->assertFalse($this->policy->update($authWithoutCompany, $targetUser));
        $this->assertFalse($this->policy->delete($authWithoutCompany, $targetUser));
    }
}