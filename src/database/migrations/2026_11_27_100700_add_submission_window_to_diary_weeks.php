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
            $table->date('submission_open_until')->nullable()->after('explanation_path');
            $table->dropColumn('submitted_at');
        });
    }

    public function down(): void
    {
        Schema::table('diary_weeks', function (Blueprint $table): void {
            $table->timestamp('submitted_at')->nullable()->after('status');
            $table->dropColumn('submission_open_until');
        });
    }
};
