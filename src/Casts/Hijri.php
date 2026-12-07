<?php

declare(strict_types=1);

namespace Arabikit\Hijri\Casts;

use Arabikit\Hijri\HijriDate;
use Arabikit\Hijri\UmmAlQura;
use DateTimeInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Store the Gregorian date, read it as a HijriDate.
 *
 *     protected function casts(): array
 *     {
 *         return ['ordered_at' => Hijri::class];
 *     }
 *
 * @implements CastsAttributes<HijriDate, HijriDate|DateTimeInterface|string>
 */
final class Hijri implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?HijriDate
    {
        return $value === null ? null : UmmAlQura::toHijri((string) $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return match (true) {
            $value instanceof HijriDate => $value->toGregorian()->toDateString(),
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_string($value) => UmmAlQura::toHijri($value)->toGregorian()->toDateString(),
            default => throw new InvalidArgumentException("Cannot store [{$key}]: pass a HijriDate, a DateTimeInterface or a date string."),
        };
    }
}
