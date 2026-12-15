<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Institution;
use App\Models\OrderGroup;
use App\Models\OrderGroupStudent;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderGroupStudent>
 */
class OrderGroupStudentFactory extends Factory
{
    protected $model = OrderGroupStudent::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'order_group_id' => OrderGroup::factory(),
            'row_no' => fake()->unique()->numberBetween(1, 10000),
            'student_id' => User::factory(),
            'institution_id' => Institution::factory(),
            'place_label' => 'Тараз қаласы, № 5 мектеп-гимназиясы',
            // Spec 123: rows must carry a main place and an active teacher.
            'tutor_id' => User::factory()->afterCreating(
                static function (User $tutor): void {
                    if (Role::query()->where('name', 'teacher')->exists()) {
                        $tutor->assignRole('teacher');
                    }
                },
            ),
            'supervisor_label' => 'Кудебаева З.Н., п.ғ.к., доцент',
        ];
    }
}
