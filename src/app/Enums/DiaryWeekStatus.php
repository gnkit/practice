<?php

declare(strict_types=1);

namespace App\Enums;

enum DiaryWeekStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Checked = 'checked';
}
