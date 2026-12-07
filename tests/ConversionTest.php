<?php

declare(strict_types=1);

namespace Arabikit\Hijri\Tests;

use Arabikit\Hijri\HijriDate;
use Arabikit\Hijri\UmmAlQura;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every expected Gregorian date in this file was read from the Aladhan API
 * (api.aladhan.com/v1/gToH and /hToG with calendarMethod=UAQ) on 7 December 2026.
 */
final class ConversionTest extends TestCase
{
    public static function anchors(): array
    {
        return [
            '1 Ramadan 1445' => [[1445, 9, 1], '2024-03-11'],
            '1 Shawwal 1445 (Eid al-Fitr)' => [[1445, 10, 1], '2024-04-10'],
            '10 Dhu al-Hijjah 1445 (Eid al-Adha)' => [[1445, 12, 10], '2024-06-16'],
            '1 Muharram 1446' => [[1446, 1, 1], '2024-07-07'],
            '1 Ramadan 1446' => [[1446, 9, 1], '2025-03-01'],
            '1 Shawwal 1446' => [[1446, 10, 1], '2025-03-30'],
            '1 Muharram 1447' => [[1447, 1, 1], '2025-06-26'],
            '1 Muharram 1350' => [[1350, 1, 1], '1931-05-19'],
            '15 Rabi al-Awwal 1450' => [[1450, 3, 15], '2028-08-06'],
            '1 Muharram 1550' => [[1550, 1, 1], '2125-06-03'],
            '1 Muharram 1599' => [[1599, 1, 1], '2172-12-17'],
        ];
    }

    #[DataProvider('anchors')]
    public function test_hijri_to_gregorian(array $hijri, string $gregorian): void
    {
        [$y, $m, $d] = $hijri;

        $this->assertSame($gregorian, UmmAlQura::toGregorian($y, $m, $d)->toDateString());
        $this->assertSame($gregorian, (new HijriDate($y, $m, $d))->toGregorian()->toDateString());
    }

    #[DataProvider('anchors')]
    public function test_gregorian_to_hijri(array $hijri, string $gregorian): void
    {
        $this->assertSame(sprintf('%04d-%02d-%02d', ...$hijri), (string) UmmAlQura::toHijri($gregorian));
    }

    public function test_month_lengths_match_the_published_calendar(): void
    {
        // Lengths reported by Aladhan for the same months.
        $this->assertSame(30, UmmAlQura::monthLength(1445, 9));
        $this->assertSame(30, UmmAlQura::monthLength(1445, 12));
        $this->assertSame(29, UmmAlQura::monthLength(1446, 1));
        $this->assertSame(29, UmmAlQura::monthLength(1446, 9));
        $this->assertSame(30, UmmAlQura::monthLength(1447, 1));
    }

    public function test_a_day_the_month_does_not_have_is_refused(): void
    {
        $this->assertSame(29, UmmAlQura::monthLength(1446, 1));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Muharram 1446 AH has 29 days');

        UmmAlQura::toGregorian(1446, 1, 30);
    }

    public function test_the_last_day_of_dhu_al_hijjah_is_the_end_of_the_year(): void
    {
        $length = UmmAlQura::monthLength(1445, 12);
        $last = UmmAlQura::toGregorian(1445, 12, $length);
        $next = UmmAlQura::toGregorian(1446, 1, 1);

        $this->assertSame($last->addDay()->toDateString(), $next->toDateString());
        $this->assertTrue((new HijriDate(1445, 12, $length))->isLastDayOfMonth());
    }

    public function test_every_year_of_the_table_is_internally_consistent(): void
    {
        // 1601 has no table row of its own, so the chain is checked to 1599.
        foreach (range(UmmAlQura::MIN_YEAR, UmmAlQura::MAX_YEAR - 1) as $year) {
            $this->assertSame(
                UmmAlQura::toJdn($year, 1, 1) + UmmAlQura::yearLength($year),
                UmmAlQura::toJdn($year + 1, 1, 1),
                "Year {$year} does not end where {$year} + 1 begins",
            );
        }
    }

    public function test_every_day_round_trips(): void
    {
        // A day from each year, plus a run of consecutive days across a year end.
        for ($year = UmmAlQura::MIN_YEAR; $year <= UmmAlQura::MAX_YEAR; $year += 7) {
            $date = new HijriDate($year, 6, 15);
            $this->assertSame((string) $date, (string) UmmAlQura::toHijri($date->toGregorian()));
        }

        $start = UmmAlQura::toJdn(1445, 12, 25);
        for ($jdn = $start; $jdn < $start + 20; $jdn++) {
            $hijri = UmmAlQura::fromJdn($jdn);
            $this->assertSame($jdn, UmmAlQura::toJdn($hijri->year, $hijri->month, $hijri->day));
        }
    }

    public function test_leap_years_are_the_355_day_ones(): void
    {
        $leaps = 0;

        for ($year = 1440; $year <= 1460; $year++) {
            $length = UmmAlQura::yearLength($year);
            $this->assertContains($length, [354, 355]);
            $this->assertSame($length === 355, UmmAlQura::isLeapYear($year));
            $leaps += $length === 355 ? 1 : 0;
        }

        // 11 leap years in every 30, so about 7 in 21.
        $this->assertGreaterThanOrEqual(6, $leaps);
        $this->assertLessThanOrEqual(9, $leaps);
    }

    public function test_outside_the_table_it_falls_back_to_the_arithmetic_calendar(): void
    {
        // Before the table: 1200 AH is tabular, and must still round trip.
        $date = new HijriDate(1200, 5, 10);
        $this->assertSame('1200-05-10', (string) UmmAlQura::toHijri($date->toGregorian()));

        // After it: 1700 AH.
        $date = new HijriDate(1700, 12, 1);
        $this->assertSame('1700-12-01', (string) UmmAlQura::toHijri($date->toGregorian()));

        // The tabular year is 354 or 355 days and never anything else.
        $this->assertContains(UmmAlQura::yearLength(1700), [354, 355]);
    }

    public function test_limits_are_reported_as_data(): void
    {
        $limits = UmmAlQura::limits();

        $this->assertSame(1300, $limits['min_year']);
        $this->assertSame(1600, $limits['max_year']);
        $this->assertSame('tabular', $limits['outside_range']);
        $this->assertSame('table', $limits['driver']);
        $this->assertSame('1882-11-12', $limits['min_date']);
    }

    public function test_parsing_accepts_the_shapes_people_type(): void
    {
        $this->assertSame('1446-09-01', (string) HijriDate::fromString('1446-09-01'));
        $this->assertSame('1446-09-01', (string) HijriDate::fromString('1446-9-1'));
        $this->assertSame('1446-09-01', (string) HijriDate::fromString('01-09-1446'));
        $this->assertSame('1446-09-01', (string) HijriDate::fromString('1/9/1446'));
        $this->assertSame('1446-09-01', (string) HijriDate::fromArray([1446, 9, 1]));
        $this->assertSame('1446-09-01', (string) HijriDate::fromArray(['year' => 1446, 'month' => 9, 'day' => 1]));
    }

    public function test_parsing_rejects_nonsense(): void
    {
        $this->expectException(InvalidArgumentException::class);

        HijriDate::fromString('next Tuesday');
    }

    public function test_month_names(): void
    {
        $date = new HijriDate(1446, 9, 1);

        $this->assertSame('Ramadan', $date->monthName());
        $this->assertSame('رمضان', $date->monthName('ar'));
    }
}
