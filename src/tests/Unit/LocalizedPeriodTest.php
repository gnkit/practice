<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\LocalizedPeriod;
use Illuminate\Support\Carbon;
use Tests\TestCase;

final class LocalizedPeriodTest extends TestCase
{
    public function test_verbal_dates_in_both_languages(): void
    {
        $this->assertSame(
            '9 желтоқсан 2025',
            LocalizedPeriod::date(Carbon::parse('2025-12-09'), 'kk'),
        );
        $this->assertSame(
            '9 декабря 2025',
            LocalizedPeriod::date(Carbon::parse('2025-12-09'), 'ru'),
        );
    }

    public function test_missing_date_renders_empty(): void
    {
        $this->assertSame('', LocalizedPeriod::date(null, 'kk'));
    }
}
