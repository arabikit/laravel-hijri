<?php

declare(strict_types=1);

namespace Arabikit\Hijri;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use JsonSerializable;
use Stringable;

/**
 * A date in the Umm al-Qura (Hijri) calendar.
 *
 * Months are 1-12 with 1 = Muharram, days are 1-30. The length of a month is
 * whatever the Saudi Umm al-Qura calendar says it is, so it is read from
 * UmmAlQura, never assumed.
 */
final class HijriDate implements JsonSerializable, Stringable
{
    public const MONTHS_EN = [
        1 => 'Muharram', 'Safar', "Rabi' al-Awwal", "Rabi' al-Thani",
        'Jumada al-Ula', 'Jumada al-Akhirah', 'Rajab', "Sha'ban", 'Ramadan',
        'Shawwal', "Dhu al-Qi'dah", 'Dhu al-Hijjah',
    ];

    public const MONTHS_AR = [
        1 => 'محرم', 'صفر', 'ربيع الأول', 'ربيع الآخر', 'جمادى الأولى', 'جمادى الآخرة',
        'رجب', 'شعبان', 'رمضان', 'شوال', 'ذو القعدة', 'ذو الحجة',
    ];

    public function __construct(
        public readonly int $year,
        public readonly int $month,
        public readonly int $day,
    ) {
        if ($month < 1 || $month > 12) {
            throw new InvalidArgumentException("Hijri month must be 1-12, got {$month}.");
        }

        if ($day < 1 || $day > 30) {
            throw new InvalidArgumentException("Hijri day must be 1-30, got {$day}.");
        }
    }

    /** Accepts "1446-01-01", "1446-1-1", "01-01-1446" or "1/1/1446". */
    public static function fromString(string $value): self
    {
        $value = trim($value);

        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $value, $m)) {
            return new self((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        if (preg_match('/^(\d{1,2})-(\d{1,2})-(\d{4})$/', $value, $m)) {
            return new self((int) $m[3], (int) $m[2], (int) $m[1]);
        }

        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $value, $m)) {
            return new self((int) $m[3], (int) $m[2], (int) $m[1]);
        }

        throw new InvalidArgumentException("Cannot read [{$value}] as a Hijri date. Use YYYY-MM-DD, for example 1446-09-01.");
    }

    /** @param array<int, int>|array<string, int> $value */
    public static function fromArray(array $value): self
    {
        if (array_is_list($value)) {
            return new self((int) ($value[0] ?? 0), (int) ($value[1] ?? 0), (int) ($value[2] ?? 0));
        }

        return new self((int) ($value['year'] ?? 0), (int) ($value['month'] ?? 0), (int) ($value['day'] ?? 0));
    }

    public function toGregorian(): CarbonImmutable
    {
        return UmmAlQura::toGregorian($this->year, $this->month, $this->day);
    }

    public function monthLength(): int
    {
        return UmmAlQura::monthLength($this->year, $this->month);
    }

    public function isLastDayOfMonth(): bool
    {
        return $this->day === $this->monthLength();
    }

    public function monthName(string $locale = 'en'): string
    {
        return $locale === 'ar' ? self::MONTHS_AR[$this->month] : self::MONTHS_EN[$this->month];
    }

    public function equals(self $other): bool
    {
        return $this->year === $other->year && $this->month === $other->month && $this->day === $other->day;
    }

    public function toArray(): array
    {
        return ['year' => $this->year, 'month' => $this->month, 'day' => $this->day];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public function __toString(): string
    {
        return sprintf('%04d-%02d-%02d', $this->year, $this->month, $this->day);
    }

    public function toDateString(): string
    {
        return (string) $this;
    }
}
