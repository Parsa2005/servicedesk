<?php

namespace Tests\Feature\Panel;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CompanyAccessTest extends TestCase
{
    use RefreshDatabase;

    private function makeCompany(array $attributes = []): Company
    {
        $name = $attributes['name'] ?? 'Company ' . Str::random(6);

        return Company::create(array_merge([
            'name' => $name,
            'slug' => Str::slug($name . '-' . Str::random(4)),
            'is_active' => true,
            'parent_id' => null,
        ], $attributes));
    }

    public function test_guest_cannot_access_companies_index(): void
    {
        $response = $this->get(route('panel.companies.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_regular_user_cannot_access_companies_index(): void
    {
        $user = User::factory()->create([
            'level' => 'user',
        ]);

        $response = $this->actingAs($user)->get(route('panel.companies.index'));

        $this->assertContains($response->status(), [403, 302]);
    }

    public function test_creator_can_view_and_create_company(): void
    {
        $creator = User::factory()->create([
            'level' => 'creator',
        ]);

        $this->actingAs($creator)
            ->get(route('panel.companies.index'))
            ->assertOk();

        $payload = [
            'name' => 'Test Holding',
            'slug' => 'test-holding',
            'is_active' => 1,
        ];

        $response = $this->actingAs($creator)
            ->post(route('panel.companies.store'), $payload);

        $response->assertRedirect(route('panel.companies.index'));
        $this->assertDatabaseHas('companies', [
            'name' => 'Test Holding',
        ]);
    }

    public function test_creator_can_update_company(): void
    {
        $creator = User::factory()->create([
            'level' => 'creator',
        ]);

        $company = $this->makeCompany([
            'name' => 'Old Company Name',
            'slug' => 'old-company-name',
        ]);

        $response = $this->actingAs($creator)
            ->put(route('panel.companies.update', $company), [
                'name' => 'Updated Company Name',
                'slug' => $company->slug,
                'is_active' => 1,
            ]);

        $response->assertRedirect(route('panel.companies.index'));
        $this->assertDatabaseHas('companies', [
            'id' => $company->id,
            'name' => 'Updated Company Name',
        ]);
    }

    public function test_creator_cannot_delete_company_that_has_children(): void
    {
        $creator = User::factory()->create([
            'level' => 'creator',
        ]);

        $parent = $this->makeCompany(['name' => 'Parent Corp']);
        $this->makeCompany([
            'name' => 'Child Corp',
            'parent_id' => $parent->id,
        ]);

        $response = $this->actingAs($creator)
            ->from(route('panel.companies.index'))
            ->delete(route('panel.companies.destroy', $parent));

        $response->assertRedirect(route('panel.companies.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('companies', [
            'id' => $parent->id,
        ]);
    }

    public function test_creator_can_delete_company_without_children(): void
    {
        $creator = User::factory()->create([
            'level' => 'creator',
        ]);

        $company = $this->makeCompany(['name' => 'Leaf Company']);

        $response = $this->actingAs($creator)
            ->from(route('panel.companies.index'))
            ->delete(route('panel.companies.destroy', $company));

        $response->assertRedirect(route('panel.companies.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('companies', [
            'id' => $company->id,
        ]);
    }

    public function test_admin_without_permission_cannot_view_companies(): void
    {
        $admin = User::factory()->create([
            'level' => 'admin',
        ]);

        $response = $this->actingAs($admin)->get(route('panel.companies.index'));

        $response->assertForbidden();
    }
}