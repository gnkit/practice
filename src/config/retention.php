<?php

declare(strict_types=1);

return [
    /*
     * Report exports are a delivery artifact, not a record: the report can be
     * rebuilt from the database. Seven days leaves enough time for a slow
     * download without letting xlsx files fill the private disk.
     */
    'report_exports_days' => (int) env('REPORT_RETENTION_DAYS', 7),

    /*
     * Only used invitations are pruned. A pending invitation expires on its
     * own; it is not deleted before it can no longer be accepted.
     */
    'invitations_days' => (int) env('INVITATION_RETENTION_DAYS', 30),
];
