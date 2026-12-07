# Changelog

## 1.0.0 - 2026-12-07

First release.

- `UmmAlQura`: conversion between Gregorian and Umm al-Qura in both directions, month and year lengths, leap years, and `limits()` reporting the supported range as data.
- `HijriDate` value object with Arabic and English month names, parsing for year-first, day-first and slash forms, and month-length awareness.
- `Casts\Hijri` Eloquent cast: store Gregorian, read Hijri.
- `Rules\HijriDateRule` validation rule with optional year bounds, Arabic and English messages.
- `hijri:verify` artisan command comparing the bundled table with ext-intl.
- `bin/generate-umalqura.php` regenerates the table from ICU's `islamcal.cpp` and refuses a table whose years do not join up.
- 40 tests, 486 assertions. Conversion dates read from the Aladhan API with `calendarMethod=UAQ` on 7 December 2026.
