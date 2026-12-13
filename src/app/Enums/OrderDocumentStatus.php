<?php

declare(strict_types=1);

namespace App\Enums;

enum OrderDocumentStatus: string
{
    case None = 'none';
    case Queued = 'queued';
    case Processing = 'processing';
    case Ready = 'ready';
    case Failed = 'failed';
}
