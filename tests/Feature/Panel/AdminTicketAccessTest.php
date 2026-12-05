<?php

namespace Tests\Feature\Panel;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTicketAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_panel_menu(): void
    {
        $response = $this->get(route('panel.menu'));

        $response->assertRedirect(route('login'));
    }

    public function test_regular_user_cannot_close_ticket(): void
    {
        $user = User::factory()->create([
            'level' => 'user',
        ]);

        $ticket = Ticket::factory()->create();

        $response = $this->actingAs($user)
            ->put(route('panel.tickets.close', $ticket));

        $response->assertForbidden();
    }

    public function test_creator_can_close_ticket(): void
    {
        $creator = User::factory()->create([
            'level' => 'creator',
        ]);

        $ticket = Ticket::factory()->create();

        $response = $this->actingAs($creator)
            ->put(route('panel.tickets.close', $ticket));

        $this->assertNotEquals(403, $response->getStatusCode());
        $this->assertNotEquals(404, $response->getStatusCode());
    }
}