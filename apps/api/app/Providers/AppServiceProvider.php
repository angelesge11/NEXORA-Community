<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        if ($this->app->isProduction()) {
            // Generated URLs must use the public https address, not the internal host the proxy forwards.
            URL::forceRootUrl(config('app.url'));
            URL::forceScheme('https');
        }

        // Store and compare instants in UTC regardless of the database server's own time zone (a default local
        // PostgreSQL install uses the machine's zone, which would shift every event time by hours).
        config(['database.connections.pgsql.timezone' => 'UTC']);

        $this->configureRateLimiting();
    }

    /** Limits are read from config/ratelimits.php at request time so env changes take effect on restart. */
    private function configureRateLimiting(): void
    {
        $perIp = fn (string $key) => fn (Request $r) => Limit::perMinute(config("ratelimits.$key"))
            ->by('ip:'.$r->ip())
            ->response(fn (Request $req, array $h) => $this->tooManyRequests($req, $h));

        $perUser = fn (string $key) => fn (Request $r) => Limit::perMinute(config("ratelimits.$key"))
            ->by($r->user()?->getAuthIdentifier() ? 'user:'.$r->user()->getAuthIdentifier() : 'ip:'.$r->ip())
            ->response(fn (Request $req, array $h) => $this->tooManyRequests($req, $h));

        RateLimiter::for('api', $perIp('api'));
        RateLimiter::for('oauth-start', $perIp('oauth_start'));
        RateLimiter::for('oauth-callback', $perIp('oauth_callback'));
        RateLimiter::for('profile', $perUser('profile'));
        RateLimiter::for('game-accounts', $perUser('game_accounts'));
        RateLimiter::for('logout', $perUser('logout'));
        RateLimiter::for('registration', $perUser('registration'));
        RateLimiter::for('admin', $perUser('admin'));
    }

    /** JSON 429 for API clients; a browser mid-OAuth is sent back to the sign-in page instead of a raw JSON dead end. */
    private function tooManyRequests(Request $request, array $headers)
    {
        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json([
                'message' => 'Too many requests. Please slow down and try again shortly.',
                'code' => 'rate_limited',
                'retry_after' => (int) ($headers['Retry-After'] ?? 60),
            ], 429, $headers);
        }

        return redirect()->away(config('nexora.frontend_url').'/sign-in?error=rate_limited');
    }
}
