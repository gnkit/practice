<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Assignment;
use App\Models\Institution;
use App\Models\Order;
use App\Models\PracticeType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Assignment>
 */
class AssignmentFactory extends Factory
{
    protected $model = Assignment::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $start = now()->startOfMonth();

        return [
            'order_id' => Order::factory(),
            'student_id' => User::factory(),
            'practice_type_id' => PracticeType::factory(),
            'institution_id' => Institution::factory(),
            'course' => 2,
            'language' => 'ru',
            'starts_on' => $start->toDateString(),
            'ends_on' => $start->copy()->addMonth()->toDateString(),
            'submission_deadline' => $start->copy()->addMonth()->addDays(7)->toDateString(),
            'place_name' => 'Организация',
            'status' => Assignment::STATUS_ACTIVE,
        ];
    }
}
