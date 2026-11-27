<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Faculty;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Faculty>
 */
class FacultyFactory extends Factory
{
    protected $model = Faculty::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name_ru' => 'Факультет '.fake()->unique()->numerify('####'),
            'name_kk' => null,
            'name_en' => null,
        ];
    }
}
