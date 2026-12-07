<?php

declare(strict_types=1);

namespace Arabikit\Hijri\Console;

use Arabikit\Hijri\UmmAlQura;
use Illuminate\Console\Command;
use IntlCalendar;

/**
 * Compares the bundled Umm al-Qura table with ext-intl on the machine it runs
 * on. Where they agree, the package gives ICU's answer without needing ICU.
 * Where intl is missing, the command says so instead of pretending.
 */
final class VerifyCommand extends Command
{
    protected $signature = 'hijri:verify
        {--from=1343 : First Hijri year to check}
        {--to=1500 : Last Hijri year to check}
        {--sample=1 : Check every Nth day; 1 checks every day}';

    protected $description = 'Compare the bundled Umm al-Qura table with ext-intl';

    public function handle(): int
    {
        $from = (int) $this->option('from');
        $to = (int) $this->option('to');
        $sample = max(1, (int) $this->option('sample'));

        if (! class_exists(IntlCalendar::class)) {
            $this->warn('ext-intl is not loaded, so there is nothing to compare against here.');
            $this->line('The table is ICU data (data/umalqura.php); bin/generate-umalqura.php rebuilds it from ICU source.');

            return self::SUCCESS;
        }

        $checked = 0;
        $mismatches = [];

        $start = UmmAlQura::toJdn($from, 1, 1);
        $end = UmmAlQura::toJdn($to, 12, UmmAlQura::monthLength($to, 12));

        $calendar = IntlCalendar::createInstance(new \DateTimeZone('UTC'), 'en@calendar=islamic-umalqura');

        for ($jdn = $start; $jdn <= $end; $jdn += $sample) {
            $table = UmmAlQura::fromJdn($jdn);
            $gregorian = UmmAlQura::jdnToGregorian($jdn);

            $calendar->set($gregorian->year, $gregorian->month - 1, $gregorian->day, 0, 0, 0);

            $intl = sprintf('%04d-%02d-%02d',
                $calendar->get(IntlCalendar::FIELD_YEAR),
                $calendar->get(IntlCalendar::FIELD_MONTH) + 1,
                $calendar->get(IntlCalendar::FIELD_DAY_OF_MONTH),
            );

            $checked++;

            if ((string) $table !== $intl) {
                $mismatches[] = [$gregorian->toDateString(), (string) $table, $intl];
            }
        }

        $this->info("Checked {$checked} days from {$from} to {$to} AH.");

        if ($mismatches === []) {
            $this->info('The table and ext-intl agree on every one.');

            return self::SUCCESS;
        }

        $this->error(count($mismatches).' differences:');

        foreach (array_slice($mismatches, 0, 20) as [$date, $table, $intl]) {
            $this->line("  {$date}: table {$table}, intl {$intl}");
        }

        return self::FAILURE;
    }
}
