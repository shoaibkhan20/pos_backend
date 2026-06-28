<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Only cap web requests. CLI (e.g. `artisan serve`) must not inherit a short
        // limit: on Windows PHP 8.2+, usleep in ServeCommand counts toward max_execution_time.
        if ($this->app->runningInConsole()) {
            return;
        }

        $maxExecutionTime = (int) config('app.max_execution_time', 120);

        if ($maxExecutionTime > 0 && function_exists('set_time_limit')) {
            @set_time_limit($maxExecutionTime);
        }
    }
}
