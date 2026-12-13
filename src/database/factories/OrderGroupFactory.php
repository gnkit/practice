<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Group;
use App\Models\OrderGroup;
use App\Models\OrderSection;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderGroup>
 */
class OrderGroupFactory extends Factory
{
    protected $model = OrderGroup::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'order_section_id' => OrderSection::factory(),
            'sort_order' => 1,
            'group_id' => Group::factory(),
            'group_label' => 'Группа',
        ];
    }
}
