<?php

declare(strict_types=1);

namespace Tests\Feature\Schema;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NoSoftDeletesTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function tables(): array
    {
        return [
            'faculties' => ['faculties'],
            'departments' => ['departments'],
            'programs' => ['programs'],
            'groups' => ['groups'],
            'institutions' => ['institutions'],
            'orders' => ['orders'],
            'assignments' => ['assignments'],
        ];
    }

    #[DataProvider('tables')]
    public function test_deleted_at_column_is_absent(string $table): void
    {
        $this->assertFalse(Schema::hasColumn($table, 'deleted_at'));
    }
}
