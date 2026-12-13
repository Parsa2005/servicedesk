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

    public function test_ticket_generates_tracking_code_and_resolves_relationships(): void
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

        $this->assertNotNull($ticket->tracking_code);
        $this->assertMatchesRegularExpression('/^TICK-[A-Z0-9]{8}$/', $ticket->tracking_code);

        $this->assertTrue($ticket->company->is($company));
        $this->assertTrue($ticket->targetCompany->is($targetCompany));
        $this->assertTrue($ticket->department->is($department));
        $this->assertTrue($ticket->category->is($category));
        $this->assertTrue($ticket->user->is($owner));
        $this->assertTrue($ticket->assigned->is($assigned));

        $attachment = Attachment::create([
            'ticket_id' => $ticket->id,
            'file_path' => 'attachments/sample.txt',
            'file_name' => 'sample.txt',
        ]);

        $this->assertTrue($ticket->attachments->contains('id', $attachment->id));
    }

    public function test_can_be_edited_by_respects_owner_and_replies_from_others(): void
    {
        $company = Company::factory()->create();
        $department = Department::create([
            'company_id' => $company->id,
            'name'       => 'پشتیبانی',
            'slug'       => 'support-' . uniqid(),
        ]);
        $category = TicketCategory::create([
            'name' => 'عمومی',
            'slug' => 'general-' . uniqid(),
        ]);
        $owner = User::factory()->create(['company_id' => $company->id]);
        $otherUser = User::factory()->create(['company_id' => $company->id]);

        $ticket = Ticket::create([
            'company_id'        => $company->id,
            'target_company_id' => $company->id,
            'department_id'     => $department->id,
            'category_id'       => $category->id,
            'user_id'           => $owner->id,
            'assigned_to'       => null,
            'subject'           => 'قابل ویرایش',
            'description'       => 'متن اولیه',
            'priority'          => 'normal',
            'status'            => 'open',
        ]);

        $this->assertTrue($ticket->canBeEditedBy($owner));
        $this->assertFalse($ticket->canBeEditedBy($otherUser));

        $ticket->comments()->create([
            'user_id'     => $owner->id,
            'message'     => 'توضیح تکمیلی توسط خود کاربر',
            'is_internal' => false,
        ]);
        $this->assertTrue($ticket->canBeEditedBy($owner));

        $ticket->comments()->create([
            'user_id'     => $otherUser->id,
            'message'     => 'پاسخ کارشناس',
            'is_internal' => false,
        ]);
        $this->assertFalse($ticket->canBeEditedBy($owner));
    }
}