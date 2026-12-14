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

    public function test_database_seeder_runs_cleanly_and_is_idempotent(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertTrue(
            User::where('level', 'creator')->exists(),
            'Expected a seeded user with level [creator].'
        );

        $rolesCount = Role::count();
        $permissionsCount = Permission::count();
        $categoriesCount = TicketCategory::count();
        $usersCount = User::count();

        $this->assertGreaterThan(0, $rolesCount);
        $this->assertGreaterThan(0, $permissionsCount);
        $this->assertGreaterThan(0, $categoriesCount);
        $this->assertGreaterThan(0, $usersCount);

        // اجرای مجدد سیدر نباید رکورد تکراری بسازد یا خطا بدهد
        $this->seed(DatabaseSeeder::class);

        $this->assertSame($rolesCount, Role::count());
        $this->assertSame($permissionsCount, Permission::count());
        $this->assertSame($categoriesCount, TicketCategory::count());
        $this->assertSame($usersCount, User::count());
    }
}