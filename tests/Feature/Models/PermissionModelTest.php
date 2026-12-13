<?php

namespace Tests\Feature\Models;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissionModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_permission_route_key_hierarchy_and_role_relation(): void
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

        $this->assertSame('slug', $parent->getRouteKeyName());
        $this->assertTrue($child->parent->is($parent));
        $this->assertTrue($parent->children->contains('id', $child->id));
        $this->assertTrue($child->roles->contains('id', $role->id));
    }
}