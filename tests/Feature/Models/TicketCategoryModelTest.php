<?php

namespace Tests\Feature\Models;

use App\Models\Company;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketCategoryModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_ticket_category_company_and_tickets_relationships(): void
    {
        $company = Company::factory()->create();
        $department = Department::create([
            'company_id' => $company->id,
            'name'       => 'پشتیبانی',
            'slug'       => 'support-' . uniqid(),
        ]);
        $category = TicketCategory::create([
            'company_id' => $company->id,
            'name'       => 'نرم‌افزار',
            'slug'       => 'software-' . uniqid(),
        ]);
        $user = User::factory()->create(['company_id' => $company->id]);

        $ticket = Ticket::create([
            'company_id'        => $company->id,
            'target_company_id' => $company->id,
            'department_id'     => $department->id,
            'category_id'       => $category->id,
            'user_id'           => $user->id,
            'assigned_to'       => null,
            'subject'           => 'تیکت دسته‌بندی',
            'description'       => 'توضیحات',
            'priority'          => 'normal',
            'status'            => 'open',
        ]);

        $this->assertTrue($category->company->is($company));
        $this->assertTrue($category->tickets->contains('id', $ticket->id));
    }
}