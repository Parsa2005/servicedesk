<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Ticket>
 */
class TicketFactory extends Factory
{
    protected $model = Ticket::class;

    public function definition(): array
    {
        $makeCompanyId = function () {
            if ($company = Company::query()->first()) {
                return $company->id;
            }

            $word = fake()->unique()->word();

            return Company::create([
                'name' => 'Company ' . $word,
                'slug' => Str::slug('company-' . $word . '-' . fake()->unique()->numberBetween(100, 9999)),
            ])->id;
        };

        $companyId = $makeCompanyId();

        return [
            'company_id' => $companyId,
            'target_company_id' => $companyId,
            'department_id' => function () use ($companyId) {
                if ($department = Department::query()->where('company_id', $companyId)->first()) {
                    return $department->id;
                }

                $word = fake()->unique()->word();

                return Department::create([
                    'company_id' => $companyId,
                    'name' => 'General ' . $word,
                    'slug' => Str::slug('dept-' . $word . '-' . fake()->unique()->numberBetween(100, 9999)),
                ])->id;
            },
            'category_id' => function () {
                if ($category = TicketCategory::query()->first()) {
                    return $category->id;
                }

                $word = fake()->unique()->word();

                return TicketCategory::create([
                    'name' => 'Support ' . $word,
                    'slug' => Str::slug('cat-' . $word . '-' . fake()->unique()->numberBetween(100, 9999)),
                ])->id;
            },
            'user_id' => User::factory(),
            'assigned_to' => null,
            'subject' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'priority' => 'normal',
            'status' => 'open',
        ];
    }
}