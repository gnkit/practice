<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('diary_weeks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('diary_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 20)->default('draft');
            // Technical SLA markers (088). Old rows keep null: school/PPS
            // deadlines are not computed without a real transition timestamp.
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->text('student_comment')->nullable();
            $table->text('reviewer_comment')->nullable();
            $table->string('report_path')->nullable();
            $table->date('submission_open_until')->nullable();
            $table->timestamps();

            $table->unique(['diary_id', 'number']);
            $table->index(['diary_id', 'status']);
            $table->index(['status', 'ends_on']);
            $table->index(['status', 'submission_open_until']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('diary_weeks');
    }
};
