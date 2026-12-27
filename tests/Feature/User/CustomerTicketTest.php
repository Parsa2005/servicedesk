<?php

namespace Tests\Feature\User;

use App\Models\Company;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketComment;
use App\Models\User;
use App\Notifications\TicketNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CustomerTicketTest extends TestCase
{
    use RefreshDatabase;

    private function createScenarioData(): array
    {
        $company = Company::factory()->create();
        $department = Department::create([
            'company_id' => $company->id,
            'name'       => 'پشتیبانی',
            'slug'       => 'support-' . $company->id,
        ]);
        $category = TicketCategory::create([
            'name' => 'عمومی',
            'slug' => 'general-' . $company->id,
        ]);

        // مشتری ثبت‌نام‌شده مستقل (بدون شرکت سازمانی)
        $customer = User::factory()->create([
            'level'         => 'user',
            'company_id'    => null,
            'department_id' => null,
        ]);

        // کارمند اصلیِ شرکت که تیکت به او ارجاع می‌شود
        $assignedStaff = User::factory()->create([
            'level'         => 'user',
            'company_id'    => $company->id,
            'department_id' => $department->id,
        ]);

        // کارمند دیگرِ همان شرکت که به این تیکت ارجاع داده نشده است
        $otherStaff = User::factory()->create([
            'level'         => 'user',
            'company_id'    => $company->id,
            'department_id' => $department->id,
        ]);

        return compact('company', 'department', 'category', 'customer', 'assignedStaff', 'otherStaff');
    }

    private function createTicketForScenario(array $data, array $overrides = []): Ticket
    {
        return Ticket::create(array_merge([
            'company_id'        => null,
            'target_company_id' => $data['company']->id,
            'user_id'           => $data['customer']->id,
            'department_id'     => $data['department']->id,
            'assigned_to'       => $data['assignedStaff']->id,
            'category_id'       => $data['category']->id,
            'priority'          => 'normal',
            'subject'           => 'تیکت اختصاصی مشتری و کارمند',
            'description'       => 'متن تیکت',
            'status'            => 'open',
        ], $overrides));
    }

    public function test_customer_creates_ticket_assigned_to_single_staff_member(): void
    {
        Notification::fake();

        $data = $this->createScenarioData();

        $response = $this->actingAs($data['customer'])
            ->postJson(route('user.tickets.store'), [
                'target_company_id' => $data['company']->id,
                'department_id'     => $data['department']->id,
                'assigned_to'       => $data['assignedStaff']->id,
                'category_id'       => $data['category']->id,
                'priority'          => 'normal',
                'subject'           => 'سوال مشتری درباره سفارش',
                'message'           => 'لطفاً وضعیت سفارش را بررسی کنید.',
            ]);

        $response->assertCreated()
            ->assertJsonPath('status', true);

        $this->assertDatabaseHas('tickets', [
            'user_id'           => $data['customer']->id,
            'assigned_to'       => $data['assignedStaff']->id,
            'target_company_id' => $data['company']->id,
            'status'            => 'open',
        ]);
    }

    public function test_customer_sees_own_ticket_in_index_when_having_no_company(): void
    {
        $data = $this->createScenarioData();
        $ticket = $this->createTicketForScenario($data);

        $this->actingAs($data['customer'])
            ->getJson(route('user.tickets.index'))
            ->assertOk()
            ->assertJsonFragment(['id' => $ticket->id]);
    }

    public function test_assigned_staff_sees_ticket_in_index_when_customer_has_no_company(): void
    {
        $data = $this->createScenarioData();
        $ticket = $this->createTicketForScenario($data);

        $this->actingAs($data['assignedStaff'])
            ->getJson(route('user.tickets.index'))
            ->assertOk()
            ->assertJsonFragment(['id' => $ticket->id]);
    }

    public function test_other_staff_does_not_see_unassigned_customer_ticket_in_index(): void
    {
        $data = $this->createScenarioData();
        $this->createTicketForScenario($data);

        $this->actingAs($data['otherStaff'])
            ->getJson(route('user.tickets.index'))
            ->assertOk()
            ->assertJsonPath('data.data', []);
    }

    public function test_assigned_staff_replies_and_moves_ticket_to_in_progress(): void
    {
        Notification::fake();

        $data = $this->createScenarioData();
        $ticket = $this->createTicketForScenario($data, [
            'priority' => 'high',
            'subject'  => 'پیگیری تیکت توسط کارمند',
        ]);

        $response = $this->actingAs($data['assignedStaff'])
            ->postJson(route('user.tickets.comments.store', $ticket), [
                'body' => 'پاسخ کارمند مسئول به مشتری.',
            ]);

        $response->assertCreated()
            ->assertJsonPath('status', true);

        $this->assertDatabaseHas('tickets', [
            'id'          => $ticket->id,
            'status'      => 'in_progress',
            'assigned_to' => $data['assignedStaff']->id,
        ]);

        Notification::assertSentTo($data['customer'], TicketNotification::class);
    }

    public function test_customer_can_close_ticket_after_resolution(): void
    {
        $data = $this->createScenarioData();
        $ticket = $this->createTicketForScenario($data, [
            'priority' => 'low',
            'subject'  => 'بستن تیکت پس از پاسخ',
            'status'   => 'in_progress',
        ]);

        $response = $this->actingAs($data['customer'])
            ->putJson(route('user.tickets.close', $ticket));

        $response->assertOk()
            ->assertJsonPath('status', true);

        $this->assertDatabaseHas('tickets', [
            'id'     => $ticket->id,
            'status' => 'closed',
        ]);
    }

    public function test_store_ticket_fails_when_department_does_not_belong_to_target_company(): void
    {
        $data = $this->createScenarioData();
        $otherCompany = Company::factory()->create();
        $foreignDepartment = Department::create([
            'company_id' => $otherCompany->id,
            'name'       => 'دپارتمان شرکت دیگر',
            'slug'       => 'foreign-dept-' . $otherCompany->id,
        ]);

        $this->actingAs($data['customer'])
            ->postJson(route('user.tickets.store'), [
                'target_company_id' => $data['company']->id,
                'department_id'     => $foreignDepartment->id,
                'assigned_to'       => $data['assignedStaff']->id,
                'category_id'       => $data['category']->id,
                'priority'          => 'normal',
                'subject'           => 'تست دپارتمان اشتباه',
                'message'           => 'متن پیام',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['department_id']);

        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_store_ticket_fails_when_assigned_user_or_priority_is_invalid(): void
    {
        $data = $this->createScenarioData();
        $otherCompany = Company::factory()->create();
        $foreignDepartment = Department::create([
            'company_id' => $otherCompany->id,
            'name'       => 'دپارتمان شرکت دیگر',
            'slug'       => 'foreign-dept-' . $otherCompany->id,
        ]);
        $outsiderUser = User::factory()->create([
            'level'         => 'user',
            'company_id'    => $otherCompany->id,
            'department_id' => $foreignDepartment->id,
        ]);

        $this->actingAs($data['customer'])
            ->postJson(route('user.tickets.store'), [
                'target_company_id' => $data['company']->id,
                'department_id'     => $data['department']->id,
                'assigned_to'       => $outsiderUser->id,
                'priority'          => 'invalid-priority',
                'category_id'       => $data['category']->id,
                'subject'           => 'تست ارجاع اشتباه',
                'message'           => 'متن پیام',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['assigned_to', 'priority']);

        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_store_ticket_rejects_company_user_interacting_with_unrelated_company(): void
    {
        $data = $this->createScenarioData();
        $unrelatedCompany = Company::factory()->create();
        $unrelatedDept = Department::create([
            'company_id' => $unrelatedCompany->id,
            'name'       => 'پشتیبانی بیرونی',
            'slug'       => 'ext-support-' . $unrelatedCompany->id,
        ]);

        $companyEmployee = User::factory()->create([
            'level'         => 'user',
            'company_id'    => $data['company']->id,
            'department_id' => $data['department']->id,
        ]);

        $this->actingAs($companyEmployee)
            ->postJson(route('user.tickets.store'), [
                'target_company_id' => $unrelatedCompany->id,
                'department_id'     => $unrelatedDept->id,
                'category_id'       => $data['category']->id,
                'priority'          => 'normal',
                'subject'           => 'تیکت به شرکت نامرتبط',
                'message'           => 'توضیحات',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['target_company_id']);
    }

    public function test_comment_creation_validates_body_and_assigned_hierarchy(): void
    {
        $data = $this->createScenarioData();
        $otherCompany = Company::factory()->create();
        $outsider = User::factory()->create([
            'level'      => 'user',
            'company_id' => $otherCompany->id,
        ]);
        $ticket = $this->createTicketForScenario($data, ['subject' => 'تیکت برای تست کامنت']);

        $this->actingAs($data['assignedStaff'])
            ->postJson(route('user.tickets.comments.store', $ticket), [
                'body'        => '',
                'assigned_to' => $outsider->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['body', 'assigned_to']);

        $this->assertDatabaseCount('ticket_comments', 0);
    }

    public function test_unauthorized_user_cannot_comment_on_ticket(): void
    {
        $data = $this->createScenarioData();
        $ticket = $this->createTicketForScenario($data, ['subject' => 'تیکت خصوصی']);

        $this->actingAs($data['otherStaff'])
            ->postJson(route('user.tickets.comments.store', $ticket), [
                'body' => 'تلاش برای ثبت پاسخ غیرمجاز',
            ])
            ->assertForbidden();
    }

    public function test_closing_already_closed_ticket_returns_bad_request_json(): void
    {
        $data = $this->createScenarioData();
        $ticket = $this->createTicketForScenario($data, [
            'priority' => 'low',
            'subject'  => 'تیکت بسته شده',
            'status'   => 'closed',
        ]);

        $this->actingAs($data['customer'])
            ->putJson(route('user.tickets.close', $ticket))
            ->assertStatus(400)
            ->assertJsonPath('status', false);
    }


    public function test_customer_show_json_does_not_leak_internal_comments(): void
    {
        $data = $this->createScenarioData();

        $ticket = Ticket::factory()->create([
            'user_id'     => $data['customer']->id,
            'assigned_to' => $data['assignedStaff']->id,
        ]);

        TicketComment::factory()->create([
            'ticket_id'   => $ticket->id,
            'user_id'     => $data['assignedStaff']->id,
            'message'     => 'پاسخ عمومی برای مشتری',
            'is_internal' => false,
        ]);

        TicketComment::factory()->internal()->create([
            'ticket_id' => $ticket->id,
            'user_id'   => $data['assignedStaff']->id,
            'message'   => 'یادداشت محرمانه کارشناسان',
        ]);

        $response = $this->actingAs($data['customer'])
            ->getJson(route('user.tickets.show', $ticket))
            ->assertOk();

        $comments = collect($response->json('data.comments'));
        $this->assertTrue($comments->contains('message', 'پاسخ عمومی برای مشتری'));
        $this->assertFalse($comments->contains('message', 'یادداشت محرمانه کارشناسان'));

        
    }

    public function test_assigned_staff_show_json_includes_internal_comments(): void
    {
        $data = $this->createScenarioData();

        $ticket = Ticket::factory()->create([
            'user_id'     => $data['customer']->id,
            'assigned_to' => $data['assignedStaff']->id,
        ]);

        TicketComment::factory()->internal()->create([
            'ticket_id' => $ticket->id,
            'user_id'   => $data['assignedStaff']->id,
            'message'   => 'یادداشت محرمانه کارشناسان',
        ]);

        $response = $this->actingAs($data['assignedStaff'])
            ->getJson(route('user.tickets.show', $ticket))
            ->assertOk();

        $comments = collect($response->json('data.comments'));
        $this->assertTrue($comments->contains('message', 'یادداشت محرمانه کارشناسان'));
    }
}