<?php

namespace Tests\Feature\Models;

use App\Models\Company;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DepartmentModelTest extends TestCase
{
    use RefreshDatabase;

    private function createDepartmentGraph(): array
    {
        $company = Company::factory()->create();
        $department = Department::create([
            'company_id' => $company->id,
            'name'       => 'فنی و مهندسی',
            'slug'       => 'engineering-' . uniqid(),
        ]);

        $user = User::factory()->create([
            'company_id'    => $company->id,
            'department_id' => $department->id,
        ]);

        return compact('company', 'department', 'user');
    }

    public function test_department_uses_slug_as_route_key(): void
    {
        ['department' => $department] = $this->createDepartmentGraph();

        $this->assertSame('slug', $department->getRouteKeyName());
    }

    public function test_department_belongs_to_company(): void
    {
        ['company' => $company, 'department' => $department] = $this->createDepartmentGraph();

        $this->assertTrue($department->company->is($company));
    }

    public function test_department_has_many_users(): void
    {
        ['department' => $department, 'user' => $user] = $this->createDepartmentGraph();

        $this->assertTrue($department->users->contains('id', $user->id));
    }
}