<?php

namespace Tests\Feature\Policies;

use App\Models\Attachment;
use App\Models\Company;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketComment;
use App\Models\User;
use App\Policies\AttachmentPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttachmentPolicyTest extends TestCase
{
    use RefreshDatabase;

    private AttachmentPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new AttachmentPolicy();
    }

    private function makeDepartment(Company $company, string $suffix = 'support'): Department
    {
        return Department::create([
            'company_id' => $company->id,
            'name'       => 'پشتیبانی',
            'slug'       => $suffix . '-' . $company->id . '-' . uniqid(),
        ]);
    }

    private function makeCategory(string $suffix = 'general'): TicketCategory
    {
        return TicketCategory::create([
            'name' => 'عمومی',
            'slug' => $suffix . '-' . uniqid(),
        ]);
    }

    public function test_creator_can_download_any_ticket_attachment(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);
        $owner = User::factory()->create(['level' => 'user']);
        $company = Company::factory()->create();
        $department = $this->makeDepartment($company);
        $category = $this->makeCategory();

        $ticket = Ticket::create([
            'company_id'        => $company->id,
            'target_company_id' => $company->id,
            'department_id'     => $department->id,
            'category_id'       => $category->id,
            'user_id'           => $owner->id,
            'subject'           => 'تیکت دارای فایل',
            'description'       => 'شرح تیکت',
            'priority'          => 'normal',
            'status'            => 'open',
        ]);

        $attachment = Attachment::create([
            'attachable_type' => Ticket::class,
            'attachable_id'   => $ticket->id,
            'ticket_id'       => $ticket->id,
            'file_path'       => 'ticket-attachments/test.pdf',
            'file_name'       => 'test.pdf',
        ]);

        $this->assertTrue($this->policy->download($creator, $attachment));
    }

    public function test_owner_and_assigned_user_can_download_while_stranger_cannot(): void
    {
        $company = Company::factory()->create();
        $department = $this->makeDepartment($company);
        $category = $this->makeCategory();
        $owner = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);
        $assigned = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);
        $stranger = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);

        $ticket = Ticket::create([
            'company_id'        => $company->id,
            'target_company_id' => $company->id,
            'department_id'     => $department->id,
            'category_id'       => $category->id,
            'user_id'           => $owner->id,
            'assigned_to'       => $assigned->id,
            'subject'           => 'تیکت با فایل پیوست',
            'description'       => 'شرح تیکت',
            'priority'          => 'normal',
            'status'            => 'open',
        ]);

        $attachment = Attachment::create([
            'attachable_type' => Ticket::class,
            'attachable_id'   => $ticket->id,
            'ticket_id'       => $ticket->id,
            'file_path'       => 'ticket-attachments/doc.txt',
            'file_name'       => 'doc.txt',
        ]);

        $this->assertTrue($this->policy->download($owner, $attachment));
        $this->assertTrue($this->policy->download($assigned, $attachment));
        $this->assertFalse($this->policy->download($stranger, $attachment));
    }

    public function test_comment_attachment_resolves_parent_ticket_and_denies_when_orphan(): void
    {
        $company = Company::factory()->create();
        $department = $this->makeDepartment($company);
        $category = $this->makeCategory();
        $owner = User::factory()->create(['level' => 'user']);
        $other = User::factory()->create(['level' => 'user']);

        $ticket = Ticket::create([
            'company_id'        => $company->id,
            'target_company_id' => $company->id,
            'department_id'     => $department->id,
            'category_id'       => $category->id,
            'user_id'           => $owner->id,
            'subject'           => 'تیکت کامنت‌دار',
            'description'       => 'شرح',
            'priority'          => 'normal',
            'status'            => 'open',
        ]);

        $comment = TicketComment::create([
            'ticket_id' => $ticket->id,
            'user_id'   => $owner->id,
            'message'   => 'پاسخ با فایل',
        ]);

        $commentAttachment = Attachment::create([
            'ticket_id'         => $ticket->id,
            'ticket_comment_id' => $comment->id,
            'file_path'         => 'ticket-comment-attachments/reply.png',
            'file_name'         => 'reply.png',
        ]);

        // جایگزینِ Attachment::create قبلی برای حالت orphan
        $orphanAttachment = new Attachment([
            'ticket_id'         => null,
            'ticket_comment_id' => null,
            'file_path'         => 'ticket-attachments/missing.png',
            'file_name'         => 'missing.png',
        ]);

        $this->assertTrue($this->policy->download($owner, $commentAttachment));
        $this->assertFalse($this->policy->download($other, $commentAttachment));
        $this->assertFalse($this->policy->download($owner, $orphanAttachment));
    }
}