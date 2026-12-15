<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\Institution;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class InstitutionTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_institution_crud_and_delete_guard(): void
    {
        $admin = $this->userWithRole('admin');

        $institution = Institution::factory()->create(['name' => 'ТОО Ромашка', 'bin' => '123456789012']);

        $this->actingAs($admin)
            ->getJson('/api/v1/institutions?q=Ромашка')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        Assignment::factory()->create(['institution_id' => $institution->id]);

        $this->actingAs($admin)
            ->deleteJson("/api/v1/institutions/{$institution->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'reference_in_use');

        $this->assertDatabaseMissing('audit_logs', ['action' => 'institution.deleted']);
    }

    public function test_index_sorts_by_name_when_requested(): void
    {
        $beta = Institution::factory()->create(['name' => 'Beta']);
        $alpha = Institution::factory()->create(['name' => 'Alpha']);

        $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/institutions?sort=name')
            ->assertOk()
            ->assertJsonPath('data.0.id', $alpha->id)
            ->assertJsonPath('data.1.id', $beta->id);

        $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/institutions?sort=-name')
            ->assertOk()
            ->assertJsonPath('data.0.id', $beta->id)
            ->assertJsonPath('data.1.id', $alpha->id);
    }

    public function test_partial_contract_start_patch_cannot_invert_the_stored_range(): void
    {
        $institution = Institution::factory()->create([
            'contract_starts_on' => '2026-01-01',
            'contract_ends_on' => '2026-12-31',
        ]);

        $this->actingAs($this->userWithRole('admin'))
            ->patchJson("/api/v1/institutions/{$institution->id}", [
                'contract_starts_on' => '2027-01-01',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('contract_starts_on');
    }

    public function test_partial_contract_end_patch_cannot_invert_the_stored_range(): void
    {
        $institution = Institution::factory()->create([
            'contract_starts_on' => '2026-01-01',
            'contract_ends_on' => '2026-12-31',
        ]);

        $this->actingAs($this->userWithRole('admin'))
            ->patchJson("/api/v1/institutions/{$institution->id}", [
                'contract_ends_on' => '2025-01-01',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('contract_ends_on');
    }

    public function test_valid_partial_contract_patch_is_accepted(): void
    {
        $institution = Institution::factory()->create([
            'contract_starts_on' => '2026-01-01',
            'contract_ends_on' => '2026-12-31',
        ]);

        $this->actingAs($this->userWithRole('admin'))
            ->patchJson("/api/v1/institutions/{$institution->id}", [
                'contract_ends_on' => '2026-11-30',
            ])
            ->assertOk()
            ->assertJsonPath('data.contract_ends_on', '2026-11-30');
    }

    public function test_users_manager_can_list_institutions_for_profile_forms(): void
    {
        Institution::factory()->create(['name' => 'Школа №1']);

        $this->actingAs($this->userWithPermissions(['users.manage']))
            ->getJson('/api/v1/institutions')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Школа №1');
    }

    public function test_institution_with_users_cannot_be_deleted(): void
    {
        $institution = Institution::factory()->create();
        User::factory()->create(['institution_id' => $institution->id]);

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/institutions/{$institution->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'reference_in_use');

        $this->assertDatabaseHas('institutions', ['id' => $institution->id]);
    }

    public function test_unused_institution_is_deleted_physically(): void
    {
        $institution = Institution::factory()->create([
            'name' => 'ТОО Ромашка',
            'bin' => '123456789012',
        ]);

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/institutions/{$institution->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('institutions', ['id' => $institution->id]);

        /** @var AuditLog $audit */
        $audit = AuditLog::query()
            ->where('action', 'institution.deleted')
            ->where('entity_id', $institution->id)
            ->firstOrFail();

        $this->assertSame('ТОО Ромашка', $audit->before['name']);
        $this->assertSame('123456789012', $audit->before['bin']);
        $this->assertNull($audit->after);
    }
}
