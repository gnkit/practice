<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('diaries', function (Blueprint $table): void {
            $table->text('school_characteristic')->nullable();
            $table->string('school_characteristic_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('diaries', function (Blueprint $table): void {
            $table->dropColumn(['school_characteristic', 'school_characteristic_path']);
        });
    }
};
