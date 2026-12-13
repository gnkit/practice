<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_group_students', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_group_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('row_no');
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('institution_id')->nullable()->constrained()->restrictOnDelete();
            $table->text('place_label');
            $table->foreignId('tutor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('supervisor_label', 500);
            $table->timestamps();

            $table->unique(['order_group_id', 'row_no']);
            $table->unique(['order_group_id', 'student_id']);
            $table->index('student_id');
            $table->index('institution_id');
            $table->index('tutor_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_group_students');
    }
};
