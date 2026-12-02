<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('email')->nullable()->change();
            $table->string('password')->nullable()->change();

            $table->string('iin', 12)->nullable()->unique()->after('name');
            $table->string('last_name')->nullable()->after('iin');
            $table->string('first_name')->nullable()->after('last_name');
            $table->string('middle_name')->nullable()->after('first_name');

            $table->string('status')->default('pending')->index();
            $table->string('auth_provider')->default('local')->index();
            $table->string('external_id')->nullable()->index();

            $table->boolean('must_change_password')->default(false);

            $table->foreignId('faculty_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('group_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('course')->nullable()->after('group_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['faculty_id']);
            $table->dropForeign(['department_id']);
            $table->dropForeign(['group_id']);

            $table->dropColumn([
                'iin',
                'last_name',
                'first_name',
                'middle_name',
                'status',
                'auth_provider',
                'external_id',
                'must_change_password',
                'faculty_id',
                'department_id',
                'group_id',
                'course',
            ]);

            $table->string('email')->nullable(false)->change();
            $table->string('password')->nullable(false)->change();
        });
    }
};
