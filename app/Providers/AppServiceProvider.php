<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use App\Support\Permissions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // One gate per permission in config/workflows.json, so routes can say ->middleware('can:roles.manage')
        // and Blade can say @can('stock.verify'). Permissions come from the user's role, never from its name.
        foreach (Permissions::codes() as $permission) {
            Gate::define($permission, fn (User $user) => $user->hasPermission($permission));
        }

        // Sign-ins and sign-outs go into the transaction log (under the person, so their manager sees them too).
        Event::listen(Login::class, fn (Login $event) => Audit::record('auth.login', "{$event->user->name} signed in", subject: $event->user, by: $event->user));
        Event::listen(Logout::class, fn (Logout $event) => $event->user
            ? Audit::record('auth.logout', "{$event->user->name} signed out", subject: $event->user, by: $event->user) : null);
        Event::listen(Failed::class, fn (Failed $event) => Audit::record('auth.login_failed',
            'Failed sign-in for '.mb_substr((string) ($event->credentials['email'] ?? '?'), 0, 120), subject: $event->user, by: $event->user));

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
                    'access' => '/admin/access/',
                    'workflows' => '/admin/workflows/',
                    'logs' => '/admin/logs/',
                    'tasks' => '/tasks/',
                    'requests' => '/requests/',
                    'request' => '/requests/view/?id={id}',
                    'assets' => '/assets/',
                    'asset' => '/assets/view/?id={id}',
                ] : [
                    'home' => url('/'),
                    'dashboard' => url('/dashboard'),
                    'inventory' => url('/inventory'),
                    'item' => url('/inventory').'/{id}',
                    'access' => url('/admin/access'),
                    'workflows' => url('/admin/workflows'),
                    'logs' => url('/admin/logs'),
                    'tasks' => url('/tasks'),
                    'requests' => url('/requests'),
                    'request' => url('/requests').'/{id}',
                    'assets' => url('/assets'),
                    'asset' => url('/assets').'/{id}',
                ],
            ]);
        });

        // The home page's one-click "try as" cards: the sample team from the seeder data
        // (the same file the demo build and DatabaseSeeder read), with readable labels.
        View::composer('home', function ($view) {
            $roles = config('workflows.roles', []);
            $stations = Permissions::stations();
            $view->with('sampleTeam', array_map(fn (array $member) => [
                'name' => $member['name'],
                'email' => $member['email'],
                'label' => in_array($member['role'], ['manager', 'employee'], true) && $member['station']
                    ? ($stations[$member['station']] ?? '').' '.$roles[$member['role']]['label']
                    : ($member['role'] === 'employer' ? 'Owner (Employer)' : ($roles[$member['role']]['label'] ?? $member['role'])),
                'station' => $member['station'] ? ($stations[$member['station']] ?? null) : null,
            ], require database_path('seeders/data/team.php')));
        });
    }
}
