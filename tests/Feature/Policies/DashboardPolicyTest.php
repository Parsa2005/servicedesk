<?php

namespace Tests\Feature\Policies;

use App\Models\User;
use App\Policies\DashboardPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardPolicyTest extends TestCase
{
    use RefreshDatabase;

    private DashboardPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new DashboardPolicy();
    }

    public function test_view_and_reports_allow_authenticated_user_in_current_policy(): void
    {
        $user = User::factory()->create(['level' => 'user']);
        $creator = User::factory()->create(['level' => 'creator']);

        $this->assertTrue($this->policy->view($user));
        $this->assertTrue($this->policy->reports($user));
        $this->assertTrue($this->policy->view($creator));
        $this->assertTrue($this->policy->reports($creator));
    }
}