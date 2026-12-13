<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Models\Group;
use App\Models\Institution;
use App\Models\Order;
use App\Models\OrderSection;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/**
 * The group card flow the SPA performs: load the roster of a group, create the
 * group table, bulk-add every student with a shared place/supervisor, then fix
 * a single row.
 */
class OrderGroupCardTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_group_roster_lists_only_active_students_of_that_group(): void
    {
        $admin = $this->userWithRole('admin');
        $group = Group::factory()->create();
        $otherGroup = Group::factory()->create();

        $first = User::factory()->create(['group_id' => $group->id, 'status' => 'active']);
        $second = User::factory()->create(['group_id' => $group->id, 'status' => 'active']);
        $blocked = User::factory()->create(['group_id' => $group->id, 'status' => 'blocked']);
        $foreign = User::factory()->create(['group_id' => $otherGroup->id, 'status' => 'active']);

        foreach ([$first, $second, $blocked, $foreign] as $student) {
            $student->assignRole('student');
        }

        $response = $this->actingAs($admin)
            ->getJson("/api/v1/users?filter[group_id]={$group->id}&filter[role]=student&filter[status]=active&per_page=100")
            ->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();

        $this->assertContains($first->id, $ids);
        $this->assertContains($second->id, $ids);
        $this->assertNotContains($blocked->id, $ids);
        $this->assertNotContains($foreign->id, $ids);
    }

    public function test_card_adds_the_whole_group_and_one_row_can_be_corrected(): void
    {
        $admin = $this->userWithRole('admin');
        $order = Order::factory()->create();
        $section = OrderSection::factory()->create([
            'order_id' => $order->id,
            'starts_on' => '2026-01-19',
            'ends_on' => '2026-05-01',
        ]);

        $group = Group::factory()->create();
        $students = User::factory()->count(12)->create(['group_id' => $group->id, 'status' => 'active']);
        $students->each(fn (User $student) => $student->assignRole('student'));

        $institution = Institution::factory()->create(['name' => 'Тараз қаласы, № 5 мектеп-гимназиясы']);
        $secondInstitution = Institution::factory()->create(['name' => 'Тараз қаласы, № 47 мектеп-гимназиясы']);
        $teacher = $this->userWithRole('teacher');

        // The SPA reads the roster first, then sends the ids in one bulk call.
        $roster = $this->actingAs($admin)
            ->getJson("/api/v1/users?filter[group_id]={$group->id}&filter[role]=student&filter[status]=active&per_page=100")
            ->assertOk()
            ->json('data');

        $this->assertCount(12, $roster);

        $groupId = $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sections/{$section->id}/groups", [
                'group_id' => $group->id,
                'group_label' => '6B01405-25/1 мемлекеттік грант негізінде қазақ тобы',
            ])
            ->assertCreated()
            ->json('data.id');

        $rows = $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/groups/{$groupId}/students/bulk", [
                'student_ids' => collect($roster)->pluck('id')->all(),
                'institution_id' => $institution->id,
                'place_label' => $institution->name,
                'tutor_id' => $teacher->id,
                'supervisor_label' => "Шарипова Г.К.\nКандидат наук, Доцент",
            ])
            ->assertCreated()
            ->assertJsonCount(12, 'data')
            ->json('data');

        $this->assertSame(range(1, 12), collect($rows)->pluck('row_no')->all());
        $this->assertSame($institution->name, $rows[0]['place_label']);
        $this->assertSame($teacher->id, $rows[0]['tutor_id']);

        // One student differs from the rest: the row is corrected by id.
        $this->actingAs($admin)
            ->patchJson("/api/v1/orders/{$order->id}/groups/{$groupId}/students/{$rows[0]['id']}", [
                'institution_id' => $secondInstitution->id,
                'place_label' => $secondInstitution->name,
                'supervisor_label' => "Ордабаева Р.Б.\nКандидат наук, доцент",
            ])
            ->assertOk()
            ->assertJsonPath('data.place_label', $secondInstitution->name);

        $this->actingAs($admin)
            ->getJson("/api/v1/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.students_count', 12)
            ->assertJsonPath('data.sections.0.groups.0.students.0.place_label', $secondInstitution->name)
            ->assertJsonPath('data.sections.0.groups.0.students.1.place_label', $institution->name);
    }
}
