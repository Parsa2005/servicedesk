<?php

namespace Tests\Feature\Models;

use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyModelTest extends TestCase
{
    use RefreshDatabase;

    private function createHierarchy(): array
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

        return compact('root', 'child', 'grandChild', 'foreignRoot');
    }

    public function test_company_uses_slug_as_route_key(): void
    {
        ['root' => $root] = $this->createHierarchy();

        $this->assertSame('slug', $root->getRouteKeyName());
    }

    public function test_company_casts_is_active_to_boolean(): void
    {
        ['root' => $root, 'child' => $child] = $this->createHierarchy();

        $this->assertIsBool($root->is_active);
        $this->assertTrue($root->is_active);
        $this->assertFalse($child->is_active);
    }

    public function test_get_root_company_returns_top_ancestor(): void
    {
        ['root' => $root, 'grandChild' => $grandChild] = $this->createHierarchy();

        $this->assertTrue($grandChild->getRootCompany()->is($root));
    }

    public function test_can_interact_with_allows_ancestor_and_parent_companies(): void
    {
        ['root' => $root, 'child' => $child, 'grandChild' => $grandChild] = $this->createHierarchy();

        $this->assertTrue($grandChild->canInteractWith($root));
        $this->assertTrue($grandChild->canInteractWith($child));
    }

    public function test_can_interact_with_denies_foreign_company(): void
    {
        ['grandChild' => $grandChild, 'foreignRoot' => $foreignRoot] = $this->createHierarchy();

        $this->assertFalse($grandChild->canInteractWith($foreignRoot));
    }

    public function test_descendant_company_ids_includes_hierarchy_and_excludes_foreign(): void
    {
        ['root' => $root, 'child' => $child, 'grandChild' => $grandChild, 'foreignRoot' => $foreignRoot] = $this->createHierarchy();

        $descendantIds = $root->getDescendantCompanyIds();

        $this->assertContains($root->id, $descendantIds);
        $this->assertContains($child->id, $descendantIds);
        $this->assertContains($grandChild->id, $descendantIds);
        $this->assertNotContains($foreignRoot->id, $descendantIds);
    }

    public function test_get_group_companies_returns_entire_tree_without_foreign(): void
    {
        ['root' => $root, 'child' => $child, 'grandChild' => $grandChild, 'foreignRoot' => $foreignRoot] = $this->createHierarchy();

        $groupCompanies = $child->getGroupCompanies();

        $this->assertCount(3, $groupCompanies);
        $this->assertTrue($groupCompanies->contains('id', $root->id));
        $this->assertTrue($groupCompanies->contains('id', $grandChild->id));
        $this->assertFalse($groupCompanies->contains('id', $foreignRoot->id));
    }

    public function test_get_descendant_companies_returns_all_three_nodes(): void
    {
        ['root' => $root] = $this->createHierarchy();

        $descendantsOrdered = $root->getDescendantCompanies();

        $this->assertCount(3, $descendantsOrdered);
    }
}