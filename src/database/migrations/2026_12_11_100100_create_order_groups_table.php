<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_section_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order');
            $table->foreignId('group_id')->constrained()->restrictOnDelete();
            $table->string('group_label');
            $table->string('program_label_kk')->nullable();
            $table->string('program_label_ru')->nullable();
            $table->timestamps();

            $table->unique(['order_section_id', 'group_id']);
            $table->index(['order_section_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_groups');
    }
};
