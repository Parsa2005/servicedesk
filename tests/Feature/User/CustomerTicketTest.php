<?php

namespace Tests\Feature\User;

use App\Models\Company;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\TicketCategory;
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

    public function test_ticket_appears_in_index_for_customer_and_assigned_staff_only_when_customer_has_no_company(): void
    {
        $data = $this->createScenarioData();

        $ticket = Ticket::create([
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
        ]);

        // مشتری تیکت خودش را می‌بیند
        $this->actingAs($data['customer'])
            ->getJson(route('user.tickets.index'))
            ->assertOk()
            ->assertJsonFragment(['id' => $ticket->id]);

        // کارمندِ ارجاع‌شده تیکت را می‌بیند
        $this->actingAs($data['assignedStaff'])
            ->getJson(route('user.tickets.index'))
            ->assertOk()
            ->assertJsonFragment(['id' => $ticket->id]);

        // کارمندِ دیگر که assigned_to نیست و تیکت company_id ندارد، در لیستش نمی‌بیند
        $this->actingAs($data['otherStaff'])
            ->getJson(route('user.tickets.index'))
            ->assertOk()
            ->assertJsonPath('data.data', []);
    }

    public function test_assigned_staff_replies_and_moves_ticket_to_in_progress(): void
    {
        Notification::fake();

        $data = $this->createScenarioData();

        $ticket = Ticket::create([
            'company_id'        => null,
            'target_company_id' => $data['company']->id,
            'user_id'           => $data['customer']->id,
            'department_id'     => $data['department']->id,
            'assigned_to'       => $data['assignedStaff']->id,
            'category_id'       => $data['category']->id,
            'priority'          => 'high',
            'subject'           => 'پیگیری تیکت توسط کارمند',
            'description'       => 'شرح مشکل',
            'status'            => 'open',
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

        $ticket = Ticket::create([
            'company_id'        => null,
            'target_company_id' => $data['company']->id,
            'user_id'           => $data['customer']->id,
            'department_id'     => $data['department']->id,
            'assigned_to'       => $data['assignedStaff']->id,
            'category_id'       => $data['category']->id,
            'priority'          => 'low',
            'subject'           => 'بستن تیکت پس از پاسخ',
            'description'       => 'توضیحات',
            'status'            => 'in_progress',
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

    public function test_store_ticket_fails_when_department_or_assigned_is_invalid(): void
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

        // دپارتمان متعلق به شرکت مقصد نیست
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

        // کاربر ارجاع‌شده خارج از هرم سازمانی شرکت مقصد است
        $this->actingAs($data['customer'])
            ->postJson(route('user.tickets.store'), [
                'target_company_id' => $data['company']->id,
                'department_id'     => $data['department']->id,
                'assigned_to'       => $outsiderUser->id,
                'category_id'       => $data['category']->id,
                'priority'          => 'invalid-priority',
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

        $ticket = Ticket::create([
            'company_id'        => null,
            'target_company_id' => $data['company']->id,
            'user_id'           => $data['customer']->id,
            'department_id'     => $data['department']->id,
            'assigned_to'       => $data['assignedStaff']->id,
            'category_id'       => $data['category']->id,
            'priority'          => 'normal',
            'subject'           => 'تیکت برای تست کامنت',
            'description'       => 'متن تیکت',
            'status'            => 'open',
        ]);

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

        $ticket = Ticket::create([
            'company_id'        => null,
            'target_company_id' => $data['company']->id,
            'user_id'           => $data['customer']->id,
            'department_id'     => $data['department']->id,
            'assigned_to'       => $data['assignedStaff']->id,
            'category_id'       => $data['category']->id,
            'priority'          => 'normal',
            'subject'           => 'تیکت خصوصی',
            'description'       => 'متن تیکت',
            'status'            => 'open',
        ]);

        $this->actingAs($data['otherStaff'])
            ->postJson(route('user.tickets.comments.store', $ticket), [
                'body' => 'تلاش برای ثبت پاسخ غیرمجاز',
            ])
            ->assertForbidden();
    }

    public function test_closing_already_closed_ticket_returns_bad_request_json(): void
    {
        $data = $this->createScenarioData();

        $ticket = Ticket::create([
            'company_id'        => null,
            'target_company_id' => $data['company']->id,
            'user_id'           => $data['customer']->id,
            'department_id'     => $data['department']->id,
            'assigned_to'       => $data['assignedStaff']->id,
            'category_id'       => $data['category']->id,
            'priority'          => 'low',
            'subject'           => 'تیکت بسته شده',
            'description'       => 'متن تیکت',
            'status'            => 'closed',
        ]);

        $this->actingAs($data['customer'])
            ->putJson(route('user.tickets.close', $ticket))
            ->assertStatus(400)
            ->assertJsonPath('status', false);
    }
}