<?php

namespace Tests\Feature\Panel;

use App\Models\Company;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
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

    private function createCompanyAdmin(Company $company, array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'level'      => 'admin',
            'company_id' => $company->id,
        ], $attributes));
    }

    private function createCompanyTicket(Company $company, array $attributes = []): Ticket
    {
        return Ticket::factory()->create(array_merge([
            'company_id'        => $company->id,
            'target_company_id' => $company->id,
            'status'            => 'open',
            'assigned_to'       => null,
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

        $adminA = $this->createCompanyAdmin($companyA);
        $ticketB = $this->createCompanyTicket($companyB);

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

        $adminA = $this->createCompanyAdmin($companyA);
        $expertB = $this->createCompanyAdmin($companyB);
        $ticketB = $this->createCompanyTicket($companyB);

        $this->actingAs($adminA)
            ->post(route('panel.tickets.assign', $ticketB), [
                'assigned_to' => $expertB->id,
            ])
            ->assertForbidden();
    }

    public function test_same_company_user_with_reply_permission_cannot_assign_ticket(): void
    {
        if (! Route::has('panel.tickets.assign')) {
            $this->markTestSkipped('Route [panel.tickets.assign] is not defined.');
        }

        $company = Company::factory()->create();
        $user = User::factory()->create([
            'level'      => 'user',
            'company_id' => $company->id,
        ]);
        $expert = $this->createCompanyAdmin($company);
        $ticket = $this->createCompanyTicket($company);

        Gate::define('panel.tickets.assign', fn () => false);

        $this->actingAs($user)
            ->post(route('panel.tickets.assign', $ticket), [
                'assigned_to' => $expert->id,
            ])
            ->assertForbidden();

        $this->assertNull($ticket->fresh()->assigned_to);
    }

    public function test_creator_can_assign_expert_to_open_ticket(): void
    {
        if (! Route::has('panel.tickets.assign')) {
            $this->markTestSkipped('Route [panel.tickets.assign] is not defined.');
        }

        $company = Company::factory()->create();
        $creator = $this->createCreator(['company_id' => $company->id]);
        $expert = $this->createCompanyAdmin($company);
        $ticket = $this->createCompanyTicket($company);

        $response = $this->actingAs($creator)
            ->post(route('panel.tickets.assign', $ticket), [
                'assigned_to' => $expert->id,
            ]);

        $response->assertRedirect();
        $this->assertSame($expert->id, (int) $ticket->fresh()->assigned_to);
    }

    public function test_assigning_expert_moves_open_ticket_to_in_progress(): void
    {
        if (! Route::has('panel.tickets.assign')) {
            $this->markTestSkipped('Route [panel.tickets.assign] is not defined.');
        }

        $company = Company::factory()->create();
        $creator = $this->createCreator(['company_id' => $company->id]);
        $expert = $this->createCompanyAdmin($company);
        $ticket = $this->createCompanyTicket($company);

        $this->actingAs($creator)
            ->post(route('panel.tickets.assign', $ticket), [
                'assigned_to' => $expert->id,
            ])
            ->assertRedirect();

        $this->assertSame('in_progress', $ticket->fresh()->status);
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

    public function test_creator_sees_other_company_ticket_in_index(): void
    {
        if (! Route::has('panel.tickets.index')) {
            $this->markTestSkipped('Route [panel.tickets.index] is not defined.');
        }

        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();
        $creator = $this->createCreator(['company_id' => $companyA->id]);
        $ticketB = $this->createCompanyTicket($companyB);

        $this->actingAs($creator)
            ->get(route('panel.tickets.index'))
            ->assertOk()
            ->assertSee((string) $ticketB->id);
    }

    public function test_creator_can_view_other_company_ticket_show(): void
    {
        if (! Route::has('panel.tickets.show')) {
            $this->markTestSkipped('Route [panel.tickets.show] is not defined.');
        }

        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();
        $creator = $this->createCreator(['company_id' => $companyA->id]);
        $ticketB = $this->createCompanyTicket($companyB);

        $this->actingAs($creator)
            ->get(route('panel.tickets.show', $ticketB))
            ->assertOk();
    }

    public function test_creator_can_assign_other_company_ticket(): void
    {
        if (! Route::has('panel.tickets.assign')) {
            $this->markTestSkipped('Route [panel.tickets.assign] is not defined.');
        }

        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();
        $creator = $this->createCreator(['company_id' => $companyA->id]);
        $expertB = $this->createCompanyAdmin($companyB);
        $ticketB = $this->createCompanyTicket($companyB);

        $this->actingAs($creator)
            ->post(route('panel.tickets.assign', $ticketB), [
                'assigned_to' => $expertB->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame($expertB->id, (int) $ticketB->fresh()->assigned_to);
    }

    public function test_creator_can_close_other_company_ticket(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();
        $creator = $this->createCreator(['company_id' => $companyA->id]);
        $ticketB = $this->createCompanyTicket($companyB);

        $this->actingAs($creator)
            ->put(route('panel.tickets.close', $ticketB))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('closed', $ticketB->fresh()->status);
    }
}