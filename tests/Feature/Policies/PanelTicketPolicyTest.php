<?php

namespace Tests\Feature\Policies;

use App\Models\Company;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use App\Policies\PanelTicketPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PanelTicketPolicyTest extends TestCase
{
    use RefreshDatabase;

    private PanelTicketPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new PanelTicketPolicy();
    }

    private function makeDepartment(Company $company, string $suffix = 'dept'): Department
    {
        return Department::create([
            'company_id' => $company->id,
            'name'       => 'دپارتمان',
            'slug'       => $suffix . '-' . $company->id . '-' . uniqid(),
        ]);
    }

    private function makeCategory(string $suffix = 'cat'): TicketCategory
    {
        return TicketCategory::create([
            'name' => 'دسته‌بندی',
            'slug' => $suffix . '-' . uniqid(),
        ]);
    }

    public function test_creator_has_full_panel_ticket_access(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);
        $company = Company::factory()->create();
        $dept = $this->makeDepartment($company);
        $cat = $this->makeCategory();
        $author = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);

        $ticket = Ticket::create([
            'company_id'        => $company->id,
            'target_company_id' => $company->id,
            'department_id'     => $dept->id,
            'category_id'       => $cat->id,
            'user_id'           => $author->id,
            'subject'           => 'تیکت پنل',
            'description'       => 'توضیح',
            'priority'          => 'normal',
            'status'            => 'open',
        ]);

        $this->assertTrue($this->policy->viewAny($creator));
        $this->assertTrue($this->policy->view($creator, $ticket));
        $this->assertTrue($this->policy->reply($creator, $ticket));
        $this->assertTrue($this->policy->manage($creator, $ticket));
        $this->assertTrue($this->policy->close($creator, $ticket));
        $this->assertTrue($this->policy->delete($creator, $ticket));
    }

    public function test_department_filtering_for_non_author_company_staff(): void
    {
        $company = Company::factory()->create();
        $deptA = $this->makeDepartment($company, 'dept-a');
        $deptB = $this->makeDepartment($company, 'dept-b');
        $cat = $this->makeCategory();

        $author = User::factory()->create([
            'level'         => 'user',
            'company_id'    => $company->id,
            'department_id' => $deptA->id,
        ]);
        $sameDeptStaff = User::factory()->create([
            'level'         => 'user',
            'company_id'    => $company->id,
            'department_id' => $deptA->id,
        ]);
        $otherDeptStaff = User::factory()->create([
            'level'         => 'user',
            'company_id'    => $company->id,
            'department_id' => $deptB->id,
        ]);

        $ticket = Ticket::create([
            'company_id'        => $company->id,
            'target_company_id' => $company->id,
            'department_id'     => $deptA->id,
            'category_id'       => $cat->id,
            'user_id'           => $author->id,
            'subject'           => 'تیکت دپارتمان A',
            'description'       => 'توضیح',
            'priority'          => 'normal',
            'status'            => 'open',
        ]);

        $this->assertTrue($this->policy->view($author, $ticket));
        $this->assertTrue($this->policy->view($sameDeptStaff, $ticket));
        $this->assertFalse($this->policy->view($otherDeptStaff, $ticket));
        $this->assertFalse($this->policy->delete($otherDeptStaff, $ticket));
    }

    public function test_unrelated_company_user_cannot_view_or_manage_ticket(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();
        $deptA = $this->makeDepartment($companyA);
        $cat = $this->makeCategory();

        $author = User::factory()->create(['level' => 'user', 'company_id' => $companyA->id]);
        $outsider = User::factory()->create(['level' => 'user', 'company_id' => $companyB->id]);

        $ticket = Ticket::create([
            'company_id'        => $companyA->id,
            'target_company_id' => $companyA->id,
            'department_id'     => $deptA->id,
            'category_id'       => $cat->id,
            'user_id'           => $author->id,
            'subject'           => 'تیکت شرکت الف',
            'description'       => 'توضیح',
            'priority'          => 'normal',
            'status'            => 'open',
        ]);

        $this->assertFalse($this->policy->view($outsider, $ticket));
        $this->assertFalse($this->policy->reply($outsider, $ticket));
        $this->assertFalse($this->policy->manage($outsider, $ticket));
        $this->assertFalse($this->policy->close($outsider, $ticket));
        $this->assertFalse($this->policy->delete($outsider, $ticket));
    }
}