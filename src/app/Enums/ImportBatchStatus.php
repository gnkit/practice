<?php

declare(strict_types=1);

namespace App\Enums;

enum ImportBatchStatus: string
{
    case Previewed = 'previewed';
    case Processing = 'processing';
    case Committed = 'committed';
    case Failed = 'failed';
}
