<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('diary_weeks', function (Blueprint $table): void {
            $table->string('report_path')->nullable()->after('submitted_at');
            $table->string('explanation_path')->nullable()->after('report_path');
        });

        // Week files are exactly two slots, so a separate table is overkill.
        Schema::dropIfExists('attachments');

        DB::table('migrations')
            ->where('migration', '2026_11_27_100400_create_attachments_table')
            ->delete();
    }

    public function down(): void
    {
        Schema::table('diary_weeks', function (Blueprint $table): void {
            $table->dropColumn(['report_path', 'explanation_path']);
        });
    }
};
