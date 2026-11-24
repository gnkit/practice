<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DiaryReviewerRole;
use App\Models\Diary;
use App\Models\DiaryReviewer;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DiaryReviewer>
 */
class DiaryReviewerFactory extends Factory
{
    protected $model = DiaryReviewer::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'diary_id' => Diary::factory(),
            'user_id' => User::factory(),
            'role' => DiaryReviewerRole::Tutor->value,
            'grade' => null,
        ];
    }
}
