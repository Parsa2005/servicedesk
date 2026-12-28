<?php

namespace Tests\Feature\Policies;

use App\Models\Company;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use App\Policies\TicketPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketPolicyTest extends TestCase
{
    use RefreshDatabase;

    private TicketPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new TicketPolicy();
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

    private function createIndependentCustomerTicket(Company $company, Department $dept, TicketCategory $cat, User $customer, ?User $assignedStaff = null): Ticket
    {
        return Ticket::create([
            'company_id'        => null,
            'target_company_id' => $company->id,
            'department_id'     => $dept->id,
            'category_id'       => $cat->id,
            'user_id'           => $customer->id,
            'assigned_to'       => $assignedStaff?->id,
            'subject'           => 'تیکت مستقل مشتری',
            'description'       => 'شرح تیکت',
            'priority'          => 'normal',
            'status'            => 'open',
        ]);
    }

    public function test_independent_customer_can_view_reply_and_close_own_ticket(): void
    {
        $company = Company::factory()->create();
        $dept = $this->makeDepartment($company);
        $cat = $this->makeCategory();
        $customer = User::factory()->create(['level' => 'user', 'company_id' => null]);
        $ticket = $this->createIndependentCustomerTicket($company, $dept, $cat, $customer);

        $this->assertTrue($this->policy->viewAny($customer));
        $this->assertTrue($this->policy->create($customer));
        $this->assertTrue($this->policy->view($customer, $ticket));
        $this->assertTrue($this->policy->reply($customer, $ticket));
        $this->assertTrue($this->policy->close($customer, $ticket));
    }

    public function test_assigned_staff_can_view_and_reply_independent_ticket_but_not_close(): void
    {
        $company = Company::factory()->create();
        $dept = $this->makeDepartment($company);
        $cat = $this->makeCategory();
        $customer = User::factory()->create(['level' => 'user', 'company_id' => null]);
        $assignedStaff = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);
        $ticket = $this->createIndependentCustomerTicket($company, $dept, $cat, $customer, $assignedStaff);

        $this->assertTrue($this->policy->view($assignedStaff, $ticket));
        $this->assertTrue($this->policy->reply($assignedStaff, $ticket));
        $this->assertFalse($this->policy->close($assignedStaff, $ticket));
    }

    public function test_unassigned_staff_cannot_access_independent_customer_ticket(): void
    {
        $company = Company::factory()->create();
        $dept = $this->makeDepartment($company);
        $cat = $this->makeCategory();
        $customer = User::factory()->create(['level' => 'user', 'company_id' => null]);
        $unassignedStaff = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);
        $ticket = $this->createIndependentCustomerTicket($company, $dept, $cat, $customer);

        $this->assertFalse($this->policy->view($unassignedStaff, $ticket));
        $this->assertFalse($this->policy->reply($unassignedStaff, $ticket));
        $this->assertFalse($this->policy->close($unassignedStaff, $ticket));
    }

    public function test_creator_can_view_assign_and_close_independent_ticket_but_not_reply(): void
    {
        $company = Company::factory()->create();
        $dept = $this->makeDepartment($company);
        $cat = $this->makeCategory();
        $creator = User::factory()->create(['level' => 'creator']);
        $customer = User::factory()->create(['level' => 'user', 'company_id' => null]);
        $ticket = $this->createIndependentCustomerTicket($company, $dept, $cat, $customer);

        $this->assertTrue($this->policy->view($creator, $ticket));
        $this->assertFalse($this->policy->reply($creator, $ticket));
        $this->assertTrue($this->policy->assign($creator, $ticket));
        $this->assertTrue($this->policy->close($creator, $ticket));
    }

    public function test_company_ticket_author_can_view_reply_and_close(): void
    {
        $companyA = Company::factory()->create();
        $deptA = $this->makeDepartment($companyA, 'dept-a');
        $cat = $this->makeCategory();
        $author = User::factory()->create(['level' => 'user', 'company_id' => $companyA->id]);

        $ticket = Ticket::create([
            'company_id'        => $companyA->id,
            'target_company_id' => $companyA->id,
            'department_id'     => $deptA->id,
            'category_id'       => $cat->id,
            'user_id'           => $author->id,
            'assigned_to'       => null,
            'subject'           => 'تیکت شرکت الف',
            'description'       => 'شرح تیکت',
            'priority'          => 'normal',
            'status'            => 'open',
        ]);

        $this->assertTrue($this->policy->view($author, $ticket));
        $this->assertTrue($this->policy->reply($author, $ticket));
        $this->assertTrue($this->policy->close($author, $ticket));
    }

    public function test_company_ticket_colleague_can_view_but_cannot_reply_assign_or_close(): void
    {
        $companyA = Company::factory()->create();
        $deptA = $this->makeDepartment($companyA, 'dept-a');
        $cat = $this->makeCategory();
        $author = User::factory()->create(['level' => 'user', 'company_id' => $companyA->id]);
        $colleague = User::factory()->create(['level' => 'user', 'company_id' => $companyA->id]);

        $ticket = Ticket::create([
            'company_id'        => $companyA->id,
            'target_company_id' => $companyA->id,
            'department_id'     => $deptA->id,
            'category_id'       => $cat->id,
            'user_id'           => $author->id,
            'assigned_to'       => null,
            'subject'           => 'تیکت شرکت الف',
            'description'       => 'شرح تیکت',
            'priority'          => 'normal',
            'status'            => 'open',
        ]);

        $this->assertTrue($this->policy->view($colleague, $ticket));
        $this->assertFalse($this->policy->reply($colleague, $ticket));
        $this->assertFalse($this->policy->assign($colleague, $ticket));
        $this->assertFalse($this->policy->close($colleague, $ticket));
    }

    public function test_unrelated_company_user_cannot_view_reply_assign_or_close_company_ticket(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();
        $deptA = $this->makeDepartment($companyA, 'dept-a');
        $cat = $this->makeCategory();
        $author = User::factory()->create(['level' => 'user', 'company_id' => $companyA->id]);
        $outsider = User::factory()->create(['level' => 'user', 'company_id' => $companyB->id]);

        $ticket = Ticket::create([
            'company_id'        => $companyA->id,
            'target_company_id' => $companyA->id,
            'department_id'     => $deptA->id,
            'category_id'       => $cat->id,
            'user_id'           => $author->id,
            'assigned_to'       => null,
            'subject'           => 'تیکت شرکت الف',
            'description'       => 'شرح تیکت',
            'priority'          => 'normal',
            'status'            => 'open',
        ]);

        $this->assertFalse($this->policy->view($outsider, $ticket));
        $this->assertFalse($this->policy->reply($outsider, $ticket));
        $this->assertFalse($this->policy->assign($outsider, $ticket));
        $this->assertFalse($this->policy->close($outsider, $ticket));
    }

    public function test_update_requires_owner_or_assigned_and_can_be_edited_by_model_rule(): void
    {
        $company = Company::factory()->create();
        $dept = $this->makeDepartment($company);
        $cat = $this->makeCategory();

        $owner = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);
        $otherUser = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);

        $ticket = Ticket::create([
            'company_id'        => $company->id,
            'target_company_id' => $company->id,
            'department_id'     => $dept->id,
            'category_id'       => $cat->id,
            'user_id'           => $owner->id,
            'assigned_to'       => null,
            'subject'           => 'تیکت قابل ویرایش',
            'description'       => 'شرح',
            'priority'          => 'normal',
            'status'            => 'open',
        ]);

        $this->assertFalse($this->policy->update($otherUser, $ticket));
    }
}