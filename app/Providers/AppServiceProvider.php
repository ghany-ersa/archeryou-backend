<?php

namespace App\Providers;

use App\Support\Phone;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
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
        // Per IP only, and generous: a whole club may sign up from one venue's Wi-Fi.
        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        // Phone numbers are guessable, so password attempts are capped per account and address.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(10)->by(
            (Phone::normalize($request->input('phone')) ?? mb_strtolower(json_encode($request->input('email')))).'|'.$request->ip()
        ));

        // Sync is batched and retried with backoff, so a healthy device never comes close.
        RateLimiter::for('sync', fn (Request $request) => Limit::perMinute(30)
            ->by($request->user()?->id ?: $request->ip()));

        // Online-first writes: one request per end. A full 12-end round plus a backlog flushed after
        // a signal gap fits easily; 429 is retried by the app with backoff.
        RateLimiter::for('writes', fn (Request $request) => Limit::perMinute(60)
            ->by($request->user()?->id ?: $request->ip()));

        // Training plans: generous for real use, a wall for a script filling the table.
        RateLimiter::for('templates', fn (Request $request) => Limit::perHour(20)
            ->by($request->user()?->id ?: $request->ip()));

        // Join codes are 6 characters; this keeps guessing one far slower than asking the coach.
        RateLimiter::for('club-code', fn (Request $request) => Limit::perMinute(10)
            ->by($request->user()?->id ?: $request->ip()));

        // Events are batched (up to 50) after each outbox flush.
        RateLimiter::for('events', fn (Request $request) => Limit::perMinute(30)
            ->by($request->user()?->id ?: $request->ip()));
    }
}
