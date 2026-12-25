<?php

namespace App\Providers;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;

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
        Schema::defaultStringLength(191);

        // Throttle Sanctum last_used_at writes (once per 5 min instead of every GET request).
        PersonalAccessToken::updating(function (PersonalAccessToken $token) {
            $dirty = array_keys($token->getDirty());
            $onlyLastUsed = count(array_diff($dirty, ['last_used_at', 'updated_at'])) === 0;
            if (! $onlyLastUsed) {
                return true;
            }

            $original = $token->getOriginal('last_used_at');
            if ($original && now()->diffInSeconds($original) < 300) {
                return false;
            }

            return true;
        });
    }
}
