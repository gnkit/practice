<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Department;
use App\Models\Program;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Program>
 */
class ProgramFactory extends Factory
{
    protected $model = Program::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'department_id' => Department::factory(),
            'code' => 'P'.fake()->unique()->numerify('#####'),
            'name_ru' => 'Программа '.fake()->unique()->numerify('####'),
            'name_kz' => null,
            'name_en' => null,
            'level' => 'bachelor',
        ];
    }
}
