<?php

namespace Tests\Feature\Panel;

use App\Models\Company;
use App\Models\Role;
use App\Models\Sla;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SlaAccessTest extends TestCase
{
    use RefreshDatabase;

    private function attachCompanyManagerRole(User $user): void
    {
        $role = Role::firstOrCreate(
            ['slug' => 'company-manager'],
            ['name' => 'Company Manager']
        );

        $user->roles()->syncWithoutDetaching([$role->id]);
    }

    private function validSlaPayload(array $overrides = []): array
    {
        return array_replace_recursive([
            'slas' => [
                'critical' => ['value' => 2, 'unit' => 'hour'],
                'high'     => ['value' => 12, 'unit' => 'hour'],
                'normal'   => ['value' => 2, 'unit' => 'day'],  // 48 hours
                'low'      => ['value' => 3, 'unit' => 'day'],  // 72 hours
            ],
        ], $overrides);
    }

    public function test_guest_cannot_access_slas_index(): void
    {
        $response = $this->get(route('panel.slas.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_regular_user_cannot_access_slas_index(): void
    {
        $company = Company::factory()->create();
        $user = User::factory()->create([
            'level' => 'user',
            'company_id' => $company->id,
        ]);

        $response = $this->actingAs($user)->get(route('panel.slas.index'));

        $this->assertContains($response->status(), [403, 302]);
    }

    public function test_admin_without_manager_role_cannot_update_slas(): void
    {
        $company = Company::factory()->create();
        $admin = User::factory()->create([
            'level' => 'admin',
            'company_id' => $company->id,
        ]);

        $response = $this->actingAs($admin)
            ->put(route('panel.slas.update'), $this->validSlaPayload());

        $response->assertForbidden();
    }

    public function test_company_manager_can_update_own_company_slas(): void
    {
        $company = Company::factory()->create();
        $manager = User::factory()->create([
            'level' => 'admin',
            'company_id' => $company->id,
        ]);
        $this->attachCompanyManagerRole($manager);

        $response = $this->actingAs($manager)
            ->put(route('panel.slas.update'), $this->validSlaPayload());

        $response->assertRedirect(route('panel.slas.index', ['company_id' => $company->id]));

        $this->assertDatabaseHas('slas', [
            'company_id' => $company->id,
            'priority'   => 'critical',
            'hours'      => 2,
        ]);

        $this->assertDatabaseHas('slas', [
            'company_id' => $company->id,
            'priority'   => 'normal',
            'hours'      => 48,
        ]);

        $this->assertDatabaseHas('slas', [
            'company_id' => $company->id,
            'priority'   => 'low',
            'hours'      => 72,
        ]);
    }

    public function test_company_manager_cannot_update_other_company_slas(): void
    {
        $ownCompany = Company::factory()->create();
        $otherCompany = Company::factory()->create();

        $manager = User::factory()->create([
            'level' => 'admin',
            'company_id' => $ownCompany->id,
        ]);
        $this->attachCompanyManagerRole($manager);

        $payload = $this->validSlaPayload([
            'company_id' => $otherCompany->id,
        ]);

        $response = $this->actingAs($manager)
            ->put(route('panel.slas.update'), $payload);

        $response->assertForbidden();
        $this->assertDatabaseCount('slas', 0);
    }

    public function test_creator_can_update_any_company_slas(): void
    {
        $creator = User::factory()->create([
            'level' => 'creator',
        ]);
        $targetCompany = Company::factory()->create();

        $payload = $this->validSlaPayload([
            'company_id' => $targetCompany->id,
        ]);

        $response = $this->actingAs($creator)
            ->put(route('panel.slas.update'), $payload);

        $response->assertRedirect(route('panel.slas.index', ['company_id' => $targetCompany->id]));
        $this->assertDatabaseHas('slas', [
            'company_id' => $targetCompany->id,
            'priority'   => 'high',
            'hours'      => 12,
        ]);
    }

    public function test_sla_priority_order_validation_rejects_invalid_durations(): void
    {
        $creator = User::factory()->create([
            'level' => 'creator',
        ]);
        $company = Company::factory()->create();

        // critical (24h) > high (12h) -> باید خطای اعتبارسنجی بدهد
        $invalidPayload = $this->validSlaPayload([
            'company_id' => $company->id,
            'slas' => [
                'critical' => ['value' => 1, 'unit' => 'day'],
                'high'     => ['value' => 12, 'unit' => 'hour'],
            ],
        ]);

        $response = $this->actingAs($creator)
            ->put(route('panel.slas.update'), $invalidPayload);

        $response->assertSessionHasErrors('slas.critical.value');
        $this->assertDatabaseCount('slas', 0);
    }

    public function test_updating_existing_slas_overwrites_instead_of_duplicating(): void
    {
        $creator = User::factory()->create([
            'level' => 'creator',
        ]);
        $company = Company::factory()->create();

        Sla::create([
            'company_id' => $company->id,
            'priority'   => 'critical',
            'hours'      => 5,
        ]);

        $response = $this->actingAs($creator)
            ->put(route('panel.slas.update'), $this->validSlaPayload([
                'company_id' => $company->id,
            ]));

        $response->assertRedirect();
        $this->assertDatabaseCount('slas', 4);
        $this->assertDatabaseHas('slas', [
            'company_id' => $company->id,
            'priority'   => 'critical',
            'hours'      => 2,
        ]);
    }
}