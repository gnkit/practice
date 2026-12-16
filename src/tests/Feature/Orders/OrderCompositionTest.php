<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Enums\OrderStatus;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Order;
use App\Models\OrderGroup;
use App\Models\OrderGroupStudent;
use App\Models\OrderSection;
use App\Models\User;
use App\Services\Orders\OrderCompositionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\ApprovesOrders;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class OrderCompositionTest extends TestCase
{
    use ApprovesOrders;
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    /**
     * @param  list<int>  $studentIds
     * @return array<string, mixed>
     */
    private function block(array $studentIds, Institution $institution, User $teacher): array
    {
        return [
            'student_ids' => $studentIds,
            'institution_id' => $institution->id,
            'place_label' => 'Тараз қаласы, № 5 мектеп-гимназиясы',
            'tutor_id' => $teacher->id,
            'supervisor_label' => 'Кудебаева З.Н., п.ғ.к., доцент',
        ];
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
        $teacher = $this->userWithRole('teacher');

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => $group->id,
                'group_label' => '6В01405-25/1 тестовая группа',
                'blocks' => [$this->block($students->pluck('id')->all(), $institution, $teacher)],
            ])
            ->assertCreated()
            ->assertJsonPath('data.group_id', $group->id)
            ->assertJsonPath('data.students.0.row_no', 1)
            ->assertJsonPath('data.students.0.institution_id', $institution->id)
            ->assertJsonPath('data.students.0.tutor_id', $teacher->id);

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
        $institution = Institution::factory()->create();
        $teacher = $this->userWithRole('teacher');

        $groupId = $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => $group->id,
                'blocks' => [$this->block([$student->id], $institution, $teacher)],
            ])
            ->assertCreated()
            ->json('data.id');

        // The student already entered the group through the block above;
        // adding the same student again must be rejected.
        $payload = $this->block([$student->id], $institution, $teacher);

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
        $institution = Institution::factory()->create();
        $teacher = $this->userWithRole('teacher');

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => $group->id,
                'group_label' => '6В01405-25/1 тестовая группа',
                'blocks' => [$this->block($students->pluck('id')->all(), $institution, $teacher)],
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
        $institution = Institution::factory()->create();
        $teacher = $this->userWithRole('teacher');

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => $group->id,
                'blocks' => [$this->block([$blocked->id], $institution, $teacher)],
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
        $institution = Institution::factory()->create();
        $teacher = $this->userWithRole('teacher');

        $groupId = $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => $group->id,
                'blocks' => [$this->block($students->pluck('id')->all(), $institution, $teacher)],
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
        $institution = Institution::factory()->create();
        $teacher = $this->userWithRole('teacher');

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => $group->id,
                'blocks' => [$this->block([$student->id], $institution, $teacher)],
            ])
            ->assertCreated();

        $this->actingAs($admin)
            ->patchJson("/api/v1/orders/{$order->id}/sections/{$section->id}", [
                'body' => 'Обновлённый текст',
            ])
            ->assertOk()
            ->assertJsonPath('data.groups.0.students.0.student_name', $student->full_name);
    }

    public function test_partial_section_patch_cannot_invert_stored_dates(): void
    {
        $admin = $this->userWithRole('admin');
        $order = Order::factory()->create();
        $section = OrderSection::factory()->create([
            'order_id' => $order->id,
            'starts_on' => '2026-01-10',
            'ends_on' => '2026-01-20',
        ]);

        $this->actingAs($admin)
            ->patchJson("/api/v1/orders/{$order->id}/sections/{$section->id}", [
                'starts_on' => '2026-01-21',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('starts_on');

        $this->actingAs($admin)
            ->patchJson("/api/v1/orders/{$order->id}/sections/{$section->id}", [
                'ends_on' => '2026-01-09',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ends_on');

        $section->refresh();
        $this->assertSame('2026-01-10', $section->starts_on?->toDateString());
        $this->assertSame('2026-01-20', $section->ends_on?->toDateString());
    }

    public function test_section_service_rejects_inverted_dates(): void
    {
        $admin = $this->userWithRole('admin');
        $order = Order::factory()->create();
        $section = OrderSection::factory()->create([
            'order_id' => $order->id,
            'starts_on' => '2026-01-10',
            'ends_on' => '2026-01-20',
        ]);

        $this->expectException(ValidationException::class);

        app(OrderCompositionService::class)->updateSection($order, $section, [
            'starts_on' => '2026-01-25',
        ], $admin);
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
        $institution = Institution::factory()->create();
        $teacher = $this->userWithRole('teacher');

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => $group->id,
                'blocks' => [$this->block([$student->id], $institution, $teacher)],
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
        $institution = Institution::factory()->create();
        $teacher = $this->userWithRole('teacher');

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => $group->id,
                'blocks' => [$this->block([$student->id], $institution, $teacher)],
            ])
            ->assertCreated();

        $this->readyToSign($order, $admin);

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

    public function test_two_blocks_distribute_students_to_different_places_and_tutors(): void
    {
        $admin = $this->userWithRole('admin');
        $order = Order::factory()->create();
        $section = OrderSection::factory()->create([
            'order_id' => $order->id,
            'starts_on' => '2026-01-19',
            'ends_on' => '2026-05-01',
        ]);
        $group = Group::factory()->create();
        $students = User::factory()->count(4)->create();
        $students->each(fn (User $student) => $student->assignRole('student'));
        $institutionA = Institution::factory()->create();
        $institutionB = Institution::factory()->create();
        $teacherA = $this->userWithRole('teacher');
        $teacherB = $this->userWithRole('teacher');

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => $group->id,
                'blocks' => [
                    $this->block([$students[0]->id, $students[1]->id], $institutionA, $teacherA),
                    $this->block([$students[2]->id, $students[3]->id], $institutionB, $teacherB),
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.students.0.institution_id', $institutionA->id)
            ->assertJsonPath('data.students.0.tutor_id', $teacherA->id)
            ->assertJsonPath('data.students.2.institution_id', $institutionB->id)
            ->assertJsonPath('data.students.2.tutor_id', $teacherB->id)
            ->assertJsonPath('data.students.3.row_no', 4);
    }

    public function test_overlapping_blocks_are_rejected_and_nothing_is_persisted(): void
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
        $institution = Institution::factory()->create();
        $teacher = $this->userWithRole('teacher');

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => $group->id,
                'blocks' => [
                    $this->block([$student->id], $institution, $teacher),
                    $this->block([$student->id], $institution, $teacher),
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('blocks.0.student_ids.0');

        $this->assertDatabaseCount('order_groups', 0);
        $this->assertDatabaseCount('order_group_students', 0);
    }

    public function test_bulk_add_without_place_or_tutor_is_rejected(): void
    {
        $admin = $this->userWithRole('admin');
        $order = Order::factory()->create();
        $section = OrderSection::factory()->create([
            'order_id' => $order->id,
            'starts_on' => '2026-01-19',
            'ends_on' => '2026-05-01',
        ]);
        $group = Group::factory()->create();
        $first = $this->userWithRole('student');
        $second = $this->userWithRole('student');
        $institution = Institution::factory()->create();
        $teacher = $this->userWithRole('teacher');

        $groupId = $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => $group->id,
                'blocks' => [$this->block([$first->id], $institution, $teacher)],
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/groups/{$groupId}/students/bulk", [
                'student_ids' => [$second->id],
                'place_label' => 'Место',
                'supervisor_label' => 'Руководитель',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['institution_id', 'tutor_id']);

        $this->assertDatabaseCount('order_group_students', 1);
    }

    public function test_row_update_cannot_null_out_place_or_tutor(): void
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
        $institution = Institution::factory()->create();
        $teacher = $this->userWithRole('teacher');

        $created = $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => $group->id,
                'blocks' => [$this->block([$student->id], $institution, $teacher)],
            ])
            ->assertCreated()
            ->json('data');

        $rowId = $created['students'][0]['id'];

        $this->actingAs($admin)
            ->patchJson("/api/v1/orders/{$order->id}/groups/{$created['id']}/students/{$rowId}", [
                'institution_id' => null,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('institution_id');

        $this->actingAs($admin)
            ->patchJson("/api/v1/orders/{$order->id}/groups/{$created['id']}/students/{$rowId}", [
                'tutor_id' => null,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('tutor_id');
    }

    public function test_a_student_cannot_be_added_to_two_groups_of_the_same_order(): void
    {
        $admin = $this->userWithRole('admin');
        $order = Order::factory()->create();
        $section = OrderSection::factory()->create([
            'order_id' => $order->id,
            'starts_on' => '2026-01-19',
            'ends_on' => '2026-05-01',
        ]);
        $firstGroup = Group::factory()->create();
        $secondGroup = Group::factory()->create();
        $student = $this->userWithRole('student');
        $institution = Institution::factory()->create();
        $teacher = $this->userWithRole('teacher');
        $block = $this->block([$student->id], $institution, $teacher);

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => $firstGroup->id,
                'blocks' => [$block],
            ])
            ->assertCreated();

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => $secondGroup->id,
                'blocks' => [$block],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('blocks');

        $this->assertDatabaseCount('order_groups', 1);
        $this->assertDatabaseCount('order_group_students', 1);
    }

    public function test_a_student_cannot_be_added_to_another_section_of_the_same_order(): void
    {
        $admin = $this->userWithRole('admin');
        $order = Order::factory()->create();
        $student = $this->userWithRole('student');
        $institution = Institution::factory()->create();
        $teacher = $this->userWithRole('teacher');
        $block = $this->block([$student->id], $institution, $teacher);

        foreach (range(1, 2) as $index) {
            $section = OrderSection::factory()->create([
                'order_id' => $order->id,
                'sort_order' => $index,
                'number_label' => (string) $index,
                'starts_on' => '2026-01-19',
                'ends_on' => '2026-05-01',
            ]);

            $response = $this->actingAs($admin)
                ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                    'group_id' => Group::factory()->create()->id,
                    'blocks' => [$block],
                ]);

            if ($index === 1) {
                $response->assertCreated();
            } else {
                $response->assertStatus(422)->assertJsonValidationErrors('blocks');
            }
        }

        $this->assertDatabaseCount('order_group_students', 1);
    }

    public function test_students_can_be_appended_to_an_existing_group(): void
    {
        $admin = $this->userWithRole('admin');
        $order = Order::factory()->create();
        $section = OrderSection::factory()->create([
            'order_id' => $order->id,
            'starts_on' => '2026-01-19',
            'ends_on' => '2026-05-01',
        ]);
        $first = $this->userWithRole('student');
        $second = $this->userWithRole('student');
        $institution = Institution::factory()->create();
        $teacher = $this->userWithRole('teacher');

        $group = $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => Group::factory()->create()->id,
                'blocks' => [$this->block([$first->id], $institution, $teacher)],
            ])
            ->assertCreated()
            ->json('data');

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/groups/{$group['id']}/students/bulk", [
                'blocks' => [$this->block([$second->id], $institution, $teacher)],
            ])
            ->assertCreated()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.student_id', $second->id)
            ->assertJsonPath('data.0.row_no', 2);

        $this->assertDatabaseCount('order_group_students', 2);
    }

    public function test_appending_blocks_is_atomic_when_one_block_is_invalid(): void
    {
        $admin = $this->userWithRole('admin');
        $order = Order::factory()->create();
        $section = OrderSection::factory()->create([
            'order_id' => $order->id,
            'starts_on' => '2026-01-19',
            'ends_on' => '2026-05-01',
        ]);
        $first = $this->userWithRole('student');
        $second = $this->userWithRole('student');
        $blocked = User::factory()->create(['status' => 'blocked']);
        $blocked->assignRole('student');
        $institution = Institution::factory()->create();
        $teacher = $this->userWithRole('teacher');

        $group = $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => Group::factory()->create()->id,
                'blocks' => [$this->block([$first->id], $institution, $teacher)],
            ])
            ->assertCreated()
            ->json('data');

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/groups/{$group['id']}/students/bulk", [
                'blocks' => [
                    $this->block([$second->id], $institution, $teacher),
                    $this->block([$blocked->id], $institution, $teacher),
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('student_ids');

        $this->assertDatabaseCount('order_group_students', 1);
        $this->assertDatabaseMissing('order_group_students', ['student_id' => $second->id]);
    }

    public function test_bulk_add_rejects_a_student_already_in_another_group(): void
    {
        $admin = $this->userWithRole('admin');
        $order = Order::factory()->create();
        $section = OrderSection::factory()->create([
            'order_id' => $order->id,
            'starts_on' => '2026-01-19',
            'ends_on' => '2026-05-01',
        ]);
        $duplicate = $this->userWithRole('student');
        $other = $this->userWithRole('student');
        $institution = Institution::factory()->create();
        $teacher = $this->userWithRole('teacher');

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => Group::factory()->create()->id,
                'blocks' => [$this->block([$duplicate->id], $institution, $teacher)],
            ])
            ->assertCreated();

        $secondGroupId = $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => Group::factory()->create()->id,
                'blocks' => [$this->block([$other->id], $institution, $teacher)],
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/groups/{$secondGroupId}/students/bulk", [
                'student_ids' => [$duplicate->id],
                'institution_id' => $institution->id,
                'place_label' => 'Место',
                'tutor_id' => $teacher->id,
                'supervisor_label' => 'Руководитель',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('student_ids');

        $this->assertDatabaseCount('order_group_students', 2);
    }

    public function test_signing_rejects_a_student_listed_twice_in_the_order(): void
    {
        $admin = $this->userWithRole('admin');
        $order = Order::factory()->create([
            'title' => 'Заголовок',
            'preamble' => 'БҰЙЫРАМЫН:',
            'signatory_label' => 'Ректор',
        ]);
        $student = $this->userWithRole('student');
        $institution = Institution::factory()->create();
        $teacher = $this->userWithRole('teacher');

        foreach (range(1, 2) as $index) {
            $section = OrderSection::factory()->create([
                'order_id' => $order->id,
                'sort_order' => $index,
                'number_label' => (string) $index,
                'starts_on' => '2026-01-19',
                'ends_on' => '2026-05-01',
            ]);
            $group = OrderGroup::factory()->create(['order_section_id' => $section->id]);
            OrderGroupStudent::factory()->create([
                'order_group_id' => $group->id,
                'student_id' => $student->id,
                'institution_id' => $institution->id,
                'tutor_id' => $teacher->id,
            ]);
        }

        $this->readyToSign($order, $admin);

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sign", [
                'number' => '584',
                'registered_at' => '2025-12-19',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('students');

        $this->assertSame(OrderStatus::Approved, $order->fresh()->status);
    }

    public function test_an_overlap_with_another_signed_order_is_only_a_warning(): void
    {
        $admin = $this->userWithRole('admin');
        $student = $this->userWithRole('student');
        $institution = Institution::factory()->create();
        $teacher = $this->userWithRole('teacher');

        // The other order is signed and overlaps the period.
        $signed = Order::factory()->create(['status' => OrderStatus::Signed]);
        $signedSection = OrderSection::factory()->create([
            'order_id' => $signed->id,
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-02-01',
        ]);
        $signedGroup = OrderGroup::factory()->create([
            'order_section_id' => $signedSection->id,
        ]);
        OrderGroupStudent::factory()->create([
            'order_group_id' => $signedGroup->id,
            'student_id' => $student->id,
            'institution_id' => $institution->id,
            'tutor_id' => $teacher->id,
        ]);

        // The draft may still add the student; the overlap is a warning.
        $order = Order::factory()->create();
        $section = OrderSection::factory()->create([
            'order_id' => $order->id,
            'starts_on' => '2026-01-19',
            'ends_on' => '2026-05-01',
        ]);

        $response = $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => Group::factory()->create()->id,
                'blocks' => [$this->block([$student->id], $institution, $teacher)],
            ])
            ->assertCreated();

        $codes = array_column($response->json('meta.warnings'), 'code');
        $this->assertContains('student_busy', $codes);
    }

    public function test_signing_is_rejected_when_the_tutor_was_deactivated(): void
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
        $institution = Institution::factory()->create();
        $teacher = $this->userWithRole('teacher');

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => $group->id,
                'blocks' => [$this->block([$student->id], $institution, $teacher)],
            ])
            ->assertCreated();

        $teacher->forceFill(['status' => 'blocked'])->save();
        $this->readyToSign($order, $admin);

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sign", [
                'number' => '583',
                'registered_at' => '2025-12-19',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('tutor_id');

        $this->assertSame(OrderStatus::Approved, $order->fresh()->status);
    }
}
