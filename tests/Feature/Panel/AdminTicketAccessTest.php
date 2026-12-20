<?php

namespace Tests\Feature\Panel;

use App\Models\Company;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AdminTicketAccessTest extends TestCase
{
    use RefreshDatabase;

    private function createCreator(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'level' => 'creator',
        ], $attributes));
    }

    public function test_guest_cannot_access_panel_menu(): void
    {
        $this->get(route('panel.menu'))
            ->assertRedirect(route('login'));
    }

    public function test_guest_cannot_access_panel_tickets_index(): void
    {
        if (! Route::has('panel.tickets.index')) {
            $this->markTestSkipped('Route [panel.tickets.index] is not defined.');
        }

        $this->get(route('panel.tickets.index'))
            ->assertRedirect(route('login'));
    }

    public function test_regular_user_cannot_access_panel_menu(): void
    {
        $user = User::factory()->create(['level' => 'user']);

        $this->actingAs($user)
            ->get(route('panel.menu'))
            ->assertForbidden();
    }

    public function test_regular_user_cannot_close_ticket(): void
    {
        $user = User::factory()->create(['level' => 'user']);
        $ticket = Ticket::factory()->create();

        $this->actingAs($user)
            ->put(route('panel.tickets.close', $ticket))
            ->assertForbidden();
    }

    public function test_creator_can_close_open_ticket(): void
    {
        $creator = $this->createCreator();
        $ticket = Ticket::factory()->create(['status' => 'open']);

        $this->actingAs($creator)
            ->put(route('panel.tickets.close', $ticket))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('closed', $ticket->fresh()->status);
    }

    public function test_creator_cannot_close_already_closed_ticket(): void
    {
        $creator = $this->createCreator();
        $ticket = Ticket::factory()->create(['status' => 'closed']);

        $this->actingAs($creator)
            ->put(route('panel.tickets.close', $ticket))
            ->assertRedirect()
            ->assertSessionHas('error');
    }

    public function test_admin_from_another_company_cannot_close_ticket(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();

        $adminA = User::factory()->create([
            'level'      => 'admin',
            'company_id' => $companyA->id,
        ]);

        $ticketB = Ticket::factory()->create([
            'company_id'        => $companyB->id,
            'target_company_id' => $companyB->id,
            'status'            => 'open',
        ]);

        $this->actingAs($adminA)
            ->put(route('panel.tickets.close', $ticketB))
            ->assertForbidden();
    }

    public function test_admin_from_another_company_cannot_assign_ticket(): void
    {
        if (! Route::has('panel.tickets.assign')) {
            $this->markTestSkipped('Route [panel.tickets.assign] is not defined.');
        }

        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();

        $adminA = User::factory()->create([
            'level'      => 'admin',
            'company_id' => $companyA->id,
        ]);

        $expertB = User::factory()->create([
            'level'      => 'admin',
            'company_id' => $companyB->id,
        ]);

        $ticketB = Ticket::factory()->create([
            'company_id'        => $companyB->id,
            'target_company_id' => $companyB->id,
            'status'            => 'open',
        ]);

        $this->actingAs($adminA)
            ->post(route('panel.tickets.assign', $ticketB), [
                'assigned_to' => $expertB->id,
            ])
            ->assertForbidden();
    }

    public function test_creator_can_assign_expert_and_move_open_ticket_to_in_progress(): void
    {
        if (! Route::has('panel.tickets.assign')) {
            $this->markTestSkipped('Route [panel.tickets.assign] is not defined.');
        }

        $company = Company::factory()->create();
        $creator = $this->createCreator(['company_id' => $company->id]);
        $expert = User::factory()->create([
            'level'      => 'admin',
            'company_id' => $company->id,
        ]);

        $ticket = Ticket::factory()->create([
            'company_id'        => $company->id,
            'target_company_id' => $company->id,
            'status'            => 'open',
            'assigned_to'       => null,
        ]);

        $response = $this->actingAs($creator)
            ->post(route('panel.tickets.assign', $ticket), [
                'assigned_to' => $expert->id,
            ]);

        $response->assertRedirect();

        $ticket->refresh();
        $this->assertSame($expert->id, (int) $ticket->assigned_to);
        $this->assertSame('in_progress', $ticket->status);
    }

    public function test_assign_requires_valid_assigned_to_user(): void
    {
        if (! Route::has('panel.tickets.assign')) {
            $this->markTestSkipped('Route [panel.tickets.assign] is not defined.');
        }

        $creator = $this->createCreator();
        $ticket = Ticket::factory()->create();

        $this->actingAs($creator)
            ->post(route('panel.tickets.assign', $ticket), [
                'assigned_to' => 999999,
            ])
            ->assertSessionHasErrors('assigned_to');
    }

    public function test_panel_tickets_index_can_filter_by_status(): void
    {
        if (! Route::has('panel.tickets.index')) {
            $this->markTestSkipped('Route [panel.tickets.index] is not defined.');
        }

        $creator = $this->createCreator();
        $openTicket = Ticket::factory()->create(['status' => 'open']);
        Ticket::factory()->create(['status' => 'closed']);

        $this->actingAs($creator)
            ->get(route('panel.tickets.index', ['status' => 'open']))
            ->assertOk()
            ->assertSee((string) $openTicket->id);
    }

    public function test_creator_can_view_ticket_from_another_company(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();
        $creator = $this->createCreator(['company_id' => $companyA->id]);

        $ticketB = Ticket::factory()->create([
            'company_id'        => $companyB->id,
            'target_company_id' => $companyB->id,
            'status'            => 'open',
            'assigned_to'       => null,
        ]);

        if (Route::has('panel.tickets.index')) {
            $this->actingAs($creator)
                ->get(route('panel.tickets.index'))
                ->assertOk()
                ->assertSee((string) $ticketB->id);
        }

        if (Route::has('panel.tickets.show')) {
            $this->actingAs($creator)
                ->get(route('panel.tickets.show', $ticketB))
                ->assertOk();
        }
    }

    public function test_creator_can_assign_and_close_ticket_from_another_company(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();
        $creator = $this->createCreator(['company_id' => $companyA->id]);

        $expertB = User::factory()->create([
            'level'      => 'admin',
            'company_id' => $companyB->id,
        ]);

        $ticketB = Ticket::factory()->create([
            'company_id'        => $companyB->id,
            'target_company_id' => $companyB->id,
            'status'            => 'open',
            'assigned_to'       => null,
        ]);

        if (Route::has('panel.tickets.assign')) {
            $this->actingAs($creator)
                ->post(route('panel.tickets.assign', $ticketB), [
                    'assigned_to' => $expertB->id,
                ])
                ->assertRedirect()
                ->assertSessionHas('success');

            $this->assertSame($expertB->id, (int) $ticketB->fresh()->assigned_to);
        }

        $this->actingAs($creator)
            ->put(route('panel.tickets.close', $ticketB))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('closed', $ticketB->fresh()->status);
    }
}