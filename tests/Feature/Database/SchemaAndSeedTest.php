<?php

namespace Tests\Feature\Database;

use App\Models\Permission;
use App\Models\Role;
use App\Models\TicketCategory;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchemaAndSeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_expected_tables_exist(): void
    {
        $tables = [
            'cache',
            'jobs',
            'companies',
            'departments',
            'users',
            'ticket_categories',
            'tickets',
            'ticket_comments',
            'ticket_attachments',
            'ticket_logs',
            'permissions',
            'roles',
            'role_permission',
            'role_user',
            'notifications',
            'slas',
        ];

        foreach ($tables as $table) {
            $this->assertTrue(
                Schema::hasTable($table),
                "Expected database table [{$table}] does not exist."
            );
        }
    }

    public function test_database_seeder_creates_creator_user(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertTrue(
            User::where('level', 'creator')->exists(),
            'Expected a seeded user with level [creator].'
        );
    }

    public function test_database_seeder_creates_core_records(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertGreaterThan(0, Role::count());
        $this->assertGreaterThan(0, Permission::count());
        $this->assertGreaterThan(0, TicketCategory::count());
        $this->assertGreaterThan(0, User::count());
    }

    public function test_database_seeder_is_idempotent_on_second_run(): void
    {
        $this->seed(DatabaseSeeder::class);

        $rolesCount = Role::count();
        $permissionsCount = Permission::count();
        $categoriesCount = TicketCategory::count();
        $usersCount = User::count();

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($rolesCount, Role::count());
        $this->assertSame($permissionsCount, Permission::count());
        $this->assertSame($categoriesCount, TicketCategory::count());
        $this->assertSame($usersCount, User::count());
    }
}