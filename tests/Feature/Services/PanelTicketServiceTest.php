<?php

namespace Tests\Feature\Services;

use App\Models\Company;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use App\Services\PanelTicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PanelTicketServiceTest extends TestCase
{
    use RefreshDatabase;

    private PanelTicketService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new PanelTicketService();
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

    private function makeTicket(
        Company $company,
        Department $department,
        TicketCategory $category,
        User $author,
        ?User $assigned = null,
        string $status = 'open'
    ): Ticket {
        return Ticket::create([
            'company_id'        => $company->id,
            'target_company_id' => $company->id,
            'department_id'     => $department->id,
            'category_id'       => $category->id,
            'user_id'           => $author->id,
            'assigned_to'       => $assigned?->id,
            'subject'           => 'موضوع تیکت',
            'description'       => 'شرح تیکت',
            'priority'          => 'normal',
            'status'            => $status,
        ]);
    }

    public function test_get_filtered_tickets_returns_empty_when_user_lacks_permission(): void
    {
        $company = Company::factory()->create();
        $dept = $this->makeDepartment($company);
        $cat = $this->makeCategory();
        $author = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);
        $viewer = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);

        $this->makeTicket($company, $dept, $cat, $author);

        $paginator = $this->service->getFilteredTickets(Request::create('/panel/tickets', 'GET'), $viewer);

        $this->assertCount(0, $paginator->items());
    }

    public function test_get_filtered_tickets_filters_by_status_for_creator(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);
        $company = Company::factory()->create();
        $dept = $this->makeDepartment($company);
        $cat = $this->makeCategory();
        $author = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);

        $openTicket = $this->makeTicket($company, $dept, $cat, $author, null, 'open');
        $this->makeTicket($company, $dept, $cat, $author, null, 'closed');

        $request = Request::create('/panel/tickets', 'GET', ['status' => 'open']);
        $paginator = $this->service->getFilteredTickets($request, $creator);

        $this->assertCount(1, $paginator->items());
        $this->assertEquals($openTicket->id, $paginator->first()->id);
    }

    public function test_handle_reply_blocks_third_direct_participant(): void
    {
        $company = Company::factory()->create();
        $dept = $this->makeDepartment($company);
        $cat = $this->makeCategory();

        $author = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);
        $secondUser = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);
        $thirdUser = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);

        $ticket = $this->makeTicket($company, $dept, $cat, $author, null, 'open');

        $ticket->comments()->create([
            'user_id'     => $secondUser->id,
            'message'     => 'پیام نفر دوم',
            'is_internal' => false,
        ]);

        $blockedResult = $this->service->handleReply(
            Request::create('/panel/tickets/' . $ticket->id . '/reply', 'POST', [
                'message'     => 'پیام نفر سوم',
                'is_internal' => false,
            ]),
            $ticket,
            $thirdUser
        );

        $this->assertFalse($blockedResult['status']);
    }

    public function test_handle_reply_updates_status_on_staff_reply(): void
    {
        $company = Company::factory()->create();
        $dept = $this->makeDepartment($company);
        $cat = $this->makeCategory();

        $author = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);
        $secondUser = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);

        $ticket = $this->makeTicket($company, $dept, $cat, $author, null, 'open');

        $staffReplyResult = $this->service->handleReply(
            Request::create('/panel/tickets/' . $ticket->id . '/reply', 'POST', [
                'message'     => 'پاسخ پشتیبان',
                'is_internal' => false,
            ]),
            $ticket,
            $secondUser
        );

        $this->assertTrue($staffReplyResult['status']);
        $ticket->refresh();
        $this->assertEquals('in_progress', $ticket->status);
    }

    public function test_assign_expert_rejects_out_of_scope_user(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();
        $deptA = $this->makeDepartment($companyA, 'a');
        $cat = $this->makeCategory();

        $authUser = User::factory()->create(['level' => 'user', 'company_id' => $companyA->id]);
        $author = User::factory()->create(['level' => 'user', 'company_id' => $companyA->id]);
        $outsideExpert = User::factory()->create(['level' => 'user', 'company_id' => $companyB->id]);

        $ticket = $this->makeTicket($companyA, $deptA, $cat, $author, null, 'open');

        $invalidAssign = $this->service->assignExpert(
            Request::create('/panel/tickets/' . $ticket->id . '/assign', 'POST', [
                'assigned_to' => $outsideExpert->id,
            ]),
            $ticket,
            $authUser
        );

        $this->assertFalse($invalidAssign['status']);
    }

    public function test_assign_expert_assigns_valid_user_and_resets_reminder_step(): void
    {
        $companyA = Company::factory()->create();
        $deptA = $this->makeDepartment($companyA, 'a');
        $cat = $this->makeCategory();

        $authUser = User::factory()->create(['level' => 'user', 'company_id' => $companyA->id]);
        $author = User::factory()->create(['level' => 'user', 'company_id' => $companyA->id]);
        $validExpert = User::factory()->create(['level' => 'user', 'company_id' => $companyA->id]);

        $ticket = $this->makeTicket($companyA, $deptA, $cat, $author, null, 'open');

        $validAssign = $this->service->assignExpert(
            Request::create('/panel/tickets/' . $ticket->id . '/assign', 'POST', [
                'assigned_to' => $validExpert->id,
            ]),
            $ticket,
            $authUser
        );

        $this->assertTrue($validAssign['status']);
        $ticket->refresh();
        $this->assertEquals((int) $validExpert->id, (int) $ticket->assigned_to);
        $this->assertEquals(-1, (int) $ticket->last_sla_reminder_step);
        $this->assertEquals('in_progress', $ticket->status);
    }

    public function test_store_comment_stores_attachment_and_updates_status(): void
    {
        Storage::fake('local');

        $company = Company::factory()->create();
        $dept = $this->makeDepartment($company);
        $cat = $this->makeCategory();

        $author = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);
        $staff = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);

        $ticket = $this->makeTicket($company, $dept, $cat, $author, null, 'open');

        $commentFile = UploadedFile::fake()->create('reply.png', 100);
        $commentRequest = Request::create('/panel/tickets/' . $ticket->id . '/comments', 'POST', [
            'body' => 'متن کامنت با پیوست',
        ], [], [
            'attachment' => $commentFile,
        ]);

        $this->service->storeComment($commentRequest, $ticket, $staff);

        $ticket->refresh();
        $this->assertEquals('in_progress', $ticket->status);
        $this->assertCount(1, $ticket->comments);
        $this->assertCount(1, $ticket->comments->first()->attachments);
        Storage::disk('local')->assertExists($ticket->comments->first()->attachments->first()->file_path);
    }

    public function test_update_ticket_updates_fields_and_stores_attachment(): void
    {
        Storage::fake('local');

        $company = Company::factory()->create();
        $dept = $this->makeDepartment($company);
        $cat = $this->makeCategory();

        $author = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);
        $ticket = $this->makeTicket($company, $dept, $cat, $author, null, 'open');

        $ticketFile = UploadedFile::fake()->create('ticket-doc.png', 100);
        $updateRequest = Request::create('/panel/tickets/' . $ticket->id, 'PUT', [
            'target_company_id' => $company->id,
            'department_id'     => $dept->id,
            'category_id'       => $cat->id,
            'priority'          => 'high',
            'subject'           => 'عنوان ویرایش‌شده',
            'message'           => 'شرح ویرایش‌شده',
        ], [], [
            'attachment' => $ticketFile,
        ]);

        $this->service->updateTicket($updateRequest, $ticket);

        $ticket->refresh();
        $this->assertEquals('عنوان ویرایش‌شده', $ticket->subject);
        $this->assertEquals('شرح ویرایش‌شده', $ticket->description);
        $this->assertEquals('high', $ticket->priority);
        $this->assertCount(1, $ticket->attachments);

        $ticketAttachment = $ticket->attachments->firstWhere('file_name', 'ticket-doc.png');
        $this->assertNotNull($ticketAttachment);
        Storage::disk('local')->assertExists($ticketAttachment->file_path);
    }

    
}