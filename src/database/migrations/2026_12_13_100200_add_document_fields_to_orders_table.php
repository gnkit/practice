<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The base migration declares `number` as a unique non-nullable string.
        // Orders own their official number only when signed, so the column
        // becomes nullable; the unique index from the base migration is kept.
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('number', 64)->nullable()->change();
        });

        Schema::table('orders', function (Blueprint $table): void {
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
            $table->text('title')->nullable();
            $table->text('preamble')->nullable();
            $table->text('basis')->nullable();
            $table->string('signatory_label')->nullable();
            $table->string('controller_label')->nullable();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('generated_docx_path')->nullable();
            $table->string('generated_pdf_path')->nullable();
            $table->string('document_status', 20)->default('none');
            $table->text('document_error')->nullable();
            $table->timestamp('generated_at')->nullable();

            $table->index('type');
            $table->index('status');
            $table->index('faculty_id');
            $table->index('department_id');
            $table->index('academic_year');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropForeign(['practice_type_id']);
            $table->dropForeign(['faculty_id']);
            $table->dropForeign(['department_id']);
            $table->dropForeign(['author_id']);
            $table->dropIndex(['type']);
            $table->dropIndex(['status']);
            $table->dropIndex(['faculty_id']);
            $table->dropIndex(['department_id']);
            $table->dropIndex(['academic_year']);
            $table->dropColumn([
                'type',
                'status',
                'practice_type_id',
                'registered_at',
                'faculty_id',
                'department_id',
                'academic_year',
                'semester',
                'locale',
                'title',
                'preamble',
                'basis',
                'signatory_label',
                'controller_label',
                'author_id',
                'generated_docx_path',
                'generated_pdf_path',
                'document_status',
                'document_error',
                'generated_at',
            ]);
        });
    }
};
