<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            // Orders own their official number only when signed, so the
            // column is nullable; the unique index still applies.
            $table->string('number', 64)->nullable()->unique();
            $table->string('document_path')->nullable();
            $table->string('type', 20)->default('direction');
            $table->string('status', 20)->default('draft');
            $table->foreignId('practice_type_id')->nullable()
                ->constrained('practice_types')->restrictOnDelete();
            $table->date('registered_at')->nullable();
            $table->foreignId('faculty_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('academic_year', 9)->nullable();
            $table->unsignedTinyInteger('semester')->nullable();
            $table->string('locale', 2)->default('kk');
            $table->json('approval_route')->nullable();
            $table->text('title')->nullable();
            $table->text('preamble')->nullable();
            $table->text('basis')->nullable();
            $table->string('signatory_label')->nullable();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('generated_docx_path')->nullable();
            $table->string('generated_pdf_path')->nullable();
            $table->string('document_status', 20)->default('none');
            $table->text('document_error')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();

            $table->index('type');
            $table->index('status');
            $table->index('faculty_id');
            $table->index('department_id');
            $table->index('academic_year');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
