<?php

declare(strict_types=1);

namespace Tests\Feature\Reference;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\Group;
use App\Models\Order;
use App\Models\OrderGroup;
use App\Models\OrderSection;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class ReferenceOrderLinksTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_group_referenced_by_an_order_returns_409_without_audit(): void
    {
        $admin = $this->userWithRole('admin');
        $group = Group::factory()->create();
        $section = OrderSection::factory()->create();
        OrderGroup::factory()->create([
            'order_section_id' => $section->id,
            'group_id' => $group->id,
        ]);

        $this->actingAs($admin)
            ->deleteJson("/api/v1/groups/{$group->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'reference_in_use');

        $this->assertDatabaseHas('groups', ['id' => $group->id]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'group.deleted']);
    }

    public function test_faculty_and_department_referenced_by_an_order_return_409(): void
    {
        $admin = $this->userWithRole('admin');
        $faculty = Faculty::factory()->create();
        $department = Department::factory()->create(['faculty_id' => $faculty->id]);
        Order::factory()->create([
            'faculty_id' => $faculty->id,
            'department_id' => $department->id,
        ]);

        $this->actingAs($admin)
            ->deleteJson("/api/v1/faculties/{$faculty->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'reference_in_use');

        $this->actingAs($admin)
            ->deleteJson("/api/v1/departments/{$department->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'reference_in_use');

        $this->assertDatabaseHas('faculties', ['id' => $faculty->id]);
        $this->assertDatabaseHas('departments', ['id' => $department->id]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'faculty.deleted']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'department.deleted']);
    }

    public function test_group_deletes_after_the_order_is_gone(): void
    {
        $admin = $this->userWithRole('admin');
        $group = Group::factory()->create();
        $order = Order::factory()->create();
        $section = OrderSection::factory()->create(['order_id' => $order->id]);
        OrderGroup::factory()->create([
            'order_section_id' => $section->id,
            'group_id' => $group->id,
        ]);

        $this->actingAs($admin)->deleteJson("/api/v1/orders/{$order->id}")->assertNoContent();
        $this->actingAs($admin)->deleteJson("/api/v1/groups/{$group->id}")->assertNoContent();
    }

    public function test_faculty_and_department_delete_after_the_order_is_gone(): void
    {
        $admin = $this->userWithRole('admin');
        $faculty = Faculty::factory()->create();
        $department = Department::factory()->create(['faculty_id' => $faculty->id]);
        $order = Order::factory()->create([
            'faculty_id' => $faculty->id,
            'department_id' => $department->id,
        ]);

        $this->actingAs($admin)->deleteJson("/api/v1/orders/{$order->id}")->assertNoContent();
        $this->actingAs($admin)->deleteJson("/api/v1/departments/{$department->id}")->assertNoContent();
        $this->actingAs($admin)->deleteJson("/api/v1/faculties/{$faculty->id}")->assertNoContent();
    }
}
