<?php

namespace App\Providers;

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
        // Every page gets $alcea: whether it is the static browser demo, and the links the
        // scripts need. The demo:build command flips alcea.demo on and uses folder-style links.
        View::composer('*', function ($view) {
            $demo = (bool) config('alcea.demo', false);

            $view->with('alcea', [
                'demo' => $demo,
                'links' => $demo ? [
                    'home' => '/',
                    'dashboard' => '/dashboard/',
                    'inventory' => '/inventory/',
                    'item' => '/inventory/item/?id={id}',
                ] : [
                    'home' => url('/'),
                    'dashboard' => url('/dashboard'),
                    'inventory' => url('/inventory'),
                    'item' => url('/inventory').'/{id}',
                ],
            ]);
        });
    }
}
