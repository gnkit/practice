<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\Diary;
use App\Models\DiaryReviewer;

/**
 * The capacity in which a user reviews a diary. It is derived from the
 * assignment tutor relation, not from the user's global roles: the assignment
 * tutor is the internal supervisor, every other reviewer is external.
 */
enum DiaryReviewerKind: string
{
    case Tutor = 'tutor';
    case External = 'external';

    public static function for(DiaryReviewer $reviewer, ?Diary $diary = null): self
    {
        $diary ??= $reviewer->diary;

        if ($diary === null) {
            return self::External;
        }

        $diary->loadMissing('assignment');

        return $reviewer->user_id === $diary->assignment?->tutor_id
            ? self::Tutor
            : self::External;
    }

    public function label(): string
    {
        return match ($this) {
            self::Tutor => __('messages.reviewer.tutor'),
            self::External => __('messages.reviewer.external'),
        };
    }
}
