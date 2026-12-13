<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('institutions', function (Blueprint $table): void {
            $table->string('contract_number', 64)->nullable();
            $table->date('contract_starts_on')->nullable();
            $table->date('contract_ends_on')->nullable();
            $table->unsignedSmallInteger('quota')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('institutions', function (Blueprint $table): void {
            $table->dropColumn(['contract_number', 'contract_starts_on', 'contract_ends_on', 'quota']);
        });
    }
};
