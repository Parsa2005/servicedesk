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

class TicketModelTest extends TestCase
{
    use RefreshDatabase;

    private function createTicketGraph(): array
    {
        $company = Company::factory()->create();
        $targetCompany = Company::factory()->create();
        $department = Department::create([
            'company_id' => $company->id,
            'name'       => 'پشتیبانی',
            'slug'       => 'support-' . uniqid(),
        ]);
        $category = TicketCategory::create([
            'company_id' => $company->id,
            'name'       => 'فنی',
            'slug'       => 'tech-' . uniqid(),
        ]);
        $owner = User::factory()->create(['company_id' => $company->id]);
        $assigned = User::factory()->create(['company_id' => $targetCompany->id]);

        $ticket = Ticket::create([
            'company_id'        => $company->id,
            'target_company_id' => $targetCompany->id,
            'department_id'     => $department->id,
            'category_id'       => $category->id,
            'user_id'           => $owner->id,
            'assigned_to'       => $assigned->id,
            'subject'           => 'تیکت نمونه',
            'description'       => 'شرح تیکت',
            'priority'          => 'high',
            'status'            => 'open',
        ]);

        return compact('company', 'targetCompany', 'department', 'category', 'owner', 'assigned', 'ticket');
    }

    public function test_ticket_generates_tracking_code_in_expected_format(): void
    {
        ['ticket' => $ticket] = $this->createTicketGraph();

        $this->assertNotNull($ticket->tracking_code);
        $this->assertMatchesRegularExpression('/^TICK-[A-Z0-9]{8}$/', $ticket->tracking_code);
    }

    public function test_ticket_resolves_company_and_target_company_relationships(): void
    {
        ['company' => $company, 'targetCompany' => $targetCompany, 'ticket' => $ticket] = $this->createTicketGraph();

        $this->assertTrue($ticket->company->is($company));
        $this->assertTrue($ticket->targetCompany->is($targetCompany));
    }

    public function test_ticket_resolves_department_relationship(): void
    {
        ['department' => $department, 'ticket' => $ticket] = $this->createTicketGraph();

        $this->assertTrue($ticket->department->is($department));
    }

    public function test_ticket_resolves_category_relationship(): void
    {
        ['category' => $category, 'ticket' => $ticket] = $this->createTicketGraph();

        $this->assertTrue($ticket->category->is($category));
    }

    public function test_ticket_resolves_user_and_assigned_relationships(): void
    {
        ['owner' => $owner, 'assigned' => $assigned, 'ticket' => $ticket] = $this->createTicketGraph();

        $this->assertTrue($ticket->user->is($owner));
        $this->assertTrue($ticket->assigned->is($assigned));
    }

    public function test_ticket_has_many_attachments(): void
    {
        ['ticket' => $ticket] = $this->createTicketGraph();

        $attachment = Attachment::create([
            'ticket_id' => $ticket->id,
            'file_path' => 'attachments/sample.txt',
            'file_name' => 'sample.txt',
        ]);

        $this->assertTrue($ticket->attachments->contains('id', $attachment->id));
    }

    public function test_can_be_edited_by_owner_when_no_comments_exist(): void
    {
        ['owner' => $owner, 'ticket' => $ticket] = $this->createTicketGraph();

        $this->assertTrue($ticket->canBeEditedBy($owner));
    }

    public function test_cannot_be_edited_by_another_user(): void
    {
        ['company' => $company, 'ticket' => $ticket] = $this->createTicketGraph();
        $otherUser = User::factory()->create(['company_id' => $company->id]);

        $this->assertFalse($ticket->canBeEditedBy($otherUser));
    }

    public function test_can_be_edited_by_owner_after_own_comment(): void
    {
        ['owner' => $owner, 'ticket' => $ticket] = $this->createTicketGraph();

        $ticket->comments()->create([
            'user_id'     => $owner->id,
            'message'     => 'توضیح تکمیلی توسط خود کاربر',
            'is_internal' => false,
        ]);

        $this->assertTrue($ticket->canBeEditedBy($owner));
    }

    public function test_cannot_be_edited_by_owner_after_reply_from_another_user(): void
    {
        ['company' => $company, 'owner' => $owner, 'ticket' => $ticket] = $this->createTicketGraph();
        $otherUser = User::factory()->create(['company_id' => $company->id]);

        $ticket->comments()->create([
            'user_id'     => $otherUser->id,
            'message'     => 'پاسخ کارشناس',
            'is_internal' => false,
        ]);

        $this->assertFalse($ticket->canBeEditedBy($owner));
    }
}