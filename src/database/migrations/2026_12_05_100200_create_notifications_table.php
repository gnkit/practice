<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->json('data');
            // Generated from data.dedupe_key so SLA digests can be upserted
            // atomically; null for event notifications, which are unique.
            $table->string('dedupe_key', 191)->nullable()->storedAs(
                "json_unquote(json_extract(`data`, '$.dedupe_key'))",
            );
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['notifiable_type', 'notifiable_id', 'read_at']);
            $table->index('created_at');
            $table->unique(
                ['notifiable_type', 'notifiable_id', 'dedupe_key'],
                'notifications_dedupe_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
