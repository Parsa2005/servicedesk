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

    private function createCreator(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'level' => 'creator',
        ], $attributes));
    }

    private function attachCompanyManagerRole(User $user): void
    {
        $role = Role::firstOrCreate(
            ['slug' => 'company-manager'],
            ['name' => 'Company Manager']
        );

        $user->roles()->syncWithoutDetaching([$role->id]);
    }

    private function createCompanyManager(?Company $company = null): User
    {
        $manager = User::factory()->create([
            'level' => 'admin',
            'company_id' => $company?->id,
        ]);

        $this->attachCompanyManagerRole($manager);

        return $manager;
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

    public function test_company_manager_can_update_own_company_critical_sla(): void
    {
        $company = Company::factory()->create();
        $manager = $this->createCompanyManager($company);

        $response = $this->actingAs($manager)
            ->put(route('panel.slas.update'), $this->validSlaPayload());

        $response->assertRedirect(route('panel.slas.index', ['company_id' => $company->id]));
        $this->assertDatabaseHas('slas', [
            'company_id' => $company->id,
            'priority'   => 'critical',
            'hours'      => 2,
        ]);
    }

    public function test_company_manager_can_update_own_company_normal_sla(): void
    {
        $company = Company::factory()->create();
        $manager = $this->createCompanyManager($company);

        $response = $this->actingAs($manager)
            ->put(route('panel.slas.update'), $this->validSlaPayload());

        $response->assertRedirect(route('panel.slas.index', ['company_id' => $company->id]));
        $this->assertDatabaseHas('slas', [
            'company_id' => $company->id,
            'priority'   => 'normal',
            'hours'      => 48,
        ]);
    }

    public function test_company_manager_can_update_own_company_low_sla(): void
    {
        $company = Company::factory()->create();
        $manager = $this->createCompanyManager($company);

        $response = $this->actingAs($manager)
            ->put(route('panel.slas.update'), $this->validSlaPayload());

        $response->assertRedirect(route('panel.slas.index', ['company_id' => $company->id]));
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
        $manager = $this->createCompanyManager($ownCompany);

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
        $creator = $this->createCreator();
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
        $creator = $this->createCreator();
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

    public function test_updating_existing_slas_does_not_duplicate_records(): void
    {
        $creator = $this->createCreator();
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
    }

    public function test_updating_existing_slas_overwrites_hours(): void
    {
        $creator = $this->createCreator();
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
        $this->assertDatabaseHas('slas', [
            'company_id' => $company->id,
            'priority'   => 'critical',
            'hours'      => 2,
        ]);
    }

    public function test_sla_priority_order_rejects_high_greater_than_normal(): void
    {
        $creator = $this->createCreator();
        $company = Company::factory()->create();

        // high (60h) > normal (48h)
        $highOverNormal = $this->validSlaPayload([
            'company_id' => $company->id,
            'slas' => [
                'critical' => ['value' => 2, 'unit' => 'hour'],
                'high'     => ['value' => 60, 'unit' => 'hour'],
                'normal'   => ['value' => 2, 'unit' => 'day'], // 48h
                'low'      => ['value' => 5, 'unit' => 'day'], // 120h
            ],
        ]);

        $this->actingAs($creator)
            ->put(route('panel.slas.update'), $highOverNormal)
            ->assertSessionHasErrors('slas.high.value');

        $this->assertDatabaseCount('slas', 0);
    }

    public function test_sla_priority_order_rejects_normal_greater_than_low(): void
    {
        $creator = $this->createCreator();
        $company = Company::factory()->create();

        // normal (96h) > low (72h)
        $normalOverLow = $this->validSlaPayload([
            'company_id' => $company->id,
            'slas' => [
                'critical' => ['value' => 2, 'unit' => 'hour'],
                'high'     => ['value' => 12, 'unit' => 'hour'],
                'normal'   => ['value' => 4, 'unit' => 'day'], // 96h
                'low'      => ['value' => 3, 'unit' => 'day'], // 72h
            ],
        ]);

        $this->actingAs($creator)
            ->put(route('panel.slas.update'), $normalOverLow)
            ->assertSessionHasErrors('slas.normal.value');

        $this->assertDatabaseCount('slas', 0);
    }

    public function test_sla_update_fails_with_invalid_values_units_or_company(): void
    {
        $creator = $this->createCreator();

        $response = $this->actingAs($creator)
            ->put(route('panel.slas.update'), [
                'company_id' => 999999,
                'slas' => [
                    'critical' => ['value' => 0, 'unit' => 'hour'],
                    'high'     => ['value' => 5, 'unit' => 'minute'],
                    'normal'   => ['value' => 24, 'unit' => 'hour'],
                    'low'      => ['value' => 48, 'unit' => 'hour'],
                ],
            ]);

        $response->assertSessionHasErrors([
            'company_id',
            'slas.critical.value',
            'slas.high.unit',
        ]);
        $this->assertDatabaseCount('slas', 0);
    }

    public function test_user_without_company_and_without_company_id_is_forbidden_on_update(): void
    {
        $creator = $this->createCreator(['company_id' => null]);

        $response = $this->actingAs($creator)
            ->put(route('panel.slas.update'), $this->validSlaPayload());

        $response->assertForbidden();
    }

    public function test_slas_index_redirects_to_dashboard_when_no_company_in_scope(): void
    {
        $manager = $this->createCompanyManager();

        $response = $this->actingAs($manager)->get(route('panel.slas.index'));

        $response->assertRedirect(route('panel.menu'))
            ->assertSessionHas('error');
    }

    public function test_slas_index_falls_back_to_first_allowed_company_when_foreign_id_passed(): void
    {
        $creator = $this->createCreator();

        $firstCompany = Company::factory()->create(['name' => 'Alpha Company']);
        $secondCompany = Company::factory()->create(['name' => 'Beta Company']);

        $response = $this->actingAs($creator)
            ->get(route('panel.slas.index', ['company_id' => 999999]));

        $response->assertOk()
            ->assertViewIs('panel.slas.index')
            ->assertViewHas('selectedCompany', function ($selected) use ($firstCompany, $secondCompany) {
                return in_array($selected->id, [$firstCompany->id, $secondCompany->id], true);
            });
    }
}