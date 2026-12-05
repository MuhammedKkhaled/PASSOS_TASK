<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if ($this->app->environment('local') && class_exists(\Laravel\Telescope\TelescopeServiceProvider::class)) {
            $this->app->register(\Laravel\Telescope\TelescopeServiceProvider::class);
            $this->app->register(TelescopeServiceProvider::class);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        DB::whenQueryingForLongerThan(500, function (Connection $connection, QueryExecuted $query) {
            logger()->debug('Slow Query Detected', [
                'sql' => $query->sql,
                'bindings' => $query->bindings,
                'time' => $query->time,
            ]);
        });

        if ($this->app->environment('local')) {
            Model::preventLazyLoading();
        }

        $this->configureRateLimiting();
    }

    /**
     * Batch uploads are limited per device, so one device replaying a large
     * backlog cannot starve the others.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('readings-batch', fn (Request $request): Limit => Limit::perMinute(
            (int) config('ingestion.http.batch_requests_per_minute'),
        )->by('device:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }
}
