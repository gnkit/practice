<?php

declare(strict_types=1);

namespace Tests\Feature\Schema;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UserReferenceForeignKeysTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string, string, string}> */
    public static function foreignKeys(): array
    {
        return [
            'faculty' => ['faculty_id', 'faculties', 'id'],
            'department' => ['department_id', 'departments', 'id'],
            'group' => ['group_id', 'groups', 'id'],
        ];
    }

    #[DataProvider('foreignKeys')]
    public function test_users_column_has_a_restrict_foreign_key(
        string $column,
        string $foreignTable,
        string $foreignColumn,
    ): void {
        $keys = collect(Schema::getForeignKeys('users'))
            ->keyBy(static fn (array $key): string => $key['columns'][0]);

        $this->assertTrue($keys->has($column), "users.{$column} has no foreign key.");

        $key = $keys->get($column);

        $this->assertSame($foreignTable, $key['foreign_table']);
        $this->assertSame([$foreignColumn], $key['foreign_columns']);
        $this->assertSame('restrict', strtolower((string) $key['on_delete']));
    }
}
