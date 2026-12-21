<?php

namespace Tests\Feature\Services;

use App\Models\Company;
use App\Models\User;
use App\Services\CompanyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyServiceTest extends TestCase
{
    use RefreshDatabase;

    private CompanyService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new CompanyService();
    }

    public function test_creator_can_list_all_companies(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);
        $companyA = Company::factory()->create(['name' => 'شرکت الف']);
        $companyB = Company::factory()->create(['name' => 'شرکت ب']);

        $all = $this->service->getAllCompanies($creator);

        $this->assertCount(2, $all);
        $this->assertTrue($all->contains('id', $companyA->id));
        $this->assertTrue($all->contains('id', $companyB->id));
    }

    public function test_creator_can_list_paginated_companies(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);
        Company::factory()->create(['name' => 'شرکت الف']);
        Company::factory()->create(['name' => 'شرکت ب']);

        $paginated = $this->service->getPaginatedCompanies($creator);

        $this->assertCount(2, $paginated->items());
    }

    public function test_user_without_company_gets_empty_all_companies_collection(): void
    {
        Company::factory()->create();
        $user = User::factory()->create([
            'level'      => 'user',
            'company_id' => null,
        ]);

        $this->assertCount(0, $this->service->getAllCompanies($user));
    }

    public function test_user_without_company_gets_empty_paginated_companies(): void
    {
        Company::factory()->create();
        $user = User::factory()->create([
            'level'      => 'user',
            'company_id' => null,
        ]);

        $this->assertCount(0, $this->service->getPaginatedCompanies($user)->items());
    }

    public function test_create_company_persists_record(): void
    {
        $company = $this->service->createCompany([
            'name' => 'شرکت اولیه',
            'slug' => 'initial-company-' . uniqid(),
        ]);

        $this->assertDatabaseHas('companies', [
            'id'   => $company->id,
            'name' => 'شرکت اولیه',
        ]);
    }

    public function test_update_company_updates_record(): void
    {
        $company = $this->service->createCompany([
            'name' => 'شرکت اولیه',
            'slug' => 'initial-company-' . uniqid(),
        ]);

        $updated = $this->service->updateCompany($company, [
            'name' => 'شرکت به‌روزشده',
        ]);

        $this->assertTrue($updated);
        $this->assertDatabaseHas('companies', [
            'id'   => $company->id,
            'name' => 'شرکت به‌روزشده',
        ]);
    }

    public function test_get_other_companies_excludes_current_company(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);
        $company = Company::factory()->create(['name' => 'شرکت اولیه']);
        $other = Company::factory()->create(['name' => 'شرکت دیگر']);

        $others = $this->service->getOtherCompanies($company, $creator);

        $this->assertTrue($others->contains('id', $other->id));
        $this->assertFalse($others->contains('id', $company->id));
    }

    public function test_delete_company_removes_record(): void
    {
        $company = Company::factory()->create(['name' => 'شرکت قابل حذف']);

        $deleted = $this->service->deleteCompany($company);

        $this->assertTrue($deleted);
        $this->assertDatabaseMissing('companies', ['id' => $company->id]);
    }
}