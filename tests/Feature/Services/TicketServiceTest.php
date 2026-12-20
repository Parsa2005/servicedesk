<?php

namespace Tests\Feature\Services;

use App\Models\Company;
use App\Models\Department;
use App\Models\Sla;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use App\Notifications\TicketNotification;
use App\Services\TicketService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TicketServiceTest extends TestCase
{
    use RefreshDatabase;

    private TicketService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new TicketService();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeDepartment(Company $company, string $suffix = 'dept'): Department
    {
        return Department::create([
            'company_id' => $company->id,
            'name'       => 'دپارتمان تست',
            'slug'       => $suffix . '-' . $company->id . '-' . uniqid(),
        ]);
    }

    private function makeCategory(string $suffix = 'cat'): TicketCategory
    {
        return TicketCategory::create([
            'name' => 'دسته‌بندی تست',
            'slug' => $suffix . '-' . uniqid(),
        ]);
    }

    private function createTicketFixture(Company $company, Department $department, TicketCategory $category, User $author, array $overrides = []): Ticket
    {
        return Ticket::create(array_merge([
            'company_id'        => $company->id,
            'target_company_id' => $company->id,
            'department_id'     => $department->id,
            'category_id'       => $category->id,
            'user_id'           => $author->id,
            'subject'           => 'تیکت پشتیبانی',
            'description'       => 'شرح مشکل',
            'priority'          => 'normal',
            'status'            => 'open',
        ], $overrides));
    }

    public function test_create_ticket_sets_open_status_and_sla_due_at_from_company_sla(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-12 08:00:00'));

        $company = Company::factory()->create();
        $department = $this->makeDepartment($company);
        $category = $this->makeCategory();
        $user = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);

        Sla::create([
            'company_id' => $company->id,
            'priority'   => 'high',
            'hours'      => 6,
        ]);

        $request = Request::create('/tickets', 'POST', [
            'target_company_id' => $company->id,
            'department_id'     => $department->id,
            'category_id'       => $category->id,
            'priority'          => 'high',
            'subject'           => 'خطای گزارش‌گیری',
            'message'           => 'جزئیات خطا',
        ]);

        $ticket = $this->service->createTicket($request, $user);

        $this->assertInstanceOf(Ticket::class, $ticket);
        $this->assertSame('open', $ticket->status);
        $this->assertSame('2026-12-12 14:00:00', Carbon::parse($ticket->sla_due_at)->format('Y-m-d H:i:s'));
    }

    public function test_create_ticket_stores_uploaded_attachments(): void
    {
        Storage::fake('local');

        $company = Company::factory()->create();
        $department = $this->makeDepartment($company);
        $category = $this->makeCategory();
        $user = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);
        $file = UploadedFile::fake()->create('spec.pdf', 50);

        $request = Request::create('/tickets', 'POST', [
            'target_company_id' => $company->id,
            'department_id'     => $department->id,
            'category_id'       => $category->id,
            'priority'          => 'high',
            'subject'           => 'خطای گزارش‌گیری',
            'message'           => 'جزئیات خطا',
        ], [], [
            'attachments' => [$file],
        ]);

        $ticket = $this->service->createTicket($request, $user);

        $this->assertCount(1, $ticket->attachments);
        Storage::disk('local')->assertExists($ticket->attachments->first()->file_path);
    }

    public function test_update_ticket_updates_fields_and_recalculates_sla_due_at(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-12 09:00:00'));

        $company = Company::factory()->create();
        $department = $this->makeDepartment($company);
        $category = $this->makeCategory();
        $user = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);

        $ticket = $this->createTicketFixture($company, $department, $category, $user, [
            'subject'     => 'موضوع اولیه',
            'description' => 'شرح اولیه',
            'priority'    => 'low',
        ]);

        $request = Request::create('/tickets/' . $ticket->id, 'PUT', [
            'target_company_id' => $company->id,
            'department_id'     => $department->id,
            'category_id'       => $category->id,
            'priority'          => 'critical',
            'subject'           => 'موضوع جدید',
            'message'           => 'شرح جدید',
        ]);

        $this->service->updateTicket($request, $ticket);
        $ticket->refresh();

        $this->assertSame('موضوع جدید', $ticket->subject);
        $this->assertSame('شرح جدید', $ticket->description);
        $this->assertSame('2026-12-12 11:00:00', Carbon::parse($ticket->sla_due_at)->format('Y-m-d H:i:s'));
    }

    public function test_update_ticket_resets_sla_reminder_step_and_timestamp(): void
    {
        $company = Company::factory()->create();
        $department = $this->makeDepartment($company);
        $category = $this->makeCategory();
        $user = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);

        $ticket = $this->createTicketFixture($company, $department, $category, $user, [
            'last_sla_reminder_step' => 2,
            'last_sla_reminder_at'   => now()->subMinutes(10),
        ]);

        $request = Request::create('/tickets/' . $ticket->id, 'PUT', [
            'target_company_id' => $company->id,
            'department_id'     => $department->id,
            'category_id'       => $category->id,
            'priority'          => 'critical',
            'subject'           => 'موضوع جدید',
            'message'           => 'شرح جدید',
        ]);

        $this->service->updateTicket($request, $ticket);
        $ticket->refresh();

        $this->assertSame(-1, (int) $ticket->last_sla_reminder_step);
        $this->assertNull($ticket->last_sla_reminder_at);
    }

    public function test_add_comment_updates_assigned_user_and_status_with_log_message(): void
    {
        Notification::fake();

        $company = Company::factory()->create(['name' => 'شرکت اصلی']);
        $department = $this->makeDepartment($company, 'tech');
        $category = $this->makeCategory();

        $author = User::factory()->create(['name' => 'کاربر شاکی', 'level' => 'user', 'company_id' => $company->id]);
        $staff = User::factory()->create(['name' => 'پشتیبان یک', 'level' => 'user', 'company_id' => $company->id]);
        $newAssignee = User::factory()->create([
            'name'          => 'کارشناس دو',
            'level'         => 'user',
            'company_id'    => $company->id,
            'department_id' => $department->id,
        ]);

        $ticket = $this->createTicketFixture($company, $department, $category, $author);

        $request = Request::create('/tickets/' . $ticket->id . '/comments', 'POST', [
            'body'        => 'بررسی انجام شد',
            'assigned_to' => $newAssignee->id,
        ]);

        [$updatedTicket, $comment] = $this->service->addComment($request, $ticket, $staff);

        $this->assertSame('in_progress', $updatedTicket->status);
        $this->assertSame((int) $newAssignee->id, (int) $updatedTicket->assigned_to);
        $this->assertStringContainsString('ارجاع سیستم', $comment->message);
    }

    public function test_add_comment_stores_attachments_and_notifies_participants(): void
    {
        Notification::fake();
        Storage::fake('local');

        $company = Company::factory()->create(['name' => 'شرکت اصلی']);
        $department = $this->makeDepartment($company, 'tech');
        $category = $this->makeCategory();

        $author = User::factory()->create(['name' => 'کاربر شاکی', 'level' => 'user', 'company_id' => $company->id]);
        $staff = User::factory()->create(['name' => 'پشتیبان یک', 'level' => 'user', 'company_id' => $company->id]);
        $newAssignee = User::factory()->create([
            'name'          => 'کارشناس دو',
            'level'         => 'user',
            'company_id'    => $company->id,
            'department_id' => $department->id,
        ]);

        $ticket = $this->createTicketFixture($company, $department, $category, $author);
        $attachment = UploadedFile::fake()->create('log.txt', 10);

        $request = Request::create('/tickets/' . $ticket->id . '/comments', 'POST', [
            'body'        => 'بررسی انجام شد',
            'assigned_to' => $newAssignee->id,
        ], [], [
            'attachments' => [$attachment],
        ]);

        [, $comment] = $this->service->addComment($request, $ticket, $staff);

        $this->assertCount(1, $comment->attachments);
        Storage::disk('local')->assertExists($comment->attachments->first()->file_path);

        Notification::assertSentTo($author, TicketNotification::class);
        Notification::assertSentTo($newAssignee, TicketNotification::class);
    }
}