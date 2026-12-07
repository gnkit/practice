<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Models\Assignment;
use App\Models\Institution;
use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class OrderScopeTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    private User $tutor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->tutor = $this->userWithRole('teacher');
    }

    private function assignment(User $student, Order $order): Assignment
    {
        return Assignment::factory()->create([
            'order_id' => $order->id,
            'student_id' => $student->id,
            'institution_id' => Institution::factory()->create()->id,
            'tutor_id' => $this->tutor->id,
        ]);
    }

    /**
     * Builds three orders: one with only a faculty A assignment, one with only
     * a faculty B assignment and one with both. Returns the dean of faculty A
     * and the created records.
     *
     * @return array<string, mixed>
     */
    private function scopedData(): array
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');

        $studentA = $this->reportStudent($facultyA, $departmentA, $groupA, 'Студент А');
        $studentB = $this->reportStudent($facultyB, $departmentB, $groupB, 'Студент Б');

        $orderA = Order::factory()->create(['number' => 'A-1']);
        $orderB = Order::factory()->create(['number' => 'B-1']);
        $orderAB = Order::factory()->create(['number' => 'AB-1']);

        $this->assignment($studentA, $orderA);
        $this->assignment($studentB, $orderB);
        $this->assignment($studentA, $orderAB);
        $this->assignment($studentB, $orderAB);

        $dean = $this->userWithRole('dean', ['faculty_id' => $facultyA->id]);

        return [
            'dean' => $dean,
            'facultyA' => $facultyA,
            'orderA' => $orderA,
            'orderB' => $orderB,
            'orderAB' => $orderAB,
        ];
    }

    public function test_dean_with_orders_manage_sees_all_orders_and_scoped_counts(): void
    {
        ['dean' => $dean, 'orderA' => $orderA, 'orderB' => $orderB, 'orderAB' => $orderAB] = $this->scopedData();

        $response = $this->actingAs($dean)
            ->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $rows = collect($response->json('data'))->keyBy('id');

        $this->assertTrue($rows->has($orderA->id));
        $this->assertTrue($rows->has($orderB->id));
        $this->assertTrue($rows->has($orderAB->id));
        $this->assertSame(1, $rows[$orderAB->id]['assignments_count']);
    }

    public function test_dean_with_orders_manage_can_view_an_order_without_own_assignments(): void
    {
        ['dean' => $dean, 'orderB' => $orderB] = $this->scopedData();

        $this->actingAs($dean)
            ->getJson("/api/v1/orders/{$orderB->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $orderB->id)
            ->assertJsonPath('data.assignments_count', 0);
    }

    public function test_dean_without_scope_still_sees_orders_as_a_manager(): void
    {
        $this->scopedData();

        $this->actingAs($this->userWithRole('dean'))
            ->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonCount(3, 'data');
    }

    public function test_admin_sees_all_orders_with_full_counts(): void
    {
        ['orderAB' => $orderAB] = $this->scopedData();

        $response = $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $rows = collect($response->json('data'))->keyBy('id');

        $this->assertSame(2, $rows[$orderAB->id]['assignments_count']);
    }

    public function test_admin_with_scope_still_sees_everything(): void
    {
        ['orderAB' => $orderAB, 'facultyA' => $facultyA] = $this->scopedData();

        $admin = $this->userWithRole('admin', ['faculty_id' => $facultyA->id]);

        $response = $this->actingAs($admin)
            ->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $rows = collect($response->json('data'))->keyBy('id');

        $this->assertSame(2, $rows[$orderAB->id]['assignments_count']);
    }

    public function test_custom_role_without_orders_view_all_is_scoped_by_faculty(): void
    {
        ['orderA' => $orderA, 'orderB' => $orderB, 'orderAB' => $orderAB, 'facultyA' => $facultyA] = $this->scopedData();

        $role = Role::findOrCreate('order_supervisor', 'web');
        $role->syncPermissions(['orders.view']);
        $supervisor = $this->userWithRole('order_supervisor', ['faculty_id' => $facultyA->id]);

        $response = $this->actingAs($supervisor)
            ->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $rows = collect($response->json('data'))->keyBy('id');

        $this->assertTrue($rows->has($orderA->id));
        $this->assertFalse($rows->has($orderB->id));
        $this->assertTrue($rows->has($orderAB->id));
        $this->assertSame(1, $rows[$orderAB->id]['assignments_count']);
    }

    public function test_custom_role_with_orders_view_all_sees_all_orders(): void
    {
        ['orderAB' => $orderAB, 'facultyA' => $facultyA] = $this->scopedData();

        $role = Role::findOrCreate('order_supervisor', 'web');
        $role->syncPermissions(['orders.view', 'orders.view_all']);
        $supervisor = $this->userWithRole('order_supervisor', ['faculty_id' => $facultyA->id]);

        $response = $this->actingAs($supervisor)
            ->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $rows = collect($response->json('data'))->keyBy('id');

        $this->assertSame(2, $rows[$orderAB->id]['assignments_count']);
    }
}
