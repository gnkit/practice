<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Models\Assignment;
use App\Models\Diary;
use App\Models\Order;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/**
 * Rector/vice-rector see everything through the module `view_all` flags but
 * are read-only by default (F-01/128): no assignment/diary writes and no
 * `orders.manage`.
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

    public function test_rector_and_vice_rector_cannot_edit_diaries_or_assignments(): void
    {
        $student = $this->userWithRole('student');
        $tutor = $this->userWithRole('teacher');
        $assignment = Assignment::factory()->create([
            'student_id' => $student->id,
            'tutor_id' => $tutor->id,
        ]);
        $diary = Diary::factory()->create(['assignment_id' => $assignment->id]);

        foreach (['rector', 'vice_rector'] as $role) {
            $user = $this->userWithRole($role);

            $this->actingAs($user)
                ->patchJson("/api/v1/diaries/{$diary->id}", [
                    'starts_on' => '2026-01-05',
                    'ends_on' => '2026-01-11',
                ])
                ->assertForbidden();

            $this->actingAs($user)
                ->patchJson("/api/v1/assignments/{$assignment->id}", [
                    'tutor_id' => $tutor->id,
                ])
                ->assertForbidden();
        }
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
