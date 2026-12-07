# laravel-hijri

Umm al-Qura dates for Laravel: convert both ways, cast an Eloquent column, validate a form field, and get the same answer ext-intl would give without requiring ext-intl.

[العربية](#بالعربي) | English

```bash
composer require arabikit/laravel-hijri
php artisan vendor:publish --tag=hijri-config
```

## Why another one

The package most projects install for this (`alkoumi/laravel-hijri-date`) has not shipped since November 2020 and has an open issue from 2025 reporting wrong conversions. A Hijri date that is wrong by a day is worse than no package: it is an order delivered on the wrong day, a booking on the wrong night.

So the design goal here is not features. It is an answer that can be checked:

- The month lengths are **ICU's table**, the same data ext-intl uses for its `islamic-umalqura` calendar. Not typed in by hand, not guessed from a formula.
- The table is generated from ICU's source by `bin/generate-umalqura.php`, which refuses to write a table whose years do not join up.
- Every test date comes from a source named in the test file.

## Convert

```php
use Arabikit\Hijri\UmmAlQura;
use Arabikit\Hijri\HijriDate;

UmmAlQura::toHijri('2024-03-11');        // HijriDate 1445-09-01, first day of Ramadan
UmmAlQura::toGregorian(1445, 10, 1);     // CarbonImmutable 2024-04-10, Eid al-Fitr
UmmAlQura::toGregorian(new HijriDate(1446, 1, 1));   // 2024-07-07

$date = UmmAlQura::toHijri(now());
$date->year; $date->month; $date->day;
$date->monthName();        // "Ramadan"
$date->monthName('ar');    // "رمضان"
$date->monthLength();      // 30
$date->isLastDayOfMonth(); // false
$date->toGregorian();      // CarbonImmutable
(string) $date;            // "1445-09-01"
```

`HijriDate::fromString()` accepts `1446-09-01`, `1446-9-1`, `01-09-1446` and `1/9/1446`, because the day-first form is what most Arabic forms actually send.

Month lengths are read, never assumed:

```php
UmmAlQura::monthLength(1446, 1);   // 29
UmmAlQura::yearLength(1446);       // 354
UmmAlQura::isLeapYear(1446);       // false, a leap Hijri year runs 355 days
```

A day a month does not have is refused instead of rolling into the next month:

```php
UmmAlQura::toGregorian(1446, 1, 30);
// InvalidArgumentException: Muharram 1446 AH has 29 days, so day 30 does not exist in it.
```

## Eloquent cast

Store Gregorian, read Hijri. The column stays a normal date column, so sorting, indexes and every existing query keep working.

```php
use Arabikit\Hijri\Casts\Hijri;

protected function casts(): array
{
    return ['ordered_at' => Hijri::class];
}

$order->ordered_at;            // HijriDate
$order->ordered_at->monthName('ar');
$order->ordered_at = new HijriDate(1446, 9, 1);   // saved as 2025-03-01
```

## Validation

```php
use Arabikit\Hijri\Rules\HijriDateRule;

$request->validate([
    'starts_on' => ['required', new HijriDateRule],
    'ends_on' => ['required', new HijriDateRule(1440, 1450)],   // optional year bounds
]);
```

It rejects `1446-13-01`, `tomorrow`, and `1446-01-30` (Muharram 1446 has 29 days). Messages are shipped in Arabic and English under the `hijri` namespace.

## Check it yourself

```bash
php artisan hijri:verify                      # 1343-1500 AH, every day
php artisan hijri:verify --from=1400 --to=1450 --sample=7
```

Where ext-intl is installed it walks the calendar day by day, compares the bundled table with ICU, and prints any difference. Where intl is missing it says so instead of pretending it checked.

```
$ php artisan hijri:verify
ext-intl is not loaded, so there is nothing to compare against here.
The table is ICU data (data/umalqura.php); bin/generate-umalqura.php rebuilds it from ICU source.
```

## Limits

These come from `UmmAlQura::limits()`, so they are the code's own answer and not a promise the docs made up.

| | |
| --- | --- |
| Supported Hijri years | 1300 to 1600 AH |
| Supported Gregorian range | 1882-11-12 to 2174-11-25 |
| Outside that range | falls back to the arithmetic (tabular) Islamic calendar, exactly as ICU does |
| ext-intl | not required; used only by `hijri:verify` as a cross-check |
| Table source | ICU `islamcal.cpp`, `UMALQURA_MONTHLENGTH` |

What that means in practice:

- **Inside the range the answer is the Saudi Umm al-Qura calendar.** That is the calendar Saudi Arabia uses for official dates, and it is what most Gulf apps mean by "Hijri". Morocco, Pakistan, Indonesia and Egypt can differ by a day around month starts because they rely on local sighting, not on Umm al-Qura. If your users are there, this package gives the Saudi answer, and the difference is real.
- **Outside the range the answer is arithmetic, not a decree.** 1200 AH or 1700 AH converts, round trips and stays monotonic, but no official Umm al-Qura table exists there. The range is reported in code so a UI can say "we do not have this year" instead of showing a confident wrong date.
- **No astronomical calculation and no API.** No moon model, no network call, no cache to go stale. Same input, same answer, offline.
- **Two dates I could not confirm.** Thirteen sample dates were checked against Aladhan's UAQ calendar (7 December 2026). Eleven match exactly, including every modern date in the list. Two differ by one day: 1 Rajab 1400 (this package: 1980-05-16, Aladhan: 1980-05-15) and 1 Muharram 1500 (2076-11-28 against 2076-11-27). This package follows ICU's table, so where ICU and Aladhan disagree it gives ICU's answer. `hijri:verify` is how you find out which one your own server agrees with.

## Data provenance

`data/umalqura.php` is generated, never edited:

```bash
curl -O https://raw.githubusercontent.com/unicode-org/icu/main/icu4c/source/i18n/islamcal.cpp
php bin/generate-umalqura.php islamcal.cpp
```

The generator reproduces ICU's `yearStart()` (a linear estimate plus ICU's own correction array) and verifies that every year ends where the next begins before it writes anything. If ICU updates its table, this is a two-command refresh.

## Tests

```bash
composer install && vendor/bin/phpunit
```

40 tests, 486 assertions. The conversion tests assert specific Gregorian dates read from the Aladhan API (`api.aladhan.com/v1/gToH` and `/hToG` with `calendarMethod=UAQ`) on 7 December 2026; the edge tests cover month boundaries, the last day of Dhu al-Hijjah, a 29-day month refusing day 30, leap years, the ends of the table, and round-tripping every seventh year plus twenty consecutive days across a year end.

## License

MIT

---

## بالعربي

تحويل التواريخ الهجرية (أم القرى) في Laravel: في الاتجاهين، مع cast لإيلوكوينت وقاعدة تحقق، وبنفس نتيجة ICU من غير ما تحتاج إضافة intl.

```bash
composer require arabikit/laravel-hijri
```

```php
use Arabikit\Hijri\UmmAlQura;

UmmAlQura::toHijri('2024-03-11');     // 1445-09-01، أول رمضان
UmmAlQura::toGregorian(1445, 10, 1);  // 2024-04-10، عيد الفطر
```

### ليه حزمة تانية

الحزمة المشهورة (`alkoumi/laravel-hijri-date`) آخر إصدار ليها نوفمبر 2020، وفي issue مفتوح من 2025 بيقول إن التحويل غلط. تاريخ هجري غلط بيوم أسوأ من مفيش حزمة: طلب بيتسلّم في يوم غلط.

فالهدف هنا مش الميزات، الهدف إجابة تقدر تتأكد منها:

- أطوال الشهور من **جدول ICU** نفسه، اللي إضافة intl بتستخدمه في تقويم `islamic-umalqura`. مش مكتوبة باليد ومش محسوبة بمعادلة.
- الجدول بيتولّد من مصدر ICU بسكربت `bin/generate-umalqura.php`، والسكربت بيرفض يكتب جدول فيه سنة مش متصلة باللي بعدها.
- كل تاريخ في الاختبارات مصدره مذكور في ملف الاختبار.

### الاستخدام

```php
$date = UmmAlQura::toHijri(now());
$date->monthName('ar');     // رمضان
$date->monthLength();       // 30
(string) $date;             // 1445-09-01
```

`HijriDate::fromString()` بيقبل `1446-09-01` و`1446-9-1` و`01-09-1446` و`1/9/1446`، لأن الفورمات العربية بتبعت اليوم الأول.

### الحدود

| | |
| --- | --- |
| السنوات المدعومة | 1300 إلى 1600 هجري |
| المدى الميلادي | 1882-11-12 إلى 2174-11-25 |
| خارج المدى | تحويل حسابي (التقويم الجدولي)، زي ما ICU بيعمل بالظبط |
| إضافة intl | مش مطلوبة، بتستخدم في `hijri:verify` للمقارنة بس |

- جوّه المدى الإجابة هي تقويم أم القرى السعودي. المغرب وباكستان وإندونيسيا ومصر ممكن يختلفوا بيوم في بداية الشهر لأنهم بيعتمدوا على الرؤية المحلية. الحزمة بترجّع الجواب السعودي، والفرق ده حقيقي.
- برّه المدى التحويل حسابي مش رسمي: بيدور ويرجّع نفس القيمة، بس مفيش جدول أم القرى رسمي هناك. المدى متاح في الكود (`UmmAlQura::limits()`) عشان الواجهة تقول "السنة دي مش متاحة" بدل ما تعرض تاريخ غلط بثقة.
- مفيش حساب فلكي ولا API ولا cache. نفس المدخل، نفس المخرج، وأوفلاين.

### التحقق

```bash
php artisan hijri:verify
```

لو intl متسطّبة، الأمر بيمشي على التقويم يوم بيوم ويقارن الجدول بـ ICU ويطبع أي فرق. لو مش موجودة، بيقول كده صريح بدل ما يدّعي إنه قارن.
