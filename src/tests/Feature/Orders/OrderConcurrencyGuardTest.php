<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Enums\OrderStatus;
use App\Exceptions\ApiConflictException;
use App\Models\Order;
use App\Services\Orders\OrderService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class OrderConcurrencyGuardTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_service_update_rejects_a_signed_order_even_when_the_policy_is_bypassed(): void
    {
        $order = Order::factory()->create(['status' => OrderStatus::Signed]);

        $this->expectException(ApiConflictException::class);

        app(OrderService::class)->update($order, ['title' => 'Новый заголовок'], $this->userWithRole('admin'));
    }

    public function test_service_delete_rejects_a_signed_order_even_when_the_policy_is_bypassed(): void
    {
        $order = Order::factory()->create(['status' => OrderStatus::Signed]);

        $this->expectException(ApiConflictException::class);

        app(OrderService::class)->delete($order, $this->userWithRole('admin'));
    }
}
