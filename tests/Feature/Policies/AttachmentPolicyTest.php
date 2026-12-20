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

    private function createTicketFixture(array $userAttributes = [], array $ticketOverrides = []): array
    {
        $company = Company::factory()->create();
        $department = $this->makeDepartment($company);
        $category = $this->makeCategory();
        $owner = User::factory()->create(array_merge([
            'level'      => 'user',
            'company_id' => $company->id,
        ], $userAttributes));

        $ticket = Ticket::create(array_merge([
            'company_id'        => $company->id,
            'target_company_id' => $company->id,
            'department_id'     => $department->id,
            'category_id'       => $category->id,
            'user_id'           => $owner->id,
            'subject'           => 'تیکت دارای فایل',
            'description'       => 'شرح تیکت',
            'priority'          => 'normal',
            'status'            => 'open',
        ], $ticketOverrides));

        return compact('company', 'department', 'category', 'owner', 'ticket');
    }

    public function test_creator_can_download_any_ticket_attachment(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);
        ['ticket' => $ticket] = $this->createTicketFixture();

        $attachment = Attachment::create([
            'attachable_type' => Ticket::class,
            'attachable_id'   => $ticket->id,
            'ticket_id'       => $ticket->id,
            'file_path'       => 'ticket-attachments/test.pdf',
            'file_name'       => 'test.pdf',
        ]);

        $this->assertTrue($this->policy->download($creator, $attachment));
    }

    public function test_owner_can_download_ticket_attachment(): void
    {
        ['owner' => $owner, 'ticket' => $ticket] = $this->createTicketFixture();

        $attachment = Attachment::create([
            'attachable_type' => Ticket::class,
            'attachable_id'   => $ticket->id,
            'ticket_id'       => $ticket->id,
            'file_path'       => 'ticket-attachments/doc.txt',
            'file_name'       => 'doc.txt',
        ]);

        $this->assertTrue($this->policy->download($owner, $attachment));
    }

    public function test_assigned_user_can_download_ticket_attachment(): void
    {
        ['company' => $company, 'ticket' => $ticket] = $this->createTicketFixture();
        $assigned = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);
        $ticket->update(['assigned_to' => $assigned->id]);

        $attachment = Attachment::create([
            'attachable_type' => Ticket::class,
            'attachable_id'   => $ticket->id,
            'ticket_id'       => $ticket->id,
            'file_path'       => 'ticket-attachments/doc.txt',
            'file_name'       => 'doc.txt',
        ]);

        $this->assertTrue($this->policy->download($assigned, $attachment));
    }

    public function test_stranger_cannot_download_ticket_attachment(): void
    {
        ['company' => $company, 'ticket' => $ticket] = $this->createTicketFixture();
        $stranger = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);

        $attachment = Attachment::create([
            'attachable_type' => Ticket::class,
            'attachable_id'   => $ticket->id,
            'ticket_id'       => $ticket->id,
            'file_path'       => 'ticket-attachments/doc.txt',
            'file_name'       => 'doc.txt',
        ]);

        $this->assertFalse($this->policy->download($stranger, $attachment));
    }

    public function test_owner_can_download_comment_attachment_via_parent_ticket(): void
    {
        ['owner' => $owner, 'ticket' => $ticket] = $this->createTicketFixture();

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

        $this->assertTrue($this->policy->download($owner, $commentAttachment));
    }

    public function test_other_user_cannot_download_comment_attachment(): void
    {
        ['owner' => $owner, 'ticket' => $ticket] = $this->createTicketFixture();
        $other = User::factory()->create(['level' => 'user']);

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

        $this->assertFalse($this->policy->download($other, $commentAttachment));
    }

    public function test_orphan_attachment_is_denied_for_download(): void
    {
        $owner = User::factory()->create(['level' => 'user']);

        $orphanAttachment = new Attachment([
            'ticket_id'         => null,
            'ticket_comment_id' => null,
            'file_path'         => 'ticket-attachments/missing.png',
            'file_name'         => 'missing.png',
        ]);

        $this->assertFalse($this->policy->download($owner, $orphanAttachment));
    }
}