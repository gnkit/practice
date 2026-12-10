<?php

declare(strict_types=1);

namespace Tests\Feature\Imports;

use App\Enums\ImportBatchStatus;
use App\Models\ImportBatch;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class ImportAuthorizationTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    private function makeBatch(User $creator): ImportBatch
    {
        return ImportBatch::query()->create([
            'type' => 'students',
            'file_name' => 'batch.xlsx',
            'file_path' => null,
            'status' => 'previewed',
            'rows' => [],
            'counts' => ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => 0],
            'created_by' => $creator->id,
        ]);
    }

    private function importerRole(): Role
    {
        $role = Role::create(['name' => 'importer', 'guard_name' => 'web']);
        $role->syncPermissions(['users.import']);

        return $role;
    }

    private function importerUser(Role $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_student_cannot_commit_import_batch(): void
    {
        $admin = $this->userWithRole('admin');
        $batch = $this->makeBatch($admin);

        $student = $this->userWithRole('student');
        $countBefore = User::query()->count();

        $this->actingAs($student)
            ->postJson("/api/v1/imports/{$batch->id}/commit")
            ->assertForbidden();

        $this->assertSame(ImportBatchStatus::Previewed, $batch->fresh()->status);
        $this->assertSame($countBefore, User::query()->count());
    }

    public function test_teacher_cannot_commit_import_batch(): void
    {
        $admin = $this->userWithRole('admin');
        $batch = $this->makeBatch($admin);

        $this->actingAs($this->userWithRole('teacher'))
            ->postJson("/api/v1/imports/{$batch->id}/commit")
            ->assertForbidden();

        $this->assertSame(ImportBatchStatus::Previewed, $batch->fresh()->status);
    }

    public function test_admin_commits_own_batch(): void
    {
        $admin = $this->userWithRole('admin');
        $batch = $this->makeBatch($admin);

        $this->actingAs($admin)
            ->postJson("/api/v1/imports/{$batch->id}/commit")
            ->assertOk()
            ->assertJsonPath('data.status', 'committed');
    }

    public function test_admin_commits_another_admins_batch(): void
    {
        $first = $this->userWithRole('admin');
        $second = $this->userWithRole('admin');
        $batch = $this->makeBatch($first);

        $this->actingAs($second)
            ->postJson("/api/v1/imports/{$batch->id}/commit")
            ->assertOk()
            ->assertJsonPath('data.status', 'committed');
    }

    public function test_custom_importer_commits_own_but_not_foreign_batch(): void
    {
        $role = $this->importerRole();
        $owner = $this->importerUser($role);
        $other = $this->importerUser($role);

        $ownBatch = $this->makeBatch($owner);
        $foreignBatch = $this->makeBatch($other);

        $this->actingAs($owner)
            ->postJson("/api/v1/imports/{$ownBatch->id}/commit")
            ->assertOk();

        $this->actingAs($owner)
            ->postJson("/api/v1/imports/{$foreignBatch->id}/commit")
            ->assertForbidden();
    }

    public function test_admin_commits_foreign_batch(): void
    {
        $owner = $this->importerUser($this->importerRole());
        $batch = $this->makeBatch($owner);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/imports/{$batch->id}/commit")
            ->assertOk()
            ->assertJsonPath('data.status', 'committed');
    }

    public function test_custom_importer_cannot_show_foreign_batch(): void
    {
        $role = $this->importerRole();
        $owner = $this->importerUser($role);
        $other = $this->importerUser($role);

        $foreignBatch = $this->makeBatch($other);

        $this->actingAs($owner)
            ->getJson("/api/v1/imports/{$foreignBatch->id}")
            ->assertForbidden();
    }

    public function test_custom_importer_index_lists_only_own_batches(): void
    {
        $role = $this->importerRole();
        $owner = $this->importerUser($role);
        $other = $this->importerUser($role);

        $ownBatch = $this->makeBatch($owner);
        $this->makeBatch($other);

        $this->actingAs($owner)
            ->getJson('/api/v1/imports')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ownBatch->id);
    }
}
