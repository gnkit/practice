<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Models\Assignment;
use App\Models\Order;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_admin_creates_an_order(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/orders', ['number' => '123-П'])
            ->assertCreated()
            ->assertJsonPath('data.number', '123-П')
            ->assertJsonPath('data.has_document', false)
            ->assertJsonPath('data.assignments_count', 0);
    }

    public function test_admin_creates_an_order_with_periods(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/orders', [
                'number' => '123-П',
                'periods' => [
                    ['starts_on' => '2026-01-19', 'ends_on' => '2026-05-01'],
                    ['starts_on' => '2026-02-02', 'ends_on' => '2026-05-15'],
                ],
            ])
            ->assertCreated()
            ->assertJsonCount(2, 'data.periods')
            ->assertJsonPath('data.periods.0.starts_on', '2026-01-19')
            ->assertJsonPath('data.periods.1.ends_on', '2026-05-15');

        $this->assertDatabaseCount('order_periods', 2);
    }

    public function test_order_periods_are_optional(): void
    {
        $order = Order::factory()->create();

        $this->actingAs($this->userWithRole('admin'))
            ->getJson("/api/v1/orders/{$order->id}")
            ->assertOk()
            ->assertJsonCount(0, 'data.periods');
    }

    public function test_period_end_must_not_be_before_start(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/orders', [
                'number' => '123-П',
                'periods' => [
                    ['starts_on' => '2026-05-01', 'ends_on' => '2026-01-19'],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('periods.0');
    }

    public function test_update_replaces_the_period_list(): void
    {
        $admin = $this->userWithRole('admin');

        $id = $this->actingAs($admin)
            ->postJson('/api/v1/orders', [
                'number' => '123-П',
                'periods' => [
                    ['starts_on' => '2026-01-19', 'ends_on' => '2026-05-01'],
                    ['starts_on' => '2026-02-02', 'ends_on' => '2026-05-15'],
                ],
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($admin)
            ->patchJson("/api/v1/orders/{$id}", [
                'periods' => [
                    ['starts_on' => '2026-03-01', 'ends_on' => '2026-06-01'],
                ],
            ])
            ->assertOk()
            ->assertJsonCount(1, 'data.periods')
            ->assertJsonPath('data.periods.0.starts_on', '2026-03-01');

        $this->assertDatabaseCount('order_periods', 1);
    }

    public function test_deleting_an_order_soft_deletes_it_and_keeps_periods(): void
    {
        $admin = $this->userWithRole('admin');

        $id = $this->actingAs($admin)
            ->postJson('/api/v1/orders', [
                'number' => '123-П',
                'periods' => [
                    ['starts_on' => '2026-01-19', 'ends_on' => '2026-05-01'],
                ],
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($admin)
            ->deleteJson("/api/v1/orders/{$id}")
            ->assertNoContent();

        $this->assertSoftDeleted('orders', ['id' => $id]);
        $this->assertDatabaseCount('order_periods', 1);
    }

    public function test_number_is_required_and_unique(): void
    {
        Order::factory()->create(['number' => '123-П']);
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->postJson('/api/v1/orders', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('number');

        $this->actingAs($admin)
            ->postJson('/api/v1/orders', ['number' => '123-П'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('number');
    }

    public function test_order_with_assignments_cannot_be_deleted(): void
    {
        $order = Order::factory()->create();
        Assignment::factory()->create(['order_id' => $order->id]);

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/orders/{$order->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'reference_in_use');
    }

    public function test_per_page_is_capped(): void
    {
        Order::factory()->count(3)->create();

        $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/orders?per_page=1000')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 100);
    }

    public function test_admin_uploads_and_downloads_the_order_document(): void
    {
        Storage::fake('local');

        $order = Order::factory()->create();
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->post("/api/v1/orders/{$order->id}/document", [
                'file' => UploadedFile::fake()->create('prikaz.pdf', 20, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.has_document', true);

        $order->refresh();
        $this->assertNotNull($order->document_path);
        Storage::disk('local')->assertExists($order->document_path);

        $this->actingAs($admin)
            ->get("/api/v1/orders/{$order->id}/document")
            ->assertOk();
    }

    public function test_uploading_a_new_document_replaces_the_old_one(): void
    {
        Storage::fake('local');

        $order = Order::factory()->create();
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->post("/api/v1/orders/{$order->id}/document", [
                'file' => UploadedFile::fake()->create('first.pdf', 20, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $oldPath = $order->refresh()->document_path;
        Storage::disk('local')->assertExists($oldPath);

        $this->actingAs($admin)
            ->post("/api/v1/orders/{$order->id}/document", [
                'file' => UploadedFile::fake()->create('second.pdf', 20, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $newPath = $order->refresh()->document_path;

        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($newPath);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'document_path' => $newPath]);
    }

    public function test_document_rejects_wrong_extension(): void
    {
        Storage::fake('local');

        $order = Order::factory()->create();

        $this->actingAs($this->userWithRole('admin'))
            ->post("/api/v1/orders/{$order->id}/document", [
                'file' => UploadedFile::fake()->create('virus.exe', 5),
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);
    }

    public function test_umo_can_create_orders_but_dean_cannot(): void
    {
        $this->actingAs($this->userWithRole('umo'))
            ->postJson('/api/v1/orders', ['number' => 'U-1'])
            ->assertCreated();

        $this->actingAs($this->userWithRole('dean'))
            ->postJson('/api/v1/orders', ['number' => 'D-1'])
            ->assertForbidden();
    }
}
