<?php

namespace App\Support\Geo;

use App\Support\Geo\Console\GeoBackfillCommand;
use App\Support\Geo\Console\GeoSeedCommand;
use App\Support\Geo\View\GeoCitySelect;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Geo module: cities/countries of the former Yugoslavia. Drop-in; see docs/GEO.md. */
class GeoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/config.php', 'geo');
        $this->app->singleton(GeoService::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'geo');
        Blade::component('geo-city-select', GeoCitySelect::class);

        RateLimiter::for('geo', fn (Request $request) => Limit::perMinute(max(1, (int) config('geo.route.rate_limit_per_minute', 60)))->by('geo|'.$request->ip()));

        if (config('geo.route.enabled', true)) {
            Route::group([], __DIR__.'/routes.php');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([GeoSeedCommand::class, GeoBackfillCommand::class]);
        }
    }
}
