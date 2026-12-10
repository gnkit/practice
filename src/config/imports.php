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

    /*
     * Guard rails for uploaded spreadsheets. The archive size is checked on
     * the packed xlsx before PhpSpreadsheet loads it, and the row/column
     * limits are checked before the whole sheet is materialised (111).
     * Real imports stay below about 30 MB; 64 MB leaves headroom.
     */
    'max_upload_kb' => (int) env('IMPORT_MAX_UPLOAD_KB', 65_536),
    'max_unpacked_bytes' => (int) env('IMPORT_MAX_UNPACKED_BYTES', 314_572_800),
    'max_rows' => (int) env('IMPORT_MAX_ROWS', 20_000),
    'max_columns' => (int) env('IMPORT_MAX_COLUMNS', 60),

    /*
     * The import request raises its own PHP limits instead of lifting them
     * for every endpoint: one preview may need more memory than the default
     * 512M, but regular requests must stay cheap.
     */
    'memory_limit' => (string) env('IMPORT_MEMORY_LIMIT', '1536M'),
    'time_limit' => (int) env('IMPORT_TIME_LIMIT', 300),

    /*
     * The import lock must outlive a normal request but expire soon after a
     * fatal timeout, otherwise a dead request keeps the next import out.
     */
    'lock_ttl' => (int) env('IMPORT_LOCK_TTL', 360),

    /*
     * A batch left in `processing` after a worker crash has no recovery
     * otherwise: a retry is allowed once the row has not been touched for
     * this many minutes.
     */
    'processing_timeout_minutes' => (int) env('IMPORT_PROCESSING_TIMEOUT_MINUTES', 15),

    /*
     * `import_batches.rows` is a JSON column; keep it well below the MySQL
     * max_allowed_packet (64 MB) so a large preview cannot fail with a 500.
     */
    'max_payload_bytes' => (int) env('IMPORT_MAX_PAYLOAD_BYTES', 33_554_432),
];
