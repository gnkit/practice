<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Spec 123: every order row carries a main practice place and a
        // tutor (both from справочники). The system has no legacy rows,
        // so the columns can become NOT NULL together with the additive
        // change; the FKs and indexes from the base migration stay.
        Schema::table('order_group_students', function (Blueprint $table): void {
            $table->unsignedBigInteger('institution_id')->nullable(false)->change();
            $table->unsignedBigInteger('tutor_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('order_group_students', function (Blueprint $table): void {
            $table->unsignedBigInteger('institution_id')->nullable()->change();
            $table->unsignedBigInteger('tutor_id')->nullable()->change();
        });
    }
};
