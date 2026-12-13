<?php

namespace Tests\Feature\Models;

use App\Models\Company;
use App\Models\Sla;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SlaModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_sla_belongs_to_company(): void
    {
        $company = Company::factory()->create();

        $sla = Sla::create([
            'company_id' => $company->id,
            'priority'   => 'high',
            'hours'      => 24,
        ]);

        $this->assertTrue($sla->company->is($company));
    }
}