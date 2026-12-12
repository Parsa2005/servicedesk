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

    private function makeTicket(Company $company, User $author, User $assignee, Carbon $start, Carbon $due): Ticket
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
            'assigned_to'            => $assignee->id,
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

    public function test_send_initial_reminder_updates_tracking_fields_and_notifies_assignee(): void
    {
        Notification::fake();

        $now = Carbon::parse('2026-12-12 10:00:00');
        Carbon::setTestNow($now);

        $company = Company::factory()->create();
        $author = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);
        $assignee = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);

        $ticket = $this->makeTicket($company, $author, $assignee, $now, $now->copy()->addHours(2));

        $this->service->sendInitialReminder($ticket);

        $ticket->refresh();
        $this->assertEquals(0, (int) $ticket->last_sla_reminder_step);
        $this->assertEquals((int) $assignee->id, (int) $ticket->sla_reminder_user_id);
        $this->assertNotNull($ticket->last_sla_reminder_at);

        Notification::assertSentTo($assignee, TicketNotification::class);

        Carbon::setTestNow();
    }

    public function test_process_due_reminders_resets_when_assignee_changes_and_skips_after_assignee_reply(): void
    {
        Notification::fake();

        $start = Carbon::parse('2026-12-12 10:00:00');
        $due = $start->copy()->addHours(4); // 240 minutes total

        $company = Company::factory()->create();
        $author = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);
        $firstAssignee = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);
        $secondAssignee = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);

        Carbon::setTestNow($start);
        $ticket = $this->makeTicket($company, $author, $firstAssignee, $start, $due);
        $this->service->sendInitialReminder($ticket);

        // تغییر کارشناس مسئول باید مرحله را ریست کرده و یادآوری اولیه برای کارشناس جدید بفرستد
        $ticket->update(['assigned_to' => $secondAssignee->id]);
        $sentAfterReassign = $this->service->processDueReminders();

        $this->assertEquals(1, $sentAfterReassign);
        $ticket->refresh();
        $this->assertEquals((int) $secondAssignee->id, (int) $ticket->sla_reminder_user_id);
        $this->assertEquals(0, (int) $ticket->last_sla_reminder_step);

        // اگر کارشناس جدید بعد از یادآوری پاسخ بدهد، در گام بعدی یادآوری ارسال نمی‌شود
        Carbon::setTestNow($start->copy()->addMinutes(130));
        $ticket->comments()->create([
            'user_id'     => $secondAssignee->id,
            'message'     => 'پاسخ کارشناس',
            'is_internal' => false,
            'created_at'  => $start->copy()->addMinutes(125),
        ]);

        $sentAfterReply = $this->service->processDueReminders();
        $this->assertEquals(0, $sentAfterReply);

        Carbon::setTestNow();
    }
}