<?php

declare(strict_types=1);

return [
    /*
     * Unfinished import previews keep row-level data (full IIN, name, email)
     * until they are committed. Committed batches store totals only. This
     * retention applies to previewed/failed batches; `imports:prune` runs
     * daily at 03:15 Asia/Almaty (see routes/console.php).
     */
    'retention_days' => (int) env('IMPORT_RETENTION_DAYS', 14),
];
