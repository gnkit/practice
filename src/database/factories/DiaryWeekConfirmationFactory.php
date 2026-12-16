<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\DiaryWeek;
use App\Models\DiaryWeekConfirmation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DiaryWeekConfirmation>
 */
class DiaryWeekConfirmationFactory extends Factory
{
    protected $model = DiaryWeekConfirmation::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'diary_week_id' => DiaryWeek::factory(),
            'user_id' => User::factory(),
            'comment' => null,
        ];
    }
}
