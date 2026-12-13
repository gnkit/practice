<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Order;
use App\Models\OrderSection;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderSection>
 */
class OrderSectionFactory extends Factory
{
    protected $model = OrderSection::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'sort_order' => 1,
            'number_label' => '1',
            'body' => 'Пункт приказа',
            'starts_on' => '2026-01-19',
            'ends_on' => '2026-05-01',
        ];
    }
}
