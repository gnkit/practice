<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assignment_reviewers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('assignment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('label')->default('supervisor');
            $table->string('reviewer_name');
            $table->string('reviewer_position')->nullable();
            $table->string('reviewer_degree')->nullable();
            $table->string('reviewer_organization')->nullable();
            $table->string('status')->default('pending');
            $table->unsignedTinyInteger('grade')->nullable();
            $table->text('comment')->nullable();
            $table->timestamp('graded_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['assignment_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assignment_reviewers');
    }
};
