<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('diary_week_school_confirmations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('diary_week_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('comment', 1000)->nullable();
            $table->timestamps();

            $table->unique(['diary_week_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('diary_week_school_confirmations');
    }
};
