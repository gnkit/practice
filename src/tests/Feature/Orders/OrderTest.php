<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Enums\OrderStatus;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Order;
use App\Models\OrderSection;
use App\Models\PracticeType;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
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

    public function test_controller_label_is_absent_from_the_schema_and_api(): void
    {
        $this->assertFalse(Schema::hasColumn('orders', 'controller_label'));

        $order = Order::factory()->create();

        $this->actingAs($this->userWithRole('admin'))
            ->getJson("/api/v1/orders/{$order->id}")
            ->assertOk()
            ->assertJsonMissingPath('data.controller_label');
    }

    public function test_index_sorts_by_registered_at_when_requested(): void
    {
        $later = Order::factory()->create(['registered_at' => '2026-02-01']);
        $earlier = Order::factory()->create(['registered_at' => '2026-01-01']);

        $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/orders?sort=registered_at')
            ->assertOk()
            ->assertJsonPath('data.0.id', $earlier->id)
            ->assertJsonPath('data.1.id', $later->id);

        $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/orders?sort=-registered_at')
            ->assertOk()
            ->assertJsonPath('data.0.id', $later->id)
            ->assertJsonPath('data.1.id', $earlier->id);
    }

    public function test_index_returns_faculty_and_section_period_bounds(): void
    {
        $faculty = Faculty::factory()->create(['name_ru' => 'Факультет']);
        $order = Order::factory()->create(['faculty_id' => $faculty->id]);
        OrderSection::factory()->create([
            'order_id' => $order->id,
            'sort_order' => 1,
            'starts_on' => '2026-02-01',
            'ends_on' => '2026-03-01',
        ]);
        OrderSection::factory()->create([
            'order_id' => $order->id,
            'sort_order' => 2,
            'number_label' => '2',
            'starts_on' => '2026-01-15',
            'ends_on' => '2026-04-10',
        ]);

        $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonPath('data.0.faculty.id', $faculty->id)
            ->assertJsonPath('data.0.faculty.name', 'Факультет')
            ->assertJsonPath('data.0.period_starts_on', '2026-01-15')
            ->assertJsonPath('data.0.period_ends_on', '2026-04-10');
    }

    public function test_practice_type_name_follows_the_request_locale(): void
    {
        $type = PracticeType::query()->create([
            'code' => 'study',
            'name_ru' => 'Учебная',
            'name_kk' => 'Оқу',
            'name_en' => 'Study',
        ]);
        Order::factory()->create(['practice_type_id' => $type->id]);

        $this->actingAs($this->userWithRole('admin'));

        $this->getJson('/api/v1/orders', ['X-Locale' => 'en'])
            ->assertOk()
            ->assertJsonPath('data.0.practice_type.name', 'Study');

        $this->getJson('/api/v1/orders', ['X-Locale' => 'kk'])
            ->assertOk()
            ->assertJsonPath('data.0.practice_type.name', 'Оқу');
    }

    public function test_admin_creates_an_order(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/orders', [])
            ->assertCreated()
            ->assertJsonPath('data.number', null)
            ->assertJsonPath('data.registered_at', null)
            ->assertJsonPath('data.has_document', false)
            ->assertJsonPath('data.assignments_count', 0);
    }

    public function test_all_four_order_types_are_created_without_a_parent(): void
    {
        $admin = $this->userWithRole('admin');

        foreach (['direction', 'base_change', 'extension', 'dismissal'] as $type) {
            $this->actingAs($admin)
                ->postJson('/api/v1/orders', [
                    'type' => $type,
                    'academic_year' => '2025-2026',
                    'title' => 'Приказ '.$type,
                    'preamble' => 'БҰЙЫРАМЫН:',
                    'signatory_label' => 'Ректор',
                ])
                ->assertCreated()
                ->assertJsonPath('data.type', $type)
                ->assertJsonMissingPath('data.parent_order_id');
        }
    }

    public function test_admin_creates_an_order_with_periods(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/orders', [
                'periods' => [
                    ['starts_on' => '2026-01-19', 'ends_on' => '2026-05-01'],
                    ['starts_on' => '2026-02-02', 'ends_on' => '2026-05-15'],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.number', null)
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

    public function test_deleting_an_order_removes_it_and_its_periods(): void
    {
        $admin = $this->userWithRole('admin');

        $id = $this->actingAs($admin)
            ->postJson('/api/v1/orders', [
                'periods' => [
                    ['starts_on' => '2026-01-19', 'ends_on' => '2026-05-01'],
                ],
            ])
            ->assertCreated()
            ->json('data.id');

        // A number is assigned only at signing; simulate a signed row for
        // the snapshot exercised by the delete audit.
        Order::query()->whereKey($id)->update(['number' => '123-П']);

        $this->actingAs($admin)
            ->deleteJson("/api/v1/orders/{$id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('orders', ['id' => $id]);
        $this->assertDatabaseCount('order_periods', 0);

        /** @var AuditLog $audit */
        $audit = AuditLog::query()
            ->where('action', 'order.deleted')
            ->where('entity_id', $id)
            ->firstOrFail();

        $this->assertSame('123-П', $audit->before['number']);
        $this->assertFalse($audit->before['has_document']);
        $this->assertNull($audit->after);
    }

    public function test_number_and_registered_at_are_prohibited_on_draft_writes(): void
    {
        $admin = $this->userWithRole('admin');
        $order = Order::factory()->create();

        $this->actingAs($admin)
            ->postJson('/api/v1/orders', [])
            ->assertCreated()
            ->assertJsonPath('data.number', null)
            ->assertJsonPath('data.registered_at', null);

        $this->actingAs($admin)
            ->postJson('/api/v1/orders', [
                'number' => '123-П',
                'registered_at' => '2026-01-19',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['number', 'registered_at']);

        $this->actingAs($admin)
            ->patchJson("/api/v1/orders/{$order->id}", ['number' => '123-П'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('number');

        $this->actingAs($admin)
            ->patchJson("/api/v1/orders/{$order->id}", ['registered_at' => '2026-01-19'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('registered_at');
    }

    public function test_order_with_assignments_cannot_be_deleted(): void
    {
        $order = Order::factory()->create();
        Assignment::factory()->create(['order_id' => $order->id]);

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/orders/{$order->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'reference_in_use');

        $this->assertDatabaseMissing('audit_logs', ['action' => 'order.deleted']);
    }

    public function test_order_document_survives_a_blocked_delete(): void
    {
        Storage::fake('local');

        $path = 'orders/1/prikaz.pdf';
        Storage::disk('local')->put($path, 'document');

        $order = Order::factory()->create(['document_path' => $path]);
        Assignment::factory()->create(['order_id' => $order->id]);

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/orders/{$order->id}")
            ->assertStatus(409);

        Storage::disk('local')->assertExists($path);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'document_path' => $path]);
    }

    public function test_order_document_is_removed_after_a_successful_delete(): void
    {
        Storage::fake('local');

        $path = 'orders/1/prikaz.pdf';
        Storage::disk('local')->put($path, 'document');

        $order = Order::factory()->create(['number' => '456-П', 'document_path' => $path]);

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/orders/{$order->id}")
            ->assertNoContent();

        Storage::disk('local')->assertMissing($path);

        /** @var AuditLog $audit */
        $audit = AuditLog::query()
            ->where('action', 'order.deleted')
            ->where('entity_id', $order->id)
            ->firstOrFail();

        $this->assertSame('456-П', $audit->before['number']);
        $this->assertTrue($audit->before['has_document']);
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

    public function test_document_rejects_invalid_mime_even_with_a_pdf_filename(): void
    {
        Storage::fake('local');

        $order = Order::factory()->create();

        $this->actingAs($this->userWithRole('admin'))
            ->post("/api/v1/orders/{$order->id}/document", [
                'file' => UploadedFile::fake()->create('fake.pdf', 5, 'text/plain'),
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');
    }

    public function test_scan_document_can_be_uploaded_for_a_non_draft_order(): void
    {
        Storage::fake('local');

        $order = Order::factory()->create(['status' => OrderStatus::Signed]);

        $this->actingAs($this->userWithRole('admin'))
            ->post("/api/v1/orders/{$order->id}/document", [
                'file' => UploadedFile::fake()->create('scan.pdf', 20, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.has_document', true);
    }

    public function test_student_cannot_list_orders(): void
    {
        Order::factory()->create();

        $this->actingAs($this->userWithRole('student'))
            ->getJson('/api/v1/orders')
            ->assertForbidden();
    }

    public function test_student_cannot_view_an_order_or_its_document(): void
    {
        Storage::fake('local');

        $path = 'orders/1/prikaz.pdf';
        Storage::disk('local')->put($path, 'document');

        $order = Order::factory()->create(['document_path' => $path]);
        $student = $this->userWithRole('student');

        $this->actingAs($student)
            ->getJson("/api/v1/orders/{$order->id}")
            ->assertForbidden();

        $this->actingAs($student)
            ->get("/api/v1/orders/{$order->id}/document")
            ->assertForbidden();
    }

    public function test_admin_and_department_staff_can_create_orders(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/orders', [])
            ->assertCreated();

        [$faculty, $department] = [
            Faculty::factory()->create(),
            Department::factory()->create(),
        ];
        $department->update(['faculty_id' => $faculty->id]);

        $staff = $this->userWithRole('department_staff', [
            'faculty_id' => $faculty->id,
            'department_id' => $department->id,
        ]);

        $this->actingAs($staff)
            ->postJson('/api/v1/orders', [])
            ->assertCreated()
            ->assertJsonPath('data.faculty_id', $faculty->id)
            ->assertJsonPath('data.department_id', $department->id);

        $this->actingAs($this->userWithRole('dean'))
            ->postJson('/api/v1/orders', [])
            ->assertForbidden();

        $this->actingAs($this->userWithRole('department_head'))
            ->postJson('/api/v1/orders', [])
            ->assertForbidden();
    }
}
