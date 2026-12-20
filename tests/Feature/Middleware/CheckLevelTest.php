<?php

namespace Tests\Feature\Middleware;

use App\Http\Middleware\CheckLevel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class CheckLevelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['web', CheckLevel::class . ':creator,admin'])
            ->get('/_test/check-level', fn () => response('OK', 200));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/_test/check-level')
            ->assertRedirect(route('login'));
    }

    public function test_disallowed_user_level_receives_403(): void
    {
        $user = User::factory()->create(['level' => 'user']);

        $this->actingAs($user)
            ->get('/_test/check-level')
            ->assertForbidden();
    }

    public function test_allowed_admin_level_passes(): void
    {
        $admin = User::factory()->create(['level' => 'admin']);

        $this->actingAs($admin)
            ->get('/_test/check-level')
            ->assertOk()
            ->assertSee('OK');
    }

    public function test_allowed_creator_level_passes(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);

        $this->actingAs($creator)
            ->get('/_test/check-level')
            ->assertOk()
            ->assertSee('OK');
    }
}