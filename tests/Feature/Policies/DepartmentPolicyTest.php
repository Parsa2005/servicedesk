<?php

namespace Tests\Feature\Policies;

use App\Models\Company;
use App\Models\Department;
use App\Models\User;
use App\Policies\DepartmentPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DepartmentPolicyTest extends TestCase
{
    use RefreshDatabase;

    private DepartmentPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new DepartmentPolicy();
    }

    private function makeDepartment(Company $company, string $suffix = 'dept'): Department
    {
        return Department::create([
            'company_id' => $company->id,
            'name'       => 'دپارتمان تست',
            'slug'       => $suffix . '-' . $company->id . '-' . uniqid(),
        ]);
    }

    public function test_creator_can_view_and_create_departments(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);

        $this->assertTrue($this->policy->viewAny($creator));
        $this->assertTrue($this->policy->create($creator));
    }

    public function test_creator_can_update_and_delete_department(): void
    {
        $creator = User::factory()->create(['level' => 'creator']);
        $company = Company::factory()->create();
        $department = $this->makeDepartment($company);

        $this->assertTrue($this->policy->update($creator, $department));
        $this->assertTrue($this->policy->delete($creator, $department));
    }

    public function test_user_without_department_cannot_view_any_or_create_department(): void
    {
        $company = Company::factory()->create();
        $user = User::factory()->create([
            'level'         => 'user',
            'company_id'    => $company->id,
            'department_id' => null,
        ]);

        $this->assertFalse($this->policy->viewAny($user));
        $this->assertFalse($this->policy->create($user));
    }

    public function test_user_without_department_cannot_update_or_delete_department(): void
    {
        $company = Company::factory()->create();
        $department = $this->makeDepartment($company);
        $user = User::factory()->create([
            'level'         => 'user',
            'company_id'    => $company->id,
            'department_id' => null,
        ]);

        $this->assertFalse($this->policy->update($user, $department));
        $this->assertFalse($this->policy->delete($user, $department));
    }

    public function test_user_in_same_department_cannot_update_or_delete_without_permission(): void
    {
        $company = Company::factory()->create();
        $department = $this->makeDepartment($company);

        $staff = User::factory()->create([
            'level'         => 'user',
            'company_id'    => $company->id,
            'department_id' => $department->id,
        ]);

        $this->assertFalse($this->policy->update($staff, $department));
        $this->assertFalse($this->policy->delete($staff, $department));
    }

    public function test_user_cannot_update_or_delete_other_department_without_permission(): void
    {
        $company = Company::factory()->create();
        $department = $this->makeDepartment($company);
        $otherDepartment = $this->makeDepartment($company, 'other');

        $staff = User::factory()->create([
            'level'         => 'user',
            'company_id'    => $company->id,
            'department_id' => $department->id,
        ]);

        $this->assertFalse($this->policy->update($staff, $otherDepartment));
        $this->assertFalse($this->policy->delete($staff, $otherDepartment));
    }
}