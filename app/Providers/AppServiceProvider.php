<?php

namespace App\Providers;

use App\CentreUser;
use App\Services\EnvWriter;
use App\View\Composers\PaymentsComposer;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot(): void
    {
        // Passport 12+ doesn't enable this by default
        Passport::enablePasswordGrant();

        // Passport 13 defaults to UUID client IDs; keep our integer IDs (PASSWORD_CLIENT)
        Passport::$clientUuids = false;

        // Fix for MySQL < v5.7.7 and MariaDB environs.
        // Recommended at https://laravel-news.com/laravel-5-4-key-too-long-error/
        Schema::defaultStringLength(191);

        Paginator::useBootstrap();

        // Needed because we're still serialising cookies!
        Passport::withCookieSerialization();

        View::composer('*', PaymentsComposer::class);

        // Gates
        Gate::define('take-developer-actions', static function () {
            // permit if the application is debugging
            return config('app.debug') === true;
        });

        Gate::define('collect-vouchers', static function (CentreUser $centreUser) {
            $centreId = session('CentreUserCurrentCentreId');

            if (! $centreId) {
                return false;
            }

            // is this user permitted to work on this can_collect centre?
            return $centreUser
                ->centres()
                ->where('centres.id', $centreId)
                ->where('centres.can_collect', true)
                ->exists();
        });
    }

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register(): void
    {
        $this->app->bind(EnvWriter::class, function () {
            return new EnvWriter(base_path('.env'));
        });
    }
}
