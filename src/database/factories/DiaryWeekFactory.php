<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DiaryWeekStatus;
use App\Models\Diary;
use App\Models\DiaryWeek;
use App\Services\Diaries\WeekGenerator;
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

    public function configure(): static
    {
        return $this->afterMaking(function (DiaryWeek $week): void {
            if ($week->starts_on !== null && $week->ends_on !== null) {
                return;
            }

            $diary = $week->diary;

            if ($diary === null) {
                return;
            }

            [$start, $end] = WeekGenerator::boundsFor(
                $diary->starts_on->toDateString(),
                $diary->ends_on->toDateString(),
                (int) $week->number,
            );

            $week->setAttribute('starts_on', $start->toDateString());
            $week->setAttribute('ends_on', $end->toDateString());
        });
    }
}
