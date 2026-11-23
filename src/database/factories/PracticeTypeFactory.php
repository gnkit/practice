<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\PracticeType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PracticeType>
 */
class PracticeTypeFactory extends Factory
{
    protected $model = PracticeType::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'code' => 'PT-'.fake()->unique()->numerify('####'),
            'name_ru' => 'Практика '.fake()->unique()->numerify('####'),
            'is_active' => true,
        ];
    }
}
