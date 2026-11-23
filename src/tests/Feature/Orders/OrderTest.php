<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Models\Assignment;
use App\Models\Faculty;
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
        $faculty = Faculty::factory()->create();

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/orders', [
                'number' => '123-П',
                'order_date' => '2026-09-01',
                'faculty_id' => $faculty->id,
                'default_starts_on' => '2026-09-10',
                'default_ends_on' => '2026-12-20',
            ])
            ->assertCreated()
            ->assertJsonPath('data.number', '123-П')
            ->assertJsonPath('data.faculty.id', $faculty->id)
            ->assertJsonPath('data.has_document', false);
    }

    public function test_number_must_be_unique(): void
    {
        Order::factory()->create(['number' => '123-П']);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/orders', ['number' => '123-П', 'order_date' => '2026-09-01'])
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
        $payload = ['number' => 'U-1', 'order_date' => '2026-09-01'];

        $this->actingAs($this->userWithRole('umo'))
            ->postJson('/api/v1/orders', $payload)
            ->assertCreated();

        $this->actingAs($this->userWithRole('dean'))
            ->postJson('/api/v1/orders', ['number' => 'D-1', 'order_date' => '2026-09-01'])
            ->assertForbidden();
    }
}
