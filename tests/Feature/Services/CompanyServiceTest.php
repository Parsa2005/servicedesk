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

    public function test_creator_can_list_all_and_paginated_companies(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);
        $companyA = Company::factory()->create(['name' => 'شرکت الف']);
        $companyB = Company::factory()->create(['name' => 'شرکت ب']);

        $all = $this->service->getAllCompanies($creator);
        $paginated = $this->service->getPaginatedCompanies($creator);

        $this->assertCount(2, $all);
        $this->assertCount(2, $paginated->items());
        $this->assertTrue($all->contains('id', $companyA->id));
        $this->assertTrue($all->contains('id', $companyB->id));
    }

    public function test_user_without_company_gets_empty_company_list(): void
    {
        Company::factory()->create();
        $user = User::factory()->create([
            'level'      => 'user',
            'company_id' => null,
        ]);

        $this->assertCount(0, $this->service->getAllCompanies($user));
        $this->assertCount(0, $this->service->getPaginatedCompanies($user)->items());
    }

    public function test_create_update_and_delete_company_lifecycle(): void
    {
        $company = $this->service->createCompany([
            'name' => 'شرکت اولیه',
            'slug' => 'initial-company-' . uniqid(),
        ]);

        $this->assertDatabaseHas('companies', [
            'id'   => $company->id,
            'name' => 'شرکت اولیه',
        ]);

        $updated = $this->service->updateCompany($company, [
            'name' => 'شرکت به‌روزشده',
        ]);

        $this->assertTrue($updated);
        $this->assertDatabaseHas('companies', [
            'id'   => $company->id,
            'name' => 'شرکت به‌روزشده',
        ]);

        $other = Company::factory()->create(['name' => 'شرکت دیگر']);
        $othersForFirst = $this->service->getOtherCompanies($company, User::factory()->create(['level' => 'creator']));

        $this->assertTrue($othersForFirst->contains('id', $other->id));
        $this->assertFalse($othersForFirst->contains('id', $company->id));

        $deleted = $this->service->deleteCompany($company);

        $this->assertTrue($deleted);
        $this->assertDatabaseMissing('companies', ['id' => $company->id]);
    }
}