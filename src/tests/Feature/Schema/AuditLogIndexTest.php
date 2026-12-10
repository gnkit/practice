<?php

declare(strict_types=1);

namespace Tests\Feature\Schema;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AuditLogIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_logs_have_a_created_at_index(): void
    {
        $index = collect(Schema::getIndexes('audit_logs'))
            ->first(static fn (array $index): bool => $index['columns'] === ['created_at']);

        $this->assertNotNull($index, 'audit_logs.created_at has no index.');
        $this->assertFalse($index['unique']);
        $this->assertSame('audit_logs_created_at_index', $index['name']);
    }

    public function test_audit_logs_carry_an_indexed_request_id(): void
    {
        $this->assertTrue(Schema::hasColumn('audit_logs', 'request_id'));

        $index = collect(Schema::getIndexes('audit_logs'))
            ->first(static fn (array $index): bool => $index['columns'] === ['request_id']);

        $this->assertNotNull($index, 'audit_logs.request_id has no index.');
        $this->assertFalse($index['unique']);
    }
}
