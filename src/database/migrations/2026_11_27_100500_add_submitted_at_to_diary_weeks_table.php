<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('diary_weeks', function (Blueprint $table): void {
            // Kept only to tell a late submission from an on-time one later.
            $table->timestamp('submitted_at')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('diary_weeks', function (Blueprint $table): void {
            $table->dropColumn('submitted_at');
        });
    }
};
