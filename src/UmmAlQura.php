<?php

declare(strict_types=1);

namespace Arabikit\Hijri;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Conversion between the Gregorian and Umm al-Qura calendars.
 *
 * The month lengths in data/umalqura.php are ICU's, the same table ext-intl
 * uses for its "islamic-umalqura" calendar, so the answer here is the answer
 * ICU gives, without requiring ext-intl. Outside 1300-1600 AH, ICU falls back
 * to the arithmetic (tabular) Islamic calendar, and so does this class.
 */
final class UmmAlQura
{
    public const MIN_YEAR = 1300;
    public const MAX_YEAR = 1600;

    /** ICU's civil epoch: 1 Muharram 1 AH = JDN 1948440. */
    public const EPOCH = 1948440;

    /** @var array<int, array{0: int, 1: int}>|null */
    private static ?array $years = null;

    /**
     * The table holds ICU's own numbers: days since the Hijri epoch, not Julian
     * day numbers. They are converted to absolute Julian day numbers on load so
     * every comparison in this class is on one scale.
     *
     * @return array<int, array{0: int, 1: int}>
     */
    public static function years(): array
    {
        if (self::$years !== null) {
            return self::$years;
        }

        $raw = require __DIR__.'/../data/umalqura.php';
        $years = [];

        foreach ($raw as $year => $row) {
            $years[$year] = [$row[0] + self::EPOCH, $row[1]];
        }

        return self::$years = $years;
    }

    public static function inRange(int $year): bool
    {
        return $year >= self::MIN_YEAR && $year <= self::MAX_YEAR;
    }

    /**
     * What this package can and cannot do, as data, so the README and the site
     * read the limits from here instead of restating them.
     *
     * @return array<string, mixed>
     */
    public static function limits(): array
    {
        return [
            'min_year' => self::MIN_YEAR,
            'max_year' => self::MAX_YEAR,
            'min_date' => self::toGregorian(self::MIN_YEAR, 1, 1)->toDateString(),
            'max_date' => self::toGregorian(self::MAX_YEAR, 12, self::monthLength(self::MAX_YEAR, 12))->toDateString(),
            'outside_range' => 'tabular',
            'driver' => 'table',
            'table_source' => 'ICU islamcal.cpp UMALQURA_MONTHLENGTH',
        ];
    }

    public static function monthLength(int $year, int $month): int
    {
        if ($month < 1 || $month > 12) {
            throw new InvalidArgumentException("Hijri month must be 1-12, got {$month}.");
        }

        if (! self::inRange($year)) {
            return self::tabularMonthLength($year, $month);
        }

        $mask = self::years()[$year][1];

        return 29 + (($mask >> (11 - ($month - 1))) & 1);
    }

    public static function yearLength(int $year): int
    {
        $total = 0;

        for ($month = 1; $month <= 12; $month++) {
            $total += self::monthLength($year, $month);
        }

        return $total;
    }

    /** A Hijri year is a leap year when it runs 355 days, not 354. */
    public static function isLeapYear(int $year): bool
    {
        return self::yearLength($year) === 355;
    }

    public static function toHijri(DateTimeInterface|string $moment): HijriDate
    {
        return self::fromJdn(self::jdn($moment));
    }

    public static function toGregorian(HijriDate|int $year, ?int $month = null, ?int $day = null): CarbonImmutable
    {
        if ($year instanceof HijriDate) {
            return self::toGregorian($year->year, $year->month, $year->day);
        }

        if ($month === null || $day === null) {
            throw new InvalidArgumentException('Pass a HijriDate, or a year, month and day.');
        }

        if ($month < 1 || $month > 12 || $day < 1) {
            throw new InvalidArgumentException("{$year}-{$month}-{$day} is not a valid Hijri date.");
        }

        $length = self::monthLength($year, $month);

        if ($day > $length) {
            throw new InvalidArgumentException(sprintf(
                '%s %d AH has %d days, so day %d does not exist in it.',
                HijriDate::MONTHS_EN[$month], $year, $length, $day,
            ));
        }

        return self::jdnToGregorian(self::toJdn($year, $month, $day));
    }

    public static function toJdn(int $year, int $month, int $day): int
    {
        if (! self::inRange($year)) {
            return self::tabularToJdn($year, $month, $day);
        }

        $jdn = self::years()[$year][0];

        for ($m = 1; $m < $month; $m++) {
            $jdn += self::monthLength($year, $m);
        }

        return $jdn + $day - 1;
    }

    public static function fromJdn(int $jdn): HijriDate
    {
        $years = self::years();
        $first = $years[self::MIN_YEAR][0];
        $last = self::toJdn(self::MAX_YEAR, 12, self::monthLength(self::MAX_YEAR, 12));

        if ($jdn < $first || $jdn > $last) {
            return self::tabularFromJdn($jdn);
        }

        $year = self::yearForJdn($jdn);
        $remaining = $jdn - $years[$year][0];

        for ($month = 1; $month <= 12; $month++) {
            $length = self::monthLength($year, $month);

            if ($remaining < $length) {
                return new HijriDate($year, $month, $remaining + 1);
            }

            $remaining -= $length;
        }

        return new HijriDate($year, 12, $remaining + 1);
    }

    /** Julian day number of a Gregorian date. */
    public static function jdn(DateTimeInterface|string $moment): int
    {
        $date = $moment instanceof DateTimeInterface
            ? CarbonImmutable::instance($moment)
            : CarbonImmutable::parse($moment);

        return self::gregorianToJdn($date->year, $date->month, $date->day);
    }

    public static function gregorianToJdn(int $year, int $month, int $day): int
    {
        $a = intdiv(14 - $month, 12);
        $y = $year + 4800 - $a;
        $m = $month + 12 * $a - 3;

        return $day + intdiv(153 * $m + 2, 5) + 365 * $y + intdiv($y, 4) - intdiv($y, 100) + intdiv($y, 400) - 32045;
    }

    public static function jdnToGregorian(int $jdn): CarbonImmutable
    {
        // Fliegel and Van Flandern's conversion, the inverse of gregorianToJdn().
        $l = $jdn + 68569;
        $n = intdiv(4 * $l, 146097);
        $l -= intdiv(146097 * $n + 3, 4);
        $i = intdiv(4000 * ($l + 1), 1461001);
        $l = $l - intdiv(1461 * $i, 4) + 31;
        $j = intdiv(80 * $l, 2447);
        $day = $l - intdiv(2447 * $j, 80);
        $l = intdiv($j, 11);
        $month = $j + 2 - 12 * $l;
        $year = 100 * ($n - 49) + $i + $l;

        return CarbonImmutable::create($year, $month, $day, 0, 0, 0, 'UTC');
    }

    private static function yearForJdn(int $jdn): int
    {
        $low = self::MIN_YEAR;
        $high = self::MAX_YEAR;

        while ($low < $high) {
            $mid = intdiv($low + $high + 1, 2);

            if (self::years()[$mid][0] <= $jdn) {
                $low = $mid;
            } else {
                $high = $mid - 1;
            }
        }

        return $low;
    }

    // ---- arithmetic (tabular) calendar, used outside 1300-1600 AH, as ICU does ----

    private static function tabularYearStart(int $year): int
    {
        return ($year - 1) * 354 + intdiv(3 + 11 * $year, 30);
    }

    private static function tabularMonthLength(int $year, int $month): int
    {
        if ($month === 12 && (11 * $year + 14) % 30 < 11) {
            return 30;
        }

        return $month % 2 === 1 ? 30 : 29;
    }

    private static function tabularToJdn(int $year, int $month, int $day): int
    {
        $days = self::tabularYearStart($year);

        for ($m = 1; $m < $month; $m++) {
            $days += self::tabularMonthLength($year, $m);
        }

        return self::EPOCH + $days + $day - 1;
    }

    private static function tabularFromJdn(int $jdn): HijriDate
    {
        $days = $jdn - self::EPOCH;
        $year = intdiv($days * 30, 10631) + 1;

        while (self::tabularYearStart($year + 1) <= $days) {
            $year++;
        }

        while (self::tabularYearStart($year) > $days) {
            $year--;
        }

        $remaining = $days - self::tabularYearStart($year);

        for ($month = 1; $month <= 12; $month++) {
            $length = self::tabularMonthLength($year, $month);

            if ($remaining < $length) {
                return new HijriDate($year, $month, $remaining + 1);
            }

            $remaining -= $length;
        }

        return new HijriDate($year, 12, $remaining + 1);
    }
}
