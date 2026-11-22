<?php

declare(strict_types=1);

namespace Tests\Feature\Reference;

use App\Models\Faculty;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class ReferenceAccessTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_guest_cannot_read_reference_data(): void
    {
        $this->getJson('/api/v1/faculties')->assertUnauthorized();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function readerRoles(): array
    {
        return [
            'admin' => ['admin'],
            'umo' => ['umo'],
            'dean' => ['dean'],
            'department head' => ['department_head'],
            'ccibp' => ['ccibp'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nonReaderRoles(): array
    {
        return [
            'teacher' => ['teacher'],
            'student' => ['student'],
            'subject teacher' => ['subject_teacher'],
            'class teacher' => ['class_teacher'],
        ];
    }

    #[DataProvider('readerRoles')]
    public function test_allowed_roles_can_read_reference_data(string $role): void
    {
        Faculty::factory()->create();

        $this->actingAs($this->userWithRole($role))
            ->getJson('/api/v1/faculties')
            ->assertOk();
    }

    #[DataProvider('nonReaderRoles')]
    public function test_other_roles_cannot_read_reference_data(string $role): void
    {
        $this->actingAs($this->userWithRole($role))
            ->getJson('/api/v1/faculties')
            ->assertForbidden();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function writerRoles(): array
    {
        return [
            'admin' => ['admin'],
            'umo' => ['umo'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function readOnlyRoles(): array
    {
        return [
            'dean' => ['dean'],
            'department head' => ['department_head'],
            'ccibp' => ['ccibp'],
        ];
    }

    #[DataProvider('writerRoles')]
    public function test_writer_roles_can_create_reference_data(string $role): void
    {
        $this->actingAs($this->userWithRole($role))
            ->postJson('/api/v1/faculties', ['name_ru' => 'Новый факультет'])
            ->assertCreated();
    }

    #[DataProvider('readOnlyRoles')]
    public function test_read_only_roles_cannot_create_reference_data(string $role): void
    {
        $this->actingAs($this->userWithRole($role))
            ->postJson('/api/v1/faculties', ['name_ru' => 'Новый факультет'])
            ->assertForbidden();
    }

    public function test_read_only_role_cannot_update_or_delete(): void
    {
        $faculty = Faculty::factory()->create();
        $dean = $this->userWithRole('dean');

        $this->actingAs($dean)
            ->patchJson("/api/v1/faculties/{$faculty->id}", ['name_ru' => 'Изменено'])
            ->assertForbidden();

        $this->actingAs($dean)
            ->deleteJson("/api/v1/faculties/{$faculty->id}")
            ->assertForbidden();
    }

    public function test_student_cannot_read_any_reference_resource(): void
    {
        $student = $this->userWithRole('student');

        foreach (['faculties', 'departments', 'programs', 'groups'] as $resource) {
            $this->actingAs($student)
                ->getJson("/api/v1/{$resource}")
                ->assertForbidden();
        }
    }
}
