<?php

declare(strict_types=1);

namespace Arabikit\Hijri\Rules;

use Arabikit\Hijri\HijriDate;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use InvalidArgumentException;

/**
 * Accepts "1446-09-01" (year first), "01-09-1446" (day first) or [1446, 9, 1],
 * and rejects a day the month does not have.
 *
 *     'starts_on' => ['required', new HijriDateRule],
 */
final class HijriDateRule implements ValidationRule
{
    public function __construct(
        private readonly ?int $minYear = null,
        private readonly ?int $maxYear = null,
    ) {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            $date = match (true) {
                is_array($value) => HijriDate::fromArray($value),
                is_string($value) => HijriDate::fromString($value),
                $value instanceof HijriDate => $value,
                default => throw new InvalidArgumentException('not a date'),
            };
        } catch (InvalidArgumentException) {
            $fail(__('hijri::validation.date'));

            return;
        }

        if (($this->minYear !== null && $date->year < $this->minYear)
            || ($this->maxYear !== null && $date->year > $this->maxYear)) {
            $fail(__('hijri::validation.range'));

            return;
        }

        // 30 Safar in a 29-day year is the mistake a hand-written converter
        // lets through, so the month length is checked too.
        try {
            $date->toGregorian();
        } catch (InvalidArgumentException) {
            $fail(__('hijri::validation.date'));
        }
    }
}
