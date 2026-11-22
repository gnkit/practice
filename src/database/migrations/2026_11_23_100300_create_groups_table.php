<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('program_id')->constrained()->restrictOnDelete();
            $table->string('code')->unique();
            $table->string('name_ru');
            $table->string('name_kz')->nullable();
            $table->string('name_en')->nullable();
            $table->unsignedTinyInteger('course');
            $table->string('language', 2);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['program_id', 'course']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('groups');
    }
};
