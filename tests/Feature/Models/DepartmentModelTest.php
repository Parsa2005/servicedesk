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

    public function test_department_route_key_and_relationships(): void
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

        $this->assertSame('slug', $department->getRouteKeyName());
        $this->assertTrue($department->company->is($company));
        $this->assertTrue($department->users->contains('id', $user->id));
    }
}