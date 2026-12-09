<?php

declare(strict_types=1);

return [
    /*
     * Audit records are the official trail for sensitive actions. The period
     * is a legal/product decision and is not scheduled yet; the command only
     * runs when an operator invokes it explicitly.
     */
    'retention_days' => (int) env('AUDIT_RETENTION_DAYS', 1095),
];
