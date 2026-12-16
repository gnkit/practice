<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Rbac\RoleCompatibility;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class AuditLogIndexTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeLog(array $attributes = []): AuditLog
    {
        $log = new AuditLog;
        $log->forceFill(array_merge([
            'user_id' => null,
            'action' => 'order.approved',
            'entity_type' => Order::class,
            'entity_id' => 42,
            'before' => null,
            'after' => ['status' => 'approved'],
            'ip' => '10.0.0.1',
            'user_agent' => 'Mozilla/5.0',
            'request_id' => 'req-1',
            'created_at' => CarbonImmutable::parse('2026-12-10 12:00:00', 'Asia/Almaty'),
        ], $attributes));
        $log->save();

        return $log;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function url(array $filters = [], array $extra = []): string
    {
        $query = http_build_query(array_filter([
            'filter' => $filters,
            ...$extra,
        ], static fn (mixed $value): bool => $value !== []));

        return '/api/v1/audit-logs'.($query === '' ? '' : '?'.$query);
    }

    public function test_guest_cannot_list_audit_logs(): void
    {
        $this->getJson('/api/v1/audit-logs')->assertUnauthorized();
    }

    public function test_admin_sees_newest_first_with_full_resource_and_no_system_user(): void
    {
        $admin = $this->userWithRole('admin', [
            'last_name' => 'Иванов',
            'first_name' => 'Иван',
            'middle_name' => 'Иванович',
            'email' => 'admin@example.kz',
        ]);

        $older = $this->makeLog([
            'user_id' => $admin->id,
            'action' => 'order.approved',
            'created_at' => CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Almaty'),
        ]);
        $newer = $this->makeLog([
            'user_id' => null,
            'action' => 'system.event',
            'entity_type' => 'system',
            'entity_id' => null,
            'before' => ['old' => true],
            'after' => null,
            'request_id' => 'req-system',
            'created_at' => CarbonImmutable::parse('2026-12-11 10:30:00', 'Asia/Almaty'),
        ]);

        $response = $this->actingAs($admin)
            ->getJson('/api/v1/audit-logs')
            ->assertOk()
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.0.user', null)
            ->assertJsonPath('data.0.before', ['old' => true])
            ->assertJsonPath('data.0.after', null)
            ->assertJsonPath('data.0.entity_type', 'system')
            ->assertJsonPath('data.0.entity_id', null)
            ->assertJsonPath('data.0.request_id', 'req-system')
            ->assertJsonPath('data.1.id', $older->id)
            ->assertJsonPath('data.1.user.id', $admin->id)
            ->assertJsonPath('data.1.user.full_name', 'Иванов Иван Иванович')
            ->assertJsonPath('data.1.user.email', 'admin@example.kz')
            ->assertJsonPath('data.1.after', ['status' => 'approved'])
            ->assertJsonPath('data.1.ip', '10.0.0.1')
            ->assertJsonPath('data.1.user_agent', 'Mozilla/5.0');

        $this->assertStringContainsString('2026-12-11T10:30:00+05:00', (string) $response->json('data.0.created_at'));
        $response->assertJsonStructure(['data', 'meta' => ['current_page', 'last_page', 'per_page', 'total'], 'links']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nonAdminRoles(): array
    {
        return [
            'rector' => ['rector'],
            'dean' => ['dean'],
            'department staff' => ['department_staff'],
            'teacher' => ['teacher'],
            'student' => ['student'],
            'external reviewer' => ['external_reviewer'],
        ];
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admin_roles_are_forbidden_and_write_no_audit_viewed(string $role): void
    {
        $this->makeLog();

        $this->actingAs($this->userWithRole($role))
            ->getJson('/api/v1/audit-logs')
            ->assertForbidden();

        $this->assertSame(0, AuditLog::query()->where('action', 'audit.viewed')->count());
    }

    public function test_a_non_admin_role_with_manually_granted_permission_is_still_forbidden(): void
    {
        $dean = $this->userWithRole('dean');
        $this->grantRolePermission($dean, 'audit.view');

        $this->assertTrue($dean->can('audit.view'));

        $this->actingAs($dean)
            ->getJson('/api/v1/audit-logs')
            ->assertForbidden();

        $custom = $this->userWithPermissions(['audit.view']);

        $this->actingAs($custom)
            ->getJson('/api/v1/audit-logs')
            ->assertForbidden();

        $this->assertSame(0, AuditLog::query()->where('action', 'audit.viewed')->count());
    }

    public function test_matrix_rejects_audit_view_for_non_admin_roles(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->putJson('/api/v1/roles/matrix', [
                'matrix' => [
                    'dean' => ['diaries.view', 'audit.view'],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'role_permission_forbidden');

        $this->assertFalse(Role::findByName('dean', 'web')->hasPermissionTo('audit.view'));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'role.matrix_rejected',
            'entity_type' => Role::class,
        ]);

        $this->actingAs($admin)
            ->getJson('/api/v1/roles')
            ->assertOk()
            ->assertJsonFragment(['name' => 'dean']);
    }

    public function test_role_catalog_seeds_audit_view_for_admin_only(): void
    {
        $compatibility = app(RoleCompatibility::class);

        $this->assertTrue(Role::findByName('admin', 'web')->hasPermissionTo('audit.view'));
        $this->assertFalse(Role::findByName('dean', 'web')->hasPermissionTo('audit.view'));
        $this->assertContains('audit.view', $compatibility->grantablePermissions('admin'));
        $this->assertNotContains('audit.view', $compatibility->grantablePermissions('dean'));
        $this->assertNotContains('audit.view', $compatibility->grantablePermissions('teacher'));
        $this->assertNotContains('audit.view', $compatibility->grantablePermissions('student'));
    }

    public function test_action_filter_is_case_insensitive_substring_and_escapes_wildcards(): void
    {
        $admin = $this->userWithRole('admin');
        $this->makeLog(['action' => 'order.approved']);
        $this->makeLog(['action' => 'order.created']);
        $this->makeLog(['action' => 'user.blocked']);

        $this->actingAs($admin)
            ->getJson($this->url(['action' => 'ORDER']))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2);

        $this->actingAs($admin)
            ->getJson($this->url(['action' => 'approved']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.action', 'order.approved');

        $this->actingAs($admin)
            ->getJson($this->url(['action' => 'order%']))
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);
    }

    public function test_entity_type_and_entity_id_filters_are_exact(): void
    {
        $admin = $this->userWithRole('admin');
        $this->makeLog(['action' => 'order.approved', 'entity_type' => Order::class, 'entity_id' => 42]);
        $this->makeLog(['action' => 'order.created', 'entity_type' => Order::class, 'entity_id' => 43]);
        $this->makeLog(['action' => 'user.blocked', 'entity_type' => User::class, 'entity_id' => 42]);

        $this->actingAs($admin)
            ->getJson($this->url(['entity_type' => Order::class]))
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($admin)
            ->getJson($this->url(['entity_type' => Order::class, 'entity_id' => 42]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.action', 'order.approved');
    }

    public function test_user_id_and_request_id_filters_are_exact(): void
    {
        $admin = $this->userWithRole('admin');
        $student = $this->userWithRole('student');
        $this->makeLog(['user_id' => $student->id, 'request_id' => 'req-alpha', 'action' => 'auth.login']);
        $this->makeLog(['user_id' => null, 'request_id' => 'req-beta', 'action' => 'auth.logout']);

        $this->actingAs($admin)
            ->getJson($this->url(['user_id' => $student->id]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.request_id', 'req-alpha');

        $this->actingAs($admin)
            ->getJson($this->url(['request_id' => 'req-beta']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.action', 'auth.logout');
    }

    public function test_combined_filters_narrow_the_list(): void
    {
        $admin = $this->userWithRole('admin');
        $student = $this->userWithRole('student');
        $this->makeLog([
            'action' => 'assignment.created',
            'entity_type' => Order::class,
            'entity_id' => 42,
            'user_id' => $student->id,
            'request_id' => 'req-combined',
        ]);
        $this->makeLog([
            'action' => 'assignment.created',
            'entity_type' => Order::class,
            'entity_id' => 43,
            'user_id' => $student->id,
            'request_id' => 'req-other',
        ]);

        $this->actingAs($admin)
            ->getJson($this->url([
                'action' => 'assign',
                'entity_type' => Order::class,
                'entity_id' => 42,
                'user_id' => $student->id,
                'request_id' => 'req-combined',
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.request_id', 'req-combined');
    }

    public function test_date_filters_are_inclusive_in_almaty_timezone(): void
    {
        $admin = $this->userWithRole('admin');
        $before = $this->makeLog([
            'action' => 'test.before',
            'created_at' => CarbonImmutable::parse('2026-12-14 23:59:59', 'Asia/Almaty'),
        ]);
        $start = $this->makeLog([
            'action' => 'test.start',
            'created_at' => CarbonImmutable::parse('2026-12-15 00:00:00', 'Asia/Almaty'),
        ]);
        $end = $this->makeLog([
            'action' => 'test.end',
            'created_at' => CarbonImmutable::parse('2026-12-15 23:59:59', 'Asia/Almaty'),
        ]);
        $after = $this->makeLog([
            'action' => 'test.after',
            'created_at' => CarbonImmutable::parse('2026-12-16 00:00:00', 'Asia/Almaty'),
        ]);

        $response = $this->actingAs($admin)
            ->getJson($this->url(['date_from' => '2026-12-15', 'date_to' => '2026-12-15']))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2);

        $ids = array_column($response->json('data'), 'id');
        $this->assertSame([$end->id, $start->id], $ids);
        $this->assertNotContains($before->id, $ids);
        $this->assertNotContains($after->id, $ids);
    }

    public function test_pagination_defaults_to_twenty_and_caps_at_one_hundred(): void
    {
        $admin = $this->userWithRole('admin');

        foreach (range(1, 25) as $index) {
            $this->makeLog(['action' => 'test.page', 'entity_id' => $index]);
        }

        $this->actingAs($admin)
            ->getJson($this->url(['action' => 'test.page']))
            ->assertOk()
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.total', 25)
            ->assertJsonCount(20, 'data');

        $this->actingAs($admin)
            ->getJson($this->url(['action' => 'test.page'], ['per_page' => 1000]))
            ->assertOk()
            ->assertJsonPath('meta.per_page', 100)
            ->assertJsonCount(25, 'data');

        $this->actingAs($admin)
            ->getJson($this->url(['action' => 'test.page'], ['per_page' => 2, 'page' => 2]))
            ->assertOk()
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonCount(2, 'data');
    }

    public function test_validation_rejects_bad_dates_ids_and_short_action(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->getJson($this->url(['date_from' => '16-12-2026']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('filter.date_from');

        $this->actingAs($admin)
            ->getJson($this->url(['date_from' => '2026-12-16', 'date_to' => '2026-12-15']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('filter.date_to');

        $this->actingAs($admin)
            ->getJson($this->url(['entity_id' => 'abc']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('filter.entity_id');

        $this->actingAs($admin)
            ->getJson($this->url(['user_id' => 0]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('filter.user_id');

        $this->actingAs($admin)
            ->getJson($this->url(['action' => 'a']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('filter.action');

        $this->actingAs($admin)
            ->getJson($this->url(['action' => ' a ']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('filter.action');

        $this->actingAs($admin)
            ->getJson($this->url([], ['page' => 0]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('page');

        $this->assertSame(0, AuditLog::query()->where('action', 'audit.viewed')->count());
    }

    public function test_whitespace_action_is_ignored_and_not_logged_as_applied(): void
    {
        $admin = $this->userWithRole('admin');
        $this->makeLog(['action' => 'order.approved']);

        $this->actingAs($admin)
            ->getJson($this->url(['action' => '  ']))
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $row = AuditLog::query()->where('action', 'audit.viewed')->first();

        $this->assertNotNull($row);
        $this->assertSame(['filter' => []], $row->after);
    }

    public function test_action_filter_is_trimmed_before_validation_and_logging(): void
    {
        $admin = $this->userWithRole('admin');
        $this->makeLog(['action' => 'order.approved']);
        $this->makeLog(['action' => 'order.created']);

        $this->actingAs($admin)
            ->getJson($this->url(['action' => ' order ']))
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $row = AuditLog::query()->where('action', 'audit.viewed')->first();

        $this->assertNotNull($row);
        $this->assertSame(['filter' => ['action' => 'order']], $row->after);
    }

    public function test_before_and_after_are_returned_as_stored_without_unmasked_iin(): void
    {
        $admin = $this->userWithRole('admin');
        app(AuditLogger::class)->record(
            $admin,
            'test.iin',
            null,
            null,
            ['iin' => '880101300123'],
            [
                'iin' => '990101300123',
                'profile' => ['iin' => '880101300123'],
                'comment' => 'Комментарий сохранён',
            ],
        );

        $response = $this->actingAs($admin)
            ->getJson($this->url(['action' => 'test.iin']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.before.iin', '********0123')
            ->assertJsonPath('data.0.after.iin', '********0123')
            ->assertJsonPath('data.0.after.profile.iin', '********0123')
            ->assertJsonPath('data.0.after.comment', 'Комментарий сохранён');

        $raw = (string) $response->getContent();
        $this->assertStringNotContainsString('990101300123', $raw);
        $this->assertStringNotContainsString('880101300123', $raw);
    }

    public function test_successful_list_writes_one_audit_viewed_with_applied_filters(): void
    {
        $admin = $this->userWithRole('admin');
        $this->makeLog(['action' => 'order.approved']);

        $this->actingAs($admin)
            ->getJson($this->url(['action' => 'order', 'date_from' => '2026-12-01']))
            ->assertOk();

        $viewed = AuditLog::query()->where('action', 'audit.viewed')->get();

        $this->assertCount(1, $viewed);

        $row = $viewed->first();

        $this->assertNotNull($row);
        $this->assertSame($admin->id, $row->user_id);
        $this->assertSame(User::class, $row->entity_type);
        $this->assertSame($admin->id, $row->entity_id);
        $this->assertNull($row->before);
        $this->assertSame([
            'filter' => [
                'action' => 'order',
                'date_from' => '2026-12-01',
            ],
        ], $row->after);
    }
}
