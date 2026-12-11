<?php

declare(strict_types=1);

namespace App\Enums;

enum ImportBatchStatus: string
{
    case Queued = 'queued';
    case Previewed = 'previewed';
    case Processing = 'processing';
    case Committed = 'committed';
    case Failed = 'failed';
}
