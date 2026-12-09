<?php

declare(strict_types=1);

return [
    /*
     * Audit records are the official trail for sensitive actions. The
     * university's interim retention decision is one year; a later legal
     * change is a config-only change. `audit:prune` runs daily at 03:00
     * Asia/Almaty (see routes/console.php).
     */
    'retention_days' => (int) env('AUDIT_RETENTION_DAYS', 365),
];
