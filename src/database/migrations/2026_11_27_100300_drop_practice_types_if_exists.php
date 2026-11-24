<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Practice types were removed in favour of order periods (ADR-015).
        // Fresh installs have neither the table nor the old migration row.
        Schema::dropIfExists('practice_types');

        DB::table('migrations')
            ->where('migration', '2026_11_26_100000_create_practice_types_table')
            ->delete();
    }

    public function down(): void
    {
        // The table is intentionally not recreated.
    }
};
