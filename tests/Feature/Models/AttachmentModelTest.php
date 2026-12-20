<?php

namespace Tests\Feature\Models;

use App\Models\Attachment;
use App\Models\Company;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttachmentModelTest extends TestCase
{
    use RefreshDatabase;

    private function createAttachmentWithTicket(): array
    {
        $company = Company::factory()->create();
        $department = Department::create([
            'company_id' => $company->id,
            'name'       => 'پشتیبانی',
            'slug'       => 'support-' . uniqid(),
        ]);
        $category = TicketCategory::create([
            'name' => 'فنی',
            'slug' => 'tech-' . uniqid(),
        ]);
        $user = User::factory()->create(['company_id' => $company->id]);

        $ticket = Ticket::create([
            'company_id'        => $company->id,
            'target_company_id' => $company->id,
            'department_id'     => $department->id,
            'category_id'       => $category->id,
            'user_id'           => $user->id,
            'assigned_to'       => null,
            'subject'           => 'تیکت دارای پیوست',
            'description'       => 'توضیحات',
            'priority'          => 'normal',
            'status'            => 'open',
        ]);

        $attachment = Attachment::create([
            'ticket_id' => $ticket->id,
            'file_path' => 'attachments/test-file.pdf',
            'file_name' => 'test-file.pdf',
        ]);

        return compact('ticket', 'attachment');
    }

    public function test_attachment_uses_ticket_attachments_table(): void
    {
        ['attachment' => $attachment] = $this->createAttachmentWithTicket();

        $this->assertSame('ticket_attachments', $attachment->getTable());
    }

    public function test_attachment_belongs_to_ticket(): void
    {
        ['ticket' => $ticket, 'attachment' => $attachment] = $this->createAttachmentWithTicket();

        $this->assertTrue($attachment->ticket->is($ticket));
    }
}