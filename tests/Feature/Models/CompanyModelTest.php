<?php

namespace Tests\Feature\Models;

use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_casts_route_key_and_hierarchy_traversal(): void
    {
        $root = Company::create([
            'name'      => 'شرکت مادر',
            'slug'      => 'root-co',
            'is_active' => 1,
        ]);

        $child = Company::create([
            'name'      => 'شرکت زیرمجموعه',
            'slug'      => 'child-co',
            'parent_id' => $root->id,
            'is_active' => 0,
        ]);

        $grandChild = Company::create([
            'name'      => 'شرکت نوه',
            'slug'      => 'grandchild-co',
            'parent_id' => $child->id,
            'is_active' => 1,
        ]);

        $foreignRoot = Company::create([
            'name'      => 'شرکت مستقل',
            'slug'      => 'foreign-co',
            'is_active' => 1,
        ]);

        $this->assertSame('slug', $root->getRouteKeyName());
        $this->assertIsBool($root->is_active);
        $this->assertTrue($root->is_active);
        $this->assertFalse($child->is_active);

        $this->assertTrue($grandChild->getRootCompany()->is($root));
        $this->assertTrue($grandChild->canInteractWith($root));
        $this->assertTrue($grandChild->canInteractWith($child));
        $this->assertFalse($grandChild->canInteractWith($foreignRoot));

        $descendantIds = $root->getDescendantCompanyIds();
        $this->assertContains($root->id, $descendantIds);
        $this->assertContains($child->id, $descendantIds);
        $this->assertContains($grandChild->id, $descendantIds);
        $this->assertNotContains($foreignRoot->id, $descendantIds);

        $groupCompanies = $child->getGroupCompanies();
        $this->assertCount(3, $groupCompanies);
        $this->assertTrue($groupCompanies->contains('id', $root->id));
        $this->assertTrue($groupCompanies->contains('id', $grandChild->id));
        $this->assertFalse($groupCompanies->contains('id', $foreignRoot->id));

        $descendantsOrdered = $root->getDescendantCompanies();
        $this->assertCount(3, $descendantsOrdered);
    }
}