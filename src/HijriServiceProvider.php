<?php

declare(strict_types=1);

namespace Arabikit\Hijri;

use Arabikit\Hijri\Console\VerifyCommand;
use Illuminate\Support\ServiceProvider;

final class HijriServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/hijri.php', 'hijri');
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'hijri');

        $this->publishes([
            __DIR__.'/../config/hijri.php' => config_path('hijri.php'),
        ], 'hijri-config');

        if ($this->app->runningInConsole()) {
            $this->commands([VerifyCommand::class]);
        }
    }
}
