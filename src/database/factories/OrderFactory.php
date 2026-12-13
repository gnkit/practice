<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\OrderDocumentStatus;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    protected $model = Order::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'type' => OrderType::Direction,
            'status' => OrderStatus::Draft,
            'document_status' => OrderDocumentStatus::None,
            'number' => 'ORD-'.fake()->unique()->numerify('#####'),
            'academic_year' => '2025-2026',
            'locale' => 'kk',
            'title' => 'Приказ о направлении на практику',
            'preamble' => 'БҰЙЫРАМЫН:',
            'signatory_label' => 'Ректор',
        ];
    }
}
