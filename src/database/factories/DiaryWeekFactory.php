<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DiaryWeekStatus;
use App\Models\Diary;
use App\Models\DiaryWeek;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DiaryWeek>
 */
class DiaryWeekFactory extends Factory
{
    protected $model = DiaryWeek::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'diary_id' => Diary::factory(),
            'number' => 1,
            'status' => DiaryWeekStatus::Draft->value,
        ];
    }
}
