<?php

namespace Tests\Feature\Models;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissionModelTest extends TestCase
{
    use RefreshDatabase;

    private function createPermissionHierarchy(): array
    {
        $parent = Permission::create([
            'name' => 'مدیریت تیکت‌ها',
            'slug' => 'tickets.manage',
        ]);

        $child = Permission::create([
            'name'      => 'پاسخ به تیکت‌ها',
            'slug'      => 'tickets.reply',
            'parent_id' => $parent->id,
        ]);

        $role = Role::create([
            'name' => 'پشتیبان',
            'slug' => 'support-role',
        ]);

        $role->permissions()->attach($child->id);

        return compact('parent', 'child', 'role');
    }

    public function test_permission_uses_slug_as_route_key(): void
    {
        ['parent' => $parent] = $this->createPermissionHierarchy();

        $this->assertSame('slug', $parent->getRouteKeyName());
    }

    public function test_child_permission_belongs_to_parent(): void
    {
        ['parent' => $parent, 'child' => $child] = $this->createPermissionHierarchy();

        $this->assertTrue($child->parent->is($parent));
    }

    public function test_parent_permission_has_many_children(): void
    {
        ['parent' => $parent, 'child' => $child] = $this->createPermissionHierarchy();

        $this->assertTrue($parent->children->contains('id', $child->id));
    }

    public function test_permission_belongs_to_many_roles(): void
    {
        ['child' => $child, 'role' => $role] = $this->createPermissionHierarchy();

        $this->assertTrue($child->roles->contains('id', $role->id));
    }
}