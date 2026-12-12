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
}