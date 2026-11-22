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

            $table->string('phone')->nullable();
            $table->string('whatsapp')->nullable();
            $table->string('telegram_username')->nullable();
            $table->string('preferred_channel')->nullable();

            $table->string('status')->default('pending')->index();
            $table->string('auth_provider')->default('local')->index();
            $table->string('external_id')->nullable()->index();

            $table->boolean('must_change_password')->default(false);
            $table->timestamp('password_set_at')->nullable();

            $table->unsignedBigInteger('faculty_id')->nullable()->index();
            $table->unsignedBigInteger('department_id')->nullable()->index();
            $table->unsignedBigInteger('group_id')->nullable()->index();

            $table->string('position')->nullable();
            $table->string('academic_degree')->nullable();
            $table->string('academic_title')->nullable();
            $table->string('organization_name')->nullable();

            $table->timestamp('phone_verified_at')->nullable();
            $table->timestamp('telegram_verified_at')->nullable();
            $table->timestamp('role_changed_at')->nullable();
            $table->string('role_change_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'iin',
                'last_name',
                'first_name',
                'middle_name',
                'phone',
                'whatsapp',
                'telegram_username',
                'preferred_channel',
                'status',
                'auth_provider',
                'external_id',
                'must_change_password',
                'password_set_at',
                'faculty_id',
                'department_id',
                'group_id',
                'position',
                'academic_degree',
                'academic_title',
                'organization_name',
                'phone_verified_at',
                'telegram_verified_at',
                'role_changed_at',
                'role_change_reason',
            ]);

            $table->string('email')->nullable(false)->change();
            $table->string('password')->nullable(false)->change();
        });
    }
};
