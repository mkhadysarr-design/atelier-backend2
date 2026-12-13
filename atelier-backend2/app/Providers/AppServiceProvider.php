<?php

namespace App\Providers;

use App\Support\Alertes;
use Illuminate\Support\Facades\View;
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
        View::composer('layouts.app', function ($view) {
            if (auth()->check()) {
                $view->with('alertesMenu', Alertes::pourUtilisateur(auth()->user()));
            }
        });
    }
}
