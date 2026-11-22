<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Department;
use App\Models\Faculty;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Department>
 */
class DepartmentFactory extends Factory
{
    protected $model = Department::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'faculty_id' => Faculty::factory(),
            'name_ru' => 'Кафедра '.fake()->unique()->numerify('####'),
            'name_kz' => null,
            'name_en' => null,
        ];
    }
}
