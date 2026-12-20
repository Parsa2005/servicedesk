<?php

namespace Tests\Feature\Services;

use App\Models\Company;
use App\Models\Sla;
use App\Services\SlaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SlaServiceTest extends TestCase
{
    use RefreshDatabase;

    private SlaService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new SlaService();
    }

    public function test_get_company_slas_formatted_returns_defaults_and_formats_days(): void
    {
        $company = Company::factory()->create();

        Sla::create([
            'company_id' => $company->id,
            'priority'   => 'normal',
            'hours'      => 48,
        ]);

        Sla::create([
            'company_id' => $company->id,
            'priority'   => 'critical',
            'hours'      => 6,
        ]);

        $formatted = $this->service->getCompanySlasFormatted((int) $company->id);

        $this->assertEquals(['value' => 2, 'unit' => 'day', 'hours' => 48], $formatted['normal']);
        $this->assertEquals(['value' => 6, 'unit' => 'hour', 'hours' => 6], $formatted['critical']);
        $this->assertEquals(['value' => 12, 'unit' => 'hour', 'hours' => 12], $formatted['high']);
        $this->assertEquals(['value' => 3, 'unit' => 'day', 'hours' => 72], $formatted['low']);
    }

    public function test_save_company_slas_converts_day_and_hour_units(): void
    {
        $company = Company::factory()->create();

        $this->service->saveCompanySlas((int) $company->id, [
            'low'      => ['value' => 2, 'unit' => 'day'],
            'normal'   => ['value' => 1, 'unit' => 'day'],
            'high'     => ['value' => 4, 'unit' => 'hour'],
            'critical' => ['value' => 3, 'unit' => 'hour'],
        ]);

        $this->assertDatabaseHas('slas', ['company_id' => $company->id, 'priority' => 'low', 'hours' => 48]);
        $this->assertDatabaseHas('slas', ['company_id' => $company->id, 'priority' => 'normal', 'hours' => 24]);
        $this->assertDatabaseHas('slas', ['company_id' => $company->id, 'priority' => 'high', 'hours' => 4]);
        $this->assertDatabaseHas('slas', ['company_id' => $company->id, 'priority' => 'critical', 'hours' => 3]);
    }

    public function test_save_company_slas_enforces_minimum_one_hour(): void
    {
        $company = Company::factory()->create();

        $this->service->saveCompanySlas((int) $company->id, [
            'low'      => ['value' => 2, 'unit' => 'day'],
            'normal'   => ['value' => 1, 'unit' => 'day'],
            'high'     => ['value' => 4, 'unit' => 'hour'],
            'critical' => ['value' => 0, 'unit' => 'hour'],
        ]);

        $this->assertDatabaseHas('slas', ['company_id' => $company->id, 'priority' => 'critical', 'hours' => 1]);
    }
}