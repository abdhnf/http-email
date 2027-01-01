<?php

namespace App\Providers;

use App\Auth\DashboardGuard;
use App\Auth\Permission;
use App\Http\Middleware\EnsureIdentityIsConfirmed;
use App\Http\Middleware\EnsureMiniAppSession;
use App\Http\Middleware\EnsureTwoFactorIsSetUp;
use App\Http\Middleware\RefuseMiniAppSession;
use App\Livewire\Compose;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Built like Laravel's own session guard (AuthManager::createSessionDriver).
        Auth::extend('dashboard', function (Application $app, string $name, array $config) {
            $guard = new DashboardGuard($name, Auth::createUserProvider($config['provider']), $app['session.store'], hashKey: $app['config']['app.key']);
            $guard->setCookieJar($app['cookie']);
            $guard->setDispatcher($app['events']);
            $guard->setRequest($app->refresh('request', $guard, 'setRequest'));
            $guard->setRememberDuration($config['remember']);

            return $guard;
        });

        // Every ability in the permission registry is granted by the user's role.
        Gate::before(function (User $user, string $ability) {
            return array_key_exists($ability, Permission::ALL) ? $user->hasPermission($ability) : null;
        });

        // Also for the actions of a page that was already open.
        Livewire::addPersistentMiddleware([RefuseMiniAppSession::class, EnsureMiniAppSession::class, EnsureTwoFactorIsSetUp::class, EnsureIdentityIsConfirmed::class]);

        // Livewire stops at 12 MB. Attachments may be larger; other uploads check their own, lower limit.
        config(['livewire.temporary_file_upload.rules' => ['required', 'file', 'max:'.intdiv(Compose::maxAttachmentBytes(), 1024)]]);

        // A stuck WebSocket server must not hold up the worker that stores new mail.
        config(['broadcasting.connections.reverb.client_options' => ['connect_timeout' => 2, 'timeout' => 5]]);

        // @invalid('form.name') on a field marks it invalid and links it to its <x-ui.error>.
        Blade::directive('invalid', fn (string $args) => '<?php echo \\App\\Support\\FieldError::attributes($errors->has('.explode(',', $args)[0]."), {$args}); ?>");

        RateLimiter::for('email-api', function (Request $request) {
            $key = $request->attributes->get('api_key');

            return Limit::perMinute((int) config('mailroute.api_rate_limit'))->by($key ? 'key:'.$key->id : 'ip:'.$request->ip());
        });
    }
}
