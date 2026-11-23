<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Roles go back to the plain Spatie table. Human labels live in
     * config/permissions.php, the "system" flag is derived from the same
     * config, so no custom columns are needed.
     */
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table): void {
            $table->dropColumn(['label', 'is_system']);
        });
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table): void {
            $table->string('label')->nullable()->after('name');
            $table->boolean('is_system')->default(false)->after('label');
        });
    }
};
