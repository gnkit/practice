<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The reference tables are created after `users`, so the foreign keys live in
 * this dependent migration. All plain profile/status columns are part of the
 * base `create_users_table`; this file only adds the relationships.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('faculty_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('program_id')->nullable()
                ->constrained()->restrictOnDelete();
            $table->foreignId('program_group_id')->nullable()
                ->constrained('program_groups')->restrictOnDelete();
            $table->foreignId('group_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('institution_id')->nullable()
                ->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['faculty_id']);
            $table->dropForeign(['department_id']);
            $table->dropForeign(['program_id']);
            $table->dropForeign(['program_group_id']);
            $table->dropForeign(['group_id']);
            $table->dropForeign(['institution_id']);

            $table->dropColumn([
                'faculty_id',
                'department_id',
                'program_id',
                'program_group_id',
                'group_id',
                'institution_id',
            ]);
        });
    }
};
