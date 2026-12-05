<?php

namespace App\Providers;

use App\Contracts\Ai\IntentExtractor;
use App\Contracts\Ai\ReceiptReader;
use App\Domain\Assistant\RuleIntentExtractor;
use App\Domain\Assistant\TextReceiptReader;
use App\Domain\Tenancy\BusinessContext;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(BusinessContext::class);
        $this->app->bind(IntentExtractor::class, RuleIntentExtractor::class);
        $this->app->bind(ReceiptReader::class, TextReceiptReader::class);
    }

    public function boot(): void
    {
        RateLimiter::for('auth', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        ResetPassword::createUrlUsing(function (object $user, string $token): string {
            return url('/reset-password?token='.$token.'&email='.urlencode((string) $user->email));
        });
    }
}
