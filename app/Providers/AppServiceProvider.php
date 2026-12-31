<?php

namespace App\Providers;

use App\Support\MailSettings;
use App\View\Composers\SiteComposer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Apply admin SMTP settings the first time mail is used in a request or job,
        // rather than on every boot, so a missing settings table never breaks start-up.
        $this->app->resolving('mail.manager', fn () => MailSettings::apply());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer([
            'components.layouts.site',
            'projects.index', 'projects.show',
            'articles.index', 'articles.show',
            'auth.login', 'auth.register', 'auth.forgot-password', 'auth.reset-password', 'auth.verify-email', 'auth.confirm-password',
            'account.dashboard', 'account.bookings.index', 'account.tickets.index', 'account.tickets.create', 'account.tickets.show',
            'explore',
            'pages.*',
            'welcome',
        ], SiteComposer::class);

        RateLimiter::for('enquiries', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('booking-track', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('chatbot', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('api-auth', fn (Request $request) => Limit::perMinute(6)->by($request->ip()));
        RateLimiter::for('api-content', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('tickets', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->id ?: $request->ip()));
    }
}
