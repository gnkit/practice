<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Group;
use App\Models\Program;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Group>
 */
class GroupFactory extends Factory
{
    protected $model = Group::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'program_id' => Program::factory(),
            'code' => 'G-'.fake()->unique()->numerify('####'),
            'name_ru' => 'Группа '.fake()->unique()->numerify('####'),
            'name_kk' => null,
            'name_en' => null,
            'course' => 2,
            'language' => 'kk',
        ];
    }
}
