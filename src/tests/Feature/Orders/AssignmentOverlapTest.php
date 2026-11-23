<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Models\Institution;
use App\Models\Order;
use App\Models\PracticeType;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class AssignmentOverlapTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    private Order $order;

    private PracticeType $practiceType;

    private User $student;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->order = Order::factory()->create();
        $this->practiceType = PracticeType::factory()->create();
        $this->student = $this->userWithRole('student');
        $this->institution = Institution::factory()->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'order_id' => $this->order->id,
            'student_id' => $this->student->id,
            'practice_type_id' => $this->practiceType->id,
            'course' => 2,
            'language' => 'ru',
            'starts_on' => '2026-09-01',
            'ends_on' => '2026-09-30',
            'place_name' => 'Место практики',
            'institution_id' => $this->institution->id,
        ], $overrides);
    }

    public function test_exact_duplicate_is_blocked(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)->postJson('/api/v1/assignments', $this->payload())->assertCreated();

        $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertStatus(422)
            ->assertJsonPath('code', 'duplicate_assignment');
    }

    public function test_overlap_in_the_same_institution_is_blocked(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)->postJson('/api/v1/assignments', $this->payload())->assertCreated();

        $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload([
                'starts_on' => '2026-09-15',
                'ends_on' => '2026-10-15',
            ]))
            ->assertStatus(422)
            ->assertJsonPath('code', 'assignment_overlap');
    }

    public function test_overlap_in_another_institution_requires_confirmation(): void
    {
        $admin = $this->userWithRole('admin');
        $other = Institution::factory()->create();

        $this->actingAs($admin)->postJson('/api/v1/assignments', $this->payload())->assertCreated();

        $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload([
                'institution_id' => $other->id,
                'place_name' => 'Другая организация',
            ]))
            ->assertStatus(422)
            ->assertJsonPath('code', 'overlap_warning');

        $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload([
                'institution_id' => $other->id,
                'place_name' => 'Другая организация',
                'confirm_overlap' => true,
            ]))
            ->assertCreated();
    }

    public function test_cancelled_assignment_does_not_block(): void
    {
        $admin = $this->userWithRole('admin');

        $id = $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($admin)->deleteJson("/api/v1/assignments/{$id}")->assertOk();

        $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated();
    }

    public function test_non_overlapping_dates_are_allowed(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)->postJson('/api/v1/assignments', $this->payload())->assertCreated();

        $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload([
                'starts_on' => '2026-10-01',
                'ends_on' => '2026-10-31',
            ]))
            ->assertCreated();
    }

    public function test_conflict_payload_lists_the_existing_assignment(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)->postJson('/api/v1/assignments', $this->payload())->assertCreated();

        $response = $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertStatus(422);

        $this->assertNotEmpty($response->json('conflicts'));
        $this->assertSame('2026-09-01', $response->json('conflicts.0.starts_on'));
    }
}
