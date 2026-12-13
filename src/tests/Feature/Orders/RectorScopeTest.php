<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Models\Order;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/**
 * Rector/vice-rector see everything but do not edit the composition: their
 * default set matches the dean (read + diary management), plus the module-wide
 * `view_all` flags that a global scope needs.
 */
class RectorScopeTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_rector_sees_every_order_but_cannot_edit_one(): void
    {
        $rector = $this->userWithRole('rector');
        $order = Order::factory()->create();

        $this->actingAs($rector)
            ->getJson("/api/v1/orders/{$order->id}")
            ->assertOk();

        $this->actingAs($rector)
            ->patchJson("/api/v1/orders/{$order->id}", ['title' => 'Новый'])
            ->assertForbidden();

        $this->actingAs($rector)
            ->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonPath('data.0.id', $order->id);
    }

    public function test_vice_rector_reads_users_of_every_faculty(): void
    {
        $viceRector = $this->userWithRole('vice_rector');
        $teacher = $this->userWithRole('teacher');
        $teacher->forceFill(['faculty_id' => null])->save();

        $response = $this->actingAs($viceRector)
            ->getJson('/api/v1/users?per_page=100')
            ->assertOk();

        $this->assertContains(
            $teacher->id,
            collect($response->json('data'))->pluck('id')->all(),
        );
    }
}
