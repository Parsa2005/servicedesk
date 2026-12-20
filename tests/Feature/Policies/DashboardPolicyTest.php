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

    public function test_regular_user_can_view_dashboard_and_reports(): void
    {
        $user = User::factory()->create(['level' => 'user']);

        $this->assertTrue($this->policy->view($user));
        $this->assertTrue($this->policy->reports($user));
    }

    public function test_creator_can_view_dashboard_and_reports(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);

        $this->assertTrue($this->policy->view($creator));
        $this->assertTrue($this->policy->reports($creator));
    }
}