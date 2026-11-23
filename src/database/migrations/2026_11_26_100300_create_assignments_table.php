<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('section_label')->nullable();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('practice_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('program_id')->nullable()->constrained()->nullOnDelete();
            $table->string('program_code')->nullable();
            $table->string('program_name')->nullable();
            $table->foreignId('group_id')->nullable()->constrained()->nullOnDelete();
            $table->string('group_name')->nullable();
            $table->unsignedTinyInteger('course');
            $table->string('language', 2);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->date('submission_deadline')->nullable();
            $table->string('place_name');
            $table->foreignId('institution_id')->nullable()->constrained()->nullOnDelete();
            $table->text('note')->nullable();
            $table->string('status')->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['student_id', 'starts_on', 'ends_on']);
            $table->index(['order_id', 'status']);
            $table->index('group_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assignments');
    }
};
