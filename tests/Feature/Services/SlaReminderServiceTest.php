<?php

namespace Tests\Feature\Services;

use App\Models\Company;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use App\Notifications\TicketNotification;
use App\Services\SlaReminderService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SlaReminderServiceTest extends TestCase
{
    use RefreshDatabase;

    private SlaReminderService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new SlaReminderService();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeTicket(Company $company, User $author, User $assigned, Carbon $start, Carbon $due): Ticket
    {
        $department = Department::create([
            'company_id' => $company->id,
            'name'       => 'پشتیبانی',
            'slug'       => 'support-' . $company->id . '-' . uniqid(),
        ]);

        $category = TicketCategory::create([
            'name' => 'عمومی',
            'slug' => 'general-' . uniqid(),
        ]);

        return Ticket::create([
            'company_id'             => $company->id,
            'target_company_id'      => $company->id,
            'department_id'          => $department->id,
            'category_id'            => $category->id,
            'user_id'                => $author->id,
            'assigned_to'            => $assigned->id,
            'subject'                => 'تیکت SLA',
            'description'            => 'شرح تیکت',
            'priority'               => 'high',
            'status'                 => 'open',
            'sla_started_at'         => $start,
            'sla_due_at'             => $due,
            'last_sla_reminder_step' => -1,
            'sla_reminder_user_id'   => null,
            'last_sla_reminder_at'   => null,
        ]);
    }

    public function test_send_initial_reminder_updates_tracking_fields_and_notifies_assigned(): void
    {
        Notification::fake();

        $now = Carbon::parse('2026-12-12 10:00:00');
        Carbon::setTestNow($now);

        $company = Company::factory()->create();
        $author = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);
        $assigned = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);

        $ticket = $this->makeTicket($company, $author, $assigned, $now, $now->copy()->addHours(2));

        $this->service->sendInitialReminder($ticket);

        $ticket->refresh();
        $this->assertEquals(0, (int) $ticket->last_sla_reminder_step);
        $this->assertEquals((int) $assigned->id, (int) $ticket->sla_reminder_user_id);
        $this->assertNotNull($ticket->last_sla_reminder_at);

        Notification::assertSentTo($assigned, TicketNotification::class);
    }

    public function test_process_due_reminders_resets_when_assigned_changes(): void
    {
        Notification::fake();

        $start = Carbon::parse('2026-12-12 10:00:00');
        $due = $start->copy()->addHours(4);

        $company = Company::factory()->create();
        $author = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);
        $firstAssignee = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);
        $secondAssignee = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);

        Carbon::setTestNow($start);
        $ticket = $this->makeTicket($company, $author, $firstAssignee, $start, $due);
        $this->service->sendInitialReminder($ticket);

        $ticket->update(['assigned_to' => $secondAssignee->id]);
        $sentAfterReassign = $this->service->processDueReminders();

        $this->assertEquals(1, $sentAfterReassign);

        $ticket->refresh();
        $this->assertEquals((int) $secondAssignee->id, (int) $ticket->sla_reminder_user_id);
        $this->assertEquals(0, (int) $ticket->last_sla_reminder_step);
    }

    public function test_process_due_reminders_skips_after_assigned_reply(): void
    {
        Notification::fake();

        $start = Carbon::parse('2026-12-12 10:00:00');
        $due = $start->copy()->addHours(4);

        $company = Company::factory()->create();
        $author = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);
        $assignee = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);

        Carbon::setTestNow($start);
        $ticket = $this->makeTicket($company, $author, $assignee, $start, $due);
        $this->service->sendInitialReminder($ticket);

        Carbon::setTestNow($start->copy()->addMinutes(130));
        $ticket->comments()->create([
            'user_id'     => $assignee->id,
            'message'     => 'پاسخ کارشناس',
            'is_internal' => false,
            'created_at'  => $start->copy()->addMinutes(125),
        ]);

        $sentAfterReply = $this->service->processDueReminders();
        $this->assertEquals(0, $sentAfterReply);
    }
}