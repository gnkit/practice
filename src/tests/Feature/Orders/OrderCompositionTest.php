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

    public function test_group_and_students_are_created_in_one_request(): void
    {
        $admin = $this->userWithRole('admin');
        $order = Order::factory()->create();
        $section = OrderSection::factory()->create([
            'order_id' => $order->id,
            'starts_on' => '2026-01-19',
            'ends_on' => '2026-05-01',
        ]);
        $group = Group::factory()->create();
        $students = User::factory()->count(3)->create();
        $students->each(fn (User $student) => $student->assignRole('student'));

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => $group->id,
                'group_label' => '6В01405-25/1 тестовая группа',
                'student_ids' => $students->pluck('id')->all(),
                'place_label' => 'Тараз қаласы, № 5 мектеп-гимназиясы',
                'supervisor_label' => 'Кудебаева З.Н., п.ғ.к., доцент',
            ])
            ->assertCreated()
            ->assertJsonCount(3, 'data.students')
            ->assertJsonPath('data.students.0.row_no', 1)
            ->assertJsonPath('data.students.2.row_no', 3)
            ->assertJsonPath('data.students.0.student_name', $students[0]->full_name)
            ->assertJsonStructure(['meta' => ['warnings']]);

        $this->assertDatabaseCount('order_group_students', 3);
    }

    public function test_invalid_student_rolls_back_the_group(): void
    {
        $admin = $this->userWithRole('admin');
        $order = Order::factory()->create();
        $section = OrderSection::factory()->create([
            'order_id' => $order->id,
            'starts_on' => '2026-01-19',
            'ends_on' => '2026-05-01',
        ]);
        $group = Group::factory()->create();
        $blocked = User::factory()->create(['status' => 'blocked']);
        $blocked->assignRole('student');

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => $group->id,
                'student_ids' => [$blocked->id],
                'place_label' => 'Место',
                'supervisor_label' => 'Руководитель',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('student_ids');

        $this->assertDatabaseCount('order_groups', 0);
        $this->assertDatabaseCount('order_group_students', 0);
    }

    public function test_row_numbers_are_renumbered_after_a_middle_row_is_deleted(): void
    {
        $admin = $this->userWithRole('admin');
        $order = Order::factory()->create();
        $section = OrderSection::factory()->create([
            'order_id' => $order->id,
            'starts_on' => '2026-01-19',
            'ends_on' => '2026-05-01',
        ]);
        $group = Group::factory()->create();
        $students = User::factory()->count(3)->create();
        $students->each(fn (User $student) => $student->assignRole('student'));

        $groupId = $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => $group->id,
                'student_ids' => $students->pluck('id')->all(),
                'place_label' => 'Место',
                'supervisor_label' => 'Руководитель',
            ])
            ->assertCreated()
            ->json('data.id');

        $rows = $this->actingAs($admin)
            ->getJson("/api/v1/orders/{$order->id}")
            ->assertOk()
            ->json('data.sections.0.groups.0.students');

        $this->actingAs($admin)
            ->deleteJson("/api/v1/orders/{$order->id}/groups/{$groupId}/students/{$rows[1]['id']}")
            ->assertNoContent();

        $this->assertSame(
            [1, 2],
            array_column(
                $this->actingAs($admin)
                    ->getJson("/api/v1/orders/{$order->id}")
                    ->assertOk()
                    ->json('data.sections.0.groups.0.students'),
                'row_no',
            ),
        );
    }

    public function test_section_update_returns_groups_with_their_students(): void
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

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => $group->id,
                'student_ids' => [$student->id],
                'place_label' => 'Место',
                'supervisor_label' => 'Руководитель',
            ])
            ->assertCreated();

        $this->actingAs($admin)
            ->patchJson("/api/v1/orders/{$order->id}/sections/{$section->id}", [
                'body' => 'Обновлённый текст',
            ])
            ->assertOk()
            ->assertJsonPath('data.groups.0.students.0.student_name', $student->full_name);
    }

    public function test_two_sections_may_have_no_number(): void
    {
        $admin = $this->userWithRole('admin');
        $order = Order::factory()->create();

        foreach (['Первый текст', 'Второй текст'] as $body) {
            $this->actingAs($admin)
                ->postJson("/api/v1/orders/{$order->id}/sections", [
                    'number_label' => null,
                    'body' => $body,
                ])
                ->assertCreated()
                ->assertJsonPath('data.number_label', null);
        }

        $this->assertDatabaseCount('order_sections', 2);
    }

    public function test_a_group_cannot_be_added_to_a_section_without_dates(): void
    {
        $admin = $this->userWithRole('admin');
        $order = Order::factory()->create();
        // Text-only section: valid on its own, but a group requires dates.
        $section = OrderSection::factory()->create([
            'order_id' => $order->id,
            'body' => 'Контроль исполнения возлагается на декана.',
            'starts_on' => null,
            'ends_on' => null,
        ]);
        $group = Group::factory()->create();
        $student = $this->userWithRole('student');

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => $group->id,
                'student_ids' => [$student->id],
                'place_label' => 'Место',
                'supervisor_label' => 'Руководитель',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('starts_on');

        $this->assertDatabaseCount('order_groups', 0);
        $this->assertDatabaseCount('order_group_students', 0);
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
