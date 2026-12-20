<?php

namespace App\Providers;

use App\Models\User;
use App\Support\CateringLoginIdentity;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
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
        Gate::define('manage-catering-accounts', fn (User $user): bool => $user->catering_role === 'admin' && $user->catering_active);
        Gate::define('manage-catering-menu', fn (User $user): bool => $user->catering_role === 'admin' && $user->catering_active);

        RateLimiter::for('catering-login', function (Request $request): array {
            $identity = CateringLoginIdentity::credentials(CateringLoginIdentity::input($request));
            $accountId = $identity === [] ? null : User::query()->where($identity)->value('id');
            $key = $accountId === null ? 'contact:'.implode('|', $identity) : 'user:'.$accountId;
            $ip = $request->ip() ?? 'unknown';

            return [
                Limit::perMinute(30)->by('client:'.$ip),
                Limit::perMinute(6)->by('account-client:'.hash('sha256', $key.'|'.$ip)),
            ];
        });
    }
}
