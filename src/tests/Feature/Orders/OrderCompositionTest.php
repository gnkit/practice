<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Enums\OrderStatus;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Order;
use App\Models\OrderSection;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class OrderCompositionTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_admin_adds_a_group_and_students_to_a_section(): void
    {
        $admin = $this->userWithRole('admin');
        $order = Order::factory()->create();
        $section = OrderSection::factory()->create([
            'order_id' => $order->id,
            'starts_on' => '2026-01-19',
            'ends_on' => '2026-05-01',
        ]);
        $group = Group::factory()->create();
        $students = User::factory()->count(2)->create();
        $students->each(fn (User $student) => $student->assignRole('student'));
        $institution = Institution::factory()->create();

        $groupId = $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => $group->id,
                'group_label' => '6В01405-25/1 тестовая группа',
            ])
            ->assertCreated()
            ->assertJsonPath('data.group_id', $group->id)
            ->json('data.id');

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/groups/{$groupId}/students/bulk", [
                'student_ids' => $students->pluck('id')->all(),
                'institution_id' => $institution->id,
                'place_label' => 'Тараз қаласы, № 5 мектеп-гимназиясы',
                'supervisor_label' => 'Кудебаева З.Н., п.ғ.к., доцент',
            ])
            ->assertCreated()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.row_no', 1);

        $this->assertDatabaseCount('order_group_students', 2);

        $this->actingAs($admin)
            ->getJson("/api/v1/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.students_count', 2)
            ->assertJsonPath('data.sections.0.groups.0.students.0.place_label', 'Тараз қаласы, № 5 мектеп-гимназиясы');
    }

    public function test_a_duplicate_student_in_a_group_is_rejected(): void
    {
        $admin = $this->userWithRole('admin');
        $order = Order::factory()->create();
        $section = OrderSection::factory()->create([
            'order_id' => $order->id,
            'starts_on' => '2026-01-19',
            'ends_on' => '2026-05-01',
        ]);
        $group = Group::factory()->create();
        $student = $this->userWithRole('student');

        $groupId = $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => $group->id,
            ])
            ->assertCreated()
            ->json('data.id');

        $payload = [
            'student_ids' => [$student->id],
            'place_label' => 'Место',
            'supervisor_label' => 'Руководитель',
        ];

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/groups/{$groupId}/students/bulk", $payload)
            ->assertCreated();

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/groups/{$groupId}/students/bulk", $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('student_ids');
    }

    public function test_signed_order_rejects_composition_writes(): void
    {
        $admin = $this->userWithRole('admin');
        $order = Order::factory()->create(['status' => OrderStatus::Signed]);
        $section = OrderSection::factory()->create(['order_id' => $order->id]);

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections", [
                'number_label' => '1.1',
                'body' => 'Текст',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('order_sections', 1);
        $this->assertDatabaseHas('order_sections', ['id' => $section->id]);
    }

    public function test_signing_requires_number_and_date(): void
    {
        $admin = $this->userWithRole('admin');
        $order = Order::factory()->create();
        $section = OrderSection::factory()->create([
            'order_id' => $order->id,
            'starts_on' => '2026-01-19',
            'ends_on' => '2026-05-01',
        ]);
        $group = Group::factory()->create();
        $student = $this->userWithRole('student');

        $groupId = $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", ['group_id' => $group->id])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/groups/{$groupId}/students/bulk", [
                'student_ids' => [$student->id],
                'place_label' => 'Место',
                'supervisor_label' => 'Руководитель',
            ])
            ->assertCreated();

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sign", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['number', 'registered_at']);

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sign", [
                'number' => '582',
                'registered_at' => '2025-12-19',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'signed')
            ->assertJsonPath('data.number', '582');
    }
}
