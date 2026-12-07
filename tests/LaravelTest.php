<?php

declare(strict_types=1);

namespace Arabikit\Hijri\Tests;

use Arabikit\Hijri\Casts\Hijri;
use Arabikit\Hijri\HijriDate;
use Arabikit\Hijri\HijriServiceProvider;
use Arabikit\Hijri\Rules\HijriDateRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Orchestra\Testbench\TestCase;

final class LaravelTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [HijriServiceProvider::class];
    }

    public function test_the_rule_accepts_real_hijri_dates(): void
    {
        foreach (['1446-09-01', '01-09-1446', [1446, 9, 1]] as $value) {
            $v = Validator::make(['d' => $value], ['d' => [new HijriDateRule]]);
            $this->assertTrue($v->passes(), 'rejected '.json_encode($value));
        }
    }

    public function test_the_rule_rejects_a_day_the_month_does_not_have(): void
    {
        $v = Validator::make(['d' => '1446-01-30'], ['d' => [new HijriDateRule]]);

        $this->assertTrue($v->fails());
        $this->assertStringContainsString('Hijri', $v->errors()->first('d'));
    }

    public function test_the_rule_rejects_nonsense_and_out_of_range_years(): void
    {
        $this->assertTrue(Validator::make(['d' => 'tomorrow'], ['d' => [new HijriDateRule]])->fails());
        $this->assertTrue(Validator::make(['d' => '1446-13-01'], ['d' => [new HijriDateRule]])->fails());
        $this->assertTrue(Validator::make(['d' => '1446-09-01'], ['d' => [new HijriDateRule(1450, 1460)]])->fails());
        $this->assertTrue(Validator::make(['d' => '1446-09-01'], ['d' => [new HijriDateRule(1440, 1450)]])->passes());
    }

    public function test_the_rule_speaks_arabic(): void
    {
        $this->app->setLocale('ar');

        $v = Validator::make(['d' => 'nope'], ['d' => [new HijriDateRule]]);

        $this->assertStringContainsString('هجريًا', $v->errors()->first('d'));
    }

    public function test_the_cast_reads_gregorian_and_returns_hijri(): void
    {
        $model = new class extends Model
        {
            protected $guarded = [];

            protected function casts(): array
            {
                return ['ordered_at' => Hijri::class];
            }
        };

        $model->setRawAttributes(['ordered_at' => '2024-03-11']);

        $this->assertInstanceOf(HijriDate::class, $model->ordered_at);
        $this->assertSame('1445-09-01', (string) $model->ordered_at);

        $model->ordered_at = new HijriDate(1445, 10, 1);
        $this->assertSame('2024-04-10', $model->getAttributes()['ordered_at']);

        $model->ordered_at = null;
        $this->assertNull($model->getAttributes()['ordered_at']);
    }

    public function test_the_verify_command_runs_without_intl(): void
    {
        $this->artisan('hijri:verify')
            ->expectsOutputToContain('ext-intl is not loaded')
            ->assertSuccessful();
    }

    public function test_the_config_is_publishable(): void
    {
        $this->assertSame('en', config('hijri.locale'));
        $this->assertArrayHasKey('hijri-config', \Illuminate\Support\ServiceProvider::$publishGroups);
    }
}
