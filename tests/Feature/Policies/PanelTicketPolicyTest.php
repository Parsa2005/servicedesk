<?php

namespace Tests\Feature\Policies;

use App\Models\Company;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use App\Policies\PanelTicketPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;
use App\Policies\TicketPolicy;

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

    private function makeCategory(Company $company, string $suffix = 'cat'): TicketCategory
    {
        return TicketCategory::create([
            'company_id' => $company->id,
            'name'       => 'دسته‌بندی',
            'slug'       => $suffix . '-' . $company->id . '-' . uniqid(),
        ]);
    }

    private function makeTicket(array $overrides = []): Ticket
    {
        $company = $overrides['company'] ?? Company::factory()->create();
        $targetCompany = $overrides['target_company'] ?? $company;
        $department = $overrides['department'] ?? $this->makeDepartment($company);
        $category = $overrides['category'] ?? $this->makeCategory($company);
        $author = $overrides['author'] ?? User::factory()->create([
            'level'      => 'user',
            'company_id' => $company->id,
        ]);

        unset($overrides['company'], $overrides['target_company'], $overrides['department'], $overrides['category'], $overrides['author']);

        return Ticket::create(array_merge([
            'company_id'        => $company->id,
            'target_company_id' => $targetCompany->id,
            'department_id'     => $department->id,
            'category_id'       => $category->id,
            'user_id'           => $author->id,
            'subject'           => 'تیکت تستی',
            'description'       => 'توضیحات تیکت',
            'priority'          => 'normal',
            'status'            => 'open',
        ], $overrides));
    }

    private function resolvePanelTicketShowRouteName(): ?string
    {
        foreach (['panel.tickets.show', 'admin.tickets.show'] as $name) {
            if (Route::has($name)) {
                return $name;
            }
        }

        return null;
    }

    public function test_creator_has_full_panel_ticket_access_via_policy_and_gate(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);
        $ticket = $this->makeTicket();

        $this->assertInstanceOf(TicketPolicy::class, Gate::getPolicyFor(Ticket::class));

        $this->assertTrue($this->policy->viewAny($creator));
        $this->assertTrue($this->policy->view($creator, $ticket));
        $this->assertTrue($this->policy->reply($creator, $ticket));
        $this->assertTrue($this->policy->manage($creator, $ticket));
        $this->assertTrue($this->policy->assign($creator, $ticket));
        $this->assertTrue($this->policy->close($creator, $ticket));
        $this->assertTrue($this->policy->delete($creator, $ticket));

        $this->assertTrue(Gate::forUser($creator)->allows('panel.tickets.viewAny'));
        $this->assertTrue(Gate::forUser($creator)->allows('panel.tickets.view', $ticket));
        $this->assertTrue(Gate::forUser($creator)->allows('panel.tickets.reply', $ticket));
        $this->assertTrue(Gate::forUser($creator)->allows('panel.tickets.manage', $ticket));
        $this->assertTrue(Gate::forUser($creator)->allows('panel.tickets.assign', $ticket));
        $this->assertTrue(Gate::forUser($creator)->allows('panel.tickets.close', $ticket));
        $this->assertTrue(Gate::forUser($creator)->allows('panel.tickets.delete', $ticket));
    }

    public function test_author_can_view_reply_and_close_own_ticket(): void
    {
        $company = Company::factory()->create();
        $deptA = $this->makeDepartment($company, 'dept-a');
        $author = User::factory()->create([
            'level'         => 'user',
            'company_id'    => $company->id,
            'department_id' => $deptA->id,
        ]);

        $ticket = $this->makeTicket([
            'company'    => $company,
            'department' => $deptA,
            'author'     => $author,
        ]);

        $this->assertTrue($this->policy->view($author, $ticket));
        $this->assertTrue($this->policy->close($author, $ticket));
        $this->assertTrue($this->policy->reply($author, $ticket));
    }

    public function test_same_department_staff_can_view_but_cannot_reply_manage_assign_or_delete(): void
    {
        $company = Company::factory()->create();
        $deptA = $this->makeDepartment($company, 'dept-a');
        $sameDeptStaff = User::factory()->create([
            'level'         => 'user',
            'company_id'    => $company->id,
            'department_id' => $deptA->id,
        ]);

        $ticket = $this->makeTicket([
            'company'    => $company,
            'department' => $deptA,
        ]);

        $this->assertTrue($this->policy->view($sameDeptStaff, $ticket));
        $this->assertFalse($this->policy->reply($sameDeptStaff, $ticket));
        $this->assertFalse($this->policy->manage($sameDeptStaff, $ticket));
        $this->assertFalse($this->policy->assign($sameDeptStaff, $ticket));
        $this->assertFalse($this->policy->delete($sameDeptStaff, $ticket));
    }

    public function test_other_department_staff_cannot_view_or_delete_ticket(): void
    {
        $company = Company::factory()->create();
        $deptA = $this->makeDepartment($company, 'dept-a');
        $deptB = $this->makeDepartment($company, 'dept-b');
        $otherDeptStaff = User::factory()->create([
            'level'         => 'user',
            'company_id'    => $company->id,
            'department_id' => $deptB->id,
        ]);

        $ticket = $this->makeTicket([
            'company'    => $company,
            'department' => $deptA,
        ]);

        $this->assertFalse($this->policy->view($otherDeptStaff, $ticket));
        $this->assertFalse($this->policy->delete($otherDeptStaff, $ticket));
    }

    public function test_unrelated_company_user_cannot_view_manage_assign_or_close_ticket_via_policy_and_route(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();
        $deptA = $this->makeDepartment($companyA);

        $author = User::factory()->create([
            'level'      => 'user',
            'company_id' => $companyA->id,
        ]);
        $outsider = User::factory()->create([
            'level'      => 'user',
            'company_id' => $companyB->id,
        ]);

        $ticket = $this->makeTicket([
            'company'    => $companyA,
            'department' => $deptA,
            'author'     => $author,
        ]);

        $this->assertFalse($this->policy->view($outsider, $ticket));
        $this->assertFalse($this->policy->reply($outsider, $ticket));
        $this->assertFalse($this->policy->manage($outsider, $ticket));
        $this->assertFalse($this->policy->assign($outsider, $ticket));
        $this->assertFalse($this->policy->close($outsider, $ticket));
        $this->assertFalse($this->policy->delete($outsider, $ticket));

        if (Gate::has('panel.tickets.view')) {
            $this->assertTrue(Gate::forUser($outsider)->denies('panel.tickets.view', $ticket));
        }

        $routeName = $this->resolvePanelTicketShowRouteName();
        if ($routeName !== null) {
            $this->actingAs($outsider)
                ->get(route($routeName, $ticket))
                ->assertForbidden();
        }
    }
}