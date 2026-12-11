<?php

declare(strict_types=1);

return [
    /*
     * Synchronous xlsx export builds rows in PHP memory. Larger reports must
     * use the queued export (`POST /reports/{report}/exports`), which has no
     * cap. Override with REPORT_SYNC_EXPORT_LIMIT in environments with more
     * memory; tests lower it to prove the 422 branch without fixtures.
     */
    'sync_export_limit' => (int) env('REPORT_SYNC_EXPORT_LIMIT', 5000),

    /*
     * Queued exports build rows in a 512M worker. A report above this cap is
     * rejected at creation with 422 export_too_large instead of exhausting the
     * worker; the job re-checks before writing the xlsx.
     */
    'export_max_rows' => (int) env('REPORT_EXPORT_MAX_ROWS', 50000),
];
