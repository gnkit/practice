<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\ImportBatchStatus;
use App\Models\ImportBatch;
use App\Models\User;
use App\Services\Imports\UserImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs an import preview or commit on the dedicated `imports` queue. The
 * process lock lives inside the job, so an HTTP request never waits for a
 * 15k-row parse.
 */
final class ProcessImportJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 600;

    public int $uniqueFor = 3600;

    public function __construct(
        public readonly int $batchId,
        public readonly int $actorId,
        public readonly string $mode,
    ) {}

    public function uniqueId(): string
    {
        return 'import:'.$this->batchId.':'.$this->mode;
    }

    public function handle(UserImportService $service): void
    {
        $lock = Cache::lock('imports:process', max(60, (int) config('imports.lock_ttl')));

        if (! $lock->get()) {
            // Another import is running; retry later instead of failing the
            // batch. The next worker loop picks the delayed job up.
            $this->release(10);

            return;
        }

        try {
            /** @var ImportBatch|null $batch */
            $batch = ImportBatch::query()->find($this->batchId);
            /** @var User|null $actor */
            $actor = User::query()->find($this->actorId);

            if ($batch === null || $actor === null) {
                return;
            }

            if ($this->mode === 'preview') {
                $service->previewBatch($batch, $actor);
            } else {
                $service->commit($batch, $actor);
            }
        } catch (Throwable $exception) {
            // A preview parse failure has no service-side catch; mark it here.
            // A commit failure is marked by UserImportService (or keeps the
            // previewed state for a stale-preview rejection); rethrow so a
            // synchronous test/controller sees the stable message.
            if ($this->mode === 'preview') {
                $this->markFailed($exception, $this->mode);
            } else {
                throw $exception;
            }
        } finally {
            $lock->release();
        }
    }

    public function failed(Throwable $exception): void
    {
        $this->markFailed($exception, $this->mode);
    }

    private function markFailed(Throwable $exception, string $mode): void
    {
        /** @var ImportBatch|null $batch */
        $batch = ImportBatch::query()->find($this->batchId);

        if ($batch === null
            || in_array($batch->status, [ImportBatchStatus::Committed, ImportBatchStatus::Previewed], true)) {
            return;
        }

        // The service already stored and logged a safe, descriptive failure
        // message (localized validation error or commit failure).
        if ($batch->status === ImportBatchStatus::Failed && $batch->error !== null) {
            return;
        }

        Log::error('Import job failed', [
            'batch_id' => $batch->id,
            'mode' => $mode,
            'error' => $exception->getMessage(),
        ]);

        $batch->forceFill([
            'status' => ImportBatchStatus::Failed,
            'error' => __($mode === 'commit'
                ? 'messages.imports.commit_failed'
                : 'messages.imports.failed'),
        ])->save();
    }
}
