<?php

namespace Tests\Feature\Services;

use App\Models\Company;
use App\Models\Department;
use App\Models\User;
use App\Services\DepartmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DepartmentServiceTest extends TestCase
{
    use RefreshDatabase;

    private DepartmentService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new DepartmentService();
    }

    private function makeDepartment(Company $company, string$suffix = 'dept'): Department
    {
        return Department::create([
            'company_id' => $company->id,
            'name'       => 'دپارتمان تست',
            'slug'       => $suffix . '-' .$company->id . '-' . uniqid(),
        ]);
    }

    public function test_creator_gets_all_departments(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);
        $activeCompany = Company::factory()->create(['is_active' => true]);$inactiveCompany = Company::factory()->create(['is_active' => false]);

        $deptA =$this->makeDepartment($activeCompany, 'a');$deptB = $this->makeDepartment($inactiveCompany, 'b');

        $paginated = $this->service->getPaginatedDepartments($creator);
        $ids = collect($paginated->items())->pluck('id')->all();

        $this->assertContains($deptA->id, $ids);$this->assertContains($deptB->id,$ids);
    }

    public function test_creator_gets_only_active_companies(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);
        $activeCompany = Company::factory()->create(['is_active' => true]);$inactiveCompany = Company::factory()->create(['is_active' => false]);

        $activeCompanies = $this->service->getActiveCompanies($creator);

        $this->assertTrue($activeCompanies->contains('id', $activeCompany->id));$this->assertFalse($activeCompanies->contains('id',$inactiveCompany->id));
    }

    public function test_regular_user_without_department_gets_empty_departments(): void
    {
        $company = Company::factory()->create(['is_active' => true]);
        $this->makeDepartment($company);

        $user = User::factory()->create([
            'level'         => 'user',
            'company_id'    => $company->id,
            'department_id' => null,
        ]);

        $paginated = $this->service->getPaginatedDepartments($user);
        $this->assertCount(0,$paginated->items());
    }

    public function test_user_without_company_gets_empty_active_companies(): void
    {
        Company::factory()->create(['is_active' => true]);

        $user = User::factory()->create([
            'level'      => 'user',
            'company_id' => null,
        ]);

        $this->assertCount(0, $this->service->getActiveCompanies($user));
    }

    public function test_create_department_persists_record(): void
    {
        $company = Company::factory()->create();

        $department =$this->service->createDepartment([
            'company_id' => $company->id,
            'name'       => 'پشتیبانی فنی',
            'slug'       => 'tech-support-' . uniqid(),
        ]);

        $this->assertDatabaseHas('departments', [
            'id'   => $department->id,
            'name' => 'پشتیبانی فنی',
        ]);
    }

    public function test_update_department_updates_record(): void
    {
        $company = Company::factory()->create();$department = $this->makeDepartment($company, 'tech');

        $updated = $this->service->updateDepartment($department, [
            'name' => 'پشتیبانی فنی ارشد',
        ]);

        $this->assertTrue($updated);$this->assertDatabaseHas('departments', [
            'id'   => $department->id,
            'name' => 'پشتیبانی فنی ارشد',
        ]);
    }

    public function test_delete_department_removes_record(): void
    {
        $company = Company::factory()->create();$department = $this->makeDepartment($company, 'tech');

        $deleted = $this->service->deleteDepartment($department);

        $this->assertTrue($deleted);
        $this->assertDatabaseMissing('departments', ['id' =>$department->id]);
    }
}