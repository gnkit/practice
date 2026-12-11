<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Diaries\WeekGenerator;
use PHPUnit\Framework\TestCase;

class WeekGeneratorTest extends TestCase
{
    private WeekGenerator $generator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->generator = new WeekGenerator;
    }

    public function test_one_day_period_is_a_single_week(): void
    {
        $this->assertSame(1, $this->generator->count('2026-01-19', '2026-01-19'));

        [$start, $end] = $this->generator->bounds('2026-01-19', '2026-01-19', 1);

        $this->assertSame('2026-01-19', $start->toDateString());
        $this->assertSame('2026-01-19', $end->toDateString());
    }

    public function test_exactly_seven_days_is_one_week(): void
    {
        $this->assertSame(1, $this->generator->count('2026-01-19', '2026-01-25'));

        [$start, $end] = $this->generator->bounds('2026-01-19', '2026-01-25', 1);

        $this->assertSame('2026-01-19', $start->toDateString());
        $this->assertSame('2026-01-25', $end->toDateString());
    }

    public function test_eight_days_is_two_weeks(): void
    {
        $this->assertSame(2, $this->generator->count('2026-01-19', '2026-01-26'));

        [$start, $end] = $this->generator->bounds('2026-01-19', '2026-01-26', 2);

        $this->assertSame('2026-01-26', $start->toDateString());
        $this->assertSame('2026-01-26', $end->toDateString());
    }

    public function test_fourteen_days_is_two_full_weeks(): void
    {
        $this->assertSame(2, $this->generator->count('2026-01-19', '2026-02-01'));

        [$start, $end] = $this->generator->bounds('2026-01-19', '2026-02-01', 2);

        $this->assertSame('2026-01-26', $start->toDateString());
        $this->assertSame('2026-02-01', $end->toDateString());
    }

    public function test_fifteen_days_is_three_weeks_and_the_last_is_clipped(): void
    {
        $this->assertSame(3, $this->generator->count('2026-01-19', '2026-02-02'));

        [$start, $end] = $this->generator->bounds('2026-01-19', '2026-02-02', 3);

        $this->assertSame('2026-02-02', $start->toDateString());
        $this->assertSame('2026-02-02', $end->toDateString());
    }

    public function test_leap_february(): void
    {
        $this->assertSame(5, $this->generator->count('2028-02-01', '2028-02-29'));

        [$start, $end] = $this->generator->bounds('2028-02-01', '2028-02-29', 5);

        $this->assertSame('2028-02-29', $start->toDateString());
        $this->assertSame('2028-02-29', $end->toDateString());
    }

    public function test_empty_period_has_no_weeks(): void
    {
        $this->assertSame(0, $this->generator->count('2026-02-01', '2026-01-01'));
    }

    public function test_next_monday_follows_the_legacy_rhythm(): void
    {
        $this->assertSame('2026-09-28', $this->generator->nextMondayStart('2026-09-25')->toDateString());
        $this->assertSame('2026-09-28', $this->generator->nextMondayStart('2026-09-27')->toDateString());
        $this->assertSame('2026-10-05', $this->generator->nextMondayStart('2026-09-28')->toDateString());
        $this->assertSame('2026-09-28', $this->generator->nextMondayStart('2026-09-24')->toDateString());
    }
}
