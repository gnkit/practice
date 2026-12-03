<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Department;
use App\Models\ProgramGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProgramGroup>
 */
class ProgramGroupFactory extends Factory
{
    protected $model = ProgramGroup::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'code' => 'B'.fake()->unique()->numerify('###'),
            'name_ru' => 'ГОП '.fake()->unique()->numerify('####'),
            'name_kk' => null,
            'name_en' => null,
            'department_id' => Department::factory(),
        ];
    }
}
