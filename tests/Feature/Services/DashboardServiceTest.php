<?php

namespace Tests\Feature\Services;

use App\Models\Company;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use App\Services\DashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class DashboardServiceTest extends TestCase
{
    use RefreshDatabase;

    private DashboardService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new DashboardService();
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

    public function test_dashboard_stats_returns_expected_structure_for_creator(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);
        $company = Company::factory()->create();
        $dept = $this->makeDepartment($company);
        $cat = $this->makeCategory();
        $author = User::factory()->create(['level' => 'user', 'company_id' => $company->id]);

        Ticket::create([
            'company_id'        => $company->id,
            'target_company_id' => $company->id,
            'department_id'     => $dept->id,
            'category_id'       => $cat->id,
            'user_id'           => $author->id,
            'subject'           => 'تیکت باز امروز',
            'description'       => 'شرح',
            'priority'          => 'high',
            'status'            => 'open',
        ]);

        $result = $this->service->getDashboardStats($creator);

        $this->assertArrayHasKey('stats', $result);
        $this->assertArrayHasKey('ticketStats', $result);
        $this->assertEquals(2, $result['stats']['total_users']);
        $this->assertEquals(1, $result['ticketStats']['open_today']);
        $this->assertEquals(1, $result['ticketStats']['by_status']['open'] ?? 0);
        $this->assertEquals(1, $result['ticketStats']['by_priority']['high'] ?? 0);
    }

    public function test_report_stats_filters_by_company_and_status(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);
        $companyA = Company::factory()->create(['name' => 'شرکت A']);
        $companyB = Company::factory()->create(['name' => 'شرکت B']);
        $deptA = $this->makeDepartment($companyA, 'a');
        $deptB = $this->makeDepartment($companyB, 'b');
        $cat = $this->makeCategory();
        $user = User::factory()->create(['level' => 'user', 'company_id' => $companyA->id]);

        $matchingTicket = Ticket::create([
            'company_id'        => $companyA->id,
            'target_company_id' => $companyA->id,
            'department_id'     => $deptA->id,
            'category_id'       => $cat->id,
            'user_id'           => $user->id,
            'subject'           => 'تیکت هدف',
            'description'       => 'شرح',
            'priority'          => 'normal',
            'status'            => 'resolved',
        ]);

        Ticket::create([
            'company_id'        => $companyB->id,
            'target_company_id' => $companyB->id,
            'department_id'     => $deptB->id,
            'category_id'       => $cat->id,
            'user_id'           => $user->id,
            'subject'           => 'تیکت غیرمرتبط',
            'description'       => 'شرح',
            'priority'          => 'normal',
            'status'            => 'open',
        ]);

        $request = Request::create('/panel/reports', 'GET', [
            'company_id' => $companyA->id,
            'status'     => 'resolved',
        ]);

        $report = $this->service->getReportStats($creator, $request);

        $this->assertCount(1, $report['reportTickets']->items());
        $this->assertEquals($matchingTicket->id, $report['reportTickets']->first()->id);
        $this->assertEquals($companyA->id, $report['filters']['company_id']);
        $this->assertEquals('resolved', $report['filters']['status']);
    }

    public function test_user_without_company_gets_zero_stats(): void
    {
        $userWithoutCompany = User::factory()->create([
            'level'      => 'user',
            'company_id' => null,
        ]);

        $result = $this->service->getDashboardStats($userWithoutCompany);

        $this->assertEquals(0, $result['stats']['total_users']);
        $this->assertEquals(0, $result['ticketStats']['open_today']);
        $this->assertEquals(0, $result['ticketStats']['sla_met_percentage']);
    }
}