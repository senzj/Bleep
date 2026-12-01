<?php

namespace App\Providers;

use App\Models\Bleep;
use App\Models\Comments;
use App\Models\User;
use App\Models\Visits;
use App\Policies\BleepPolicy;
use App\Policies\CommentsPolicy;
use App\Services\Bulletin\BulletinVisitor;
use App\Services\FollowContext;
use App\Services\GeoIpService;
use App\Services\Notifications\AccountSecurityAlerts;
use App\Services\System\ScheduleRunRecorder;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        Bleep::class => BleepPolicy::class,
        Comments::class => CommentsPolicy::class,
    ];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(FollowContext::class, function ($app) {
            return new FollowContext($app['auth']->user());
        });

        // The GeoIP reader is expensive to open, so reuse it for the request.
        $this->app->singleton(GeoIpService::class, fn (): GeoIpService => new GeoIpService);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('bulletin-posts', function (Request $request): array {
            $visitor = app(BulletinVisitor::class);
            $response = fn (Request $request, array $headers) => response()->json([
                'message' => 'You are posting too quickly. Please try again in a few minutes.',
            ], 429, $headers);

            return [
                Limit::perMinutes(10, 3)
                    ->by('bulletin-post:visitor:'.$visitor->hash($request))
                    ->response($response),
                Limit::perMinutes(10, 30)
                    ->by('bulletin-post:ip:'.$visitor->ipHash($request))
                    ->response($response),
            ];
        });

        RateLimiter::for('bulletin-edits', function (Request $request): array {
            $visitor = app(BulletinVisitor::class);
            $response = fn (Request $request, array $headers) => response()->json([
                'message' => 'You are making changes too quickly. Please try again in a moment.',
            ], 429, $headers);

            return [
                Limit::perMinute(20)
                    ->by('bulletin-edit:visitor:'.$visitor->hash($request))
                    ->response($response),
                Limit::perMinute(60)
                    ->by('bulletin-edit:ip:'.$visitor->ipHash($request))
                    ->response($response),
            ];
        });

        RateLimiter::for('bulletin-reactions', function (Request $request): array {
            $visitor = app(BulletinVisitor::class);
            $response = fn (Request $request, array $headers) => response()->json([
                'message' => 'You are reacting too quickly. Give it a moment.',
            ], 429, $headers);

            return [
                Limit::perMinute(60)
                    ->by('bulletin-reaction:visitor:'.$visitor->hash($request))
                    ->response($response),
                Limit::perMinute(240)
                    ->by('bulletin-reaction:ip:'.$visitor->ipHash($request))
                    ->response($response),
            ];
        });

        RateLimiter::for('bulletin-reports', function (Request $request): array {
            $visitor = app(BulletinVisitor::class);
            $response = fn (Request $request, array $headers) => response()->json([
                'message' => 'You are reporting too quickly. Please try again later.',
            ], 429, $headers);

            return [
                Limit::perMinute(5)
                    ->by('bulletin-report:visitor:'.$visitor->hash($request))
                    ->response($response),
                Limit::perMinute(20)
                    ->by('bulletin-report:ip:'.$visitor->ipHash($request))
                    ->response($response),
            ];
        });

        // Admin or Moderator Gate
        Gate::define('is_admin', function ($user) {
            return $user->hasAdminAccess();
        });

        // Keep the admin Schedule tab honest about what actually ran. The
        // recorder writes a small JSON file, so it works with any cache driver.
        Event::listen(ScheduledTaskFinished::class, function (ScheduledTaskFinished $event): void {
            app(ScheduleRunRecorder::class)->record($event->task, 'success', $event->runtime);
        });

        Event::listen(ScheduledTaskFailed::class, function (ScheduledTaskFailed $event): void {
            app(ScheduleRunRecorder::class)->record(
                $event->task,
                'failed',
                $event->runtime,
                $event->exception->getMessage(),
            );
        });

        Event::listen(ScheduledTaskSkipped::class, function (ScheduledTaskSkipped $event): void {
            app(ScheduleRunRecorder::class)->record($event->task, 'skipped');
        });

        // Account security notices ride on the auth events so every sign-in
        // path is covered, including the remembered-device middleware.
        Event::listen(Login::class, function (Login $event): void {
            if (! $event->user instanceof User) {
                return;
            }

            // Session restores also fire Login: a remember-me cookie can be
            // re-authenticated by any request, including a POST to a protected
            // endpoint after the session expired. Only the credentials form on
            // the sign-in route is a real sign-in.
            if (! request()->isMethod('POST') || ! request()->is('login')) {
                return;
            }

            app(AccountSecurityAlerts::class)->signedIn($event->user, request());
        });

        Event::listen(Logout::class, function (Logout $event): void {
            if ($event->user instanceof User) {
                app(AccountSecurityAlerts::class)->signedOut($event->user, request());
            }
        });

        // Records site visits ONLY for landing pages to avoid double logging
        Event::listen(RequestHandled::class, function (RequestHandled $event) {
            try {
                $req = $event->request;
                $path = $req->path();

                // Only track specific landing pages and entry points
                // Skip API routes, static assets, and non-GET requests
                $trackedPages = [
                    '/' => 'Homepage',                              // Home/feed
                    'bleeper/*' => 'Profile',                       // User profiles
                    'bleeps/*' => 'Post',                           // Individual post view
                ];

                // Check if route should be tracked
                $shouldTrack = false;
                foreach ($trackedPages as $pattern => $label) {
                    if ($this->pathMatches($path, $pattern)) {
                        $shouldTrack = true;
                        break;
                    }
                }

                // Skip if:
                // 1. Not a GET request
                // 2. Not a tracked page
                // 3. API routes
                // 4. Static assets
                if (! $shouldTrack || $req->method() !== 'GET' ||
                    str_starts_with($path, 'api/') ||
                    str_starts_with($path, 'admin/')) {
                    return;
                }

                $ua = $req->header('User-Agent') ?? '';

                // Basic platform detection
                $platform = 'Unknown';
                if (preg_match('/Windows NT/i', $ua)) {
                    $platform = 'Windows';
                } elseif (preg_match('/Mac OS X|Macintosh/i', $ua)) {
                    $platform = 'macOS';
                } elseif (preg_match('/Android/i', $ua)) {
                    $platform = 'Android';
                } elseif (preg_match('/iPhone|iPad|iPod/i', $ua)) {
                    $platform = 'iOS';
                } elseif (preg_match('/Linux/i', $ua)) {
                    $platform = 'Linux';
                }

                // Basic browser detection (order matters)
                $browser = 'Unknown';
                if (preg_match('/EdgA|Edg|Edge\/|Edge/i', $ua)) {
                    $browser = 'Edge';
                } elseif (preg_match('/OPR\/|Opera/i', $ua)) {
                    $browser = 'Opera';
                } elseif (preg_match('/CriOS\/|Chrome\/([0-9.]+)/i', $ua) && ! preg_match('/Edg|OPR|Opera/i', $ua)) {
                    $browser = 'Chrome';
                } elseif (preg_match('/Firefox\/([0-9.]+)/i', $ua)) {
                    $browser = 'Firefox';
                } elseif (preg_match('/MSIE |Trident\//i', $ua)) {
                    $browser = 'Internet Explorer';
                } elseif (preg_match('/Version\/([0-9.]+).*Safari/i', $ua) && ! preg_match('/Chrome|CriOS|Chromium/i', $ua)) {
                    $browser = 'Safari';
                }

                // Basic device type detection
                $device = 'Desktop';
                if (preg_match('/iPad|tablet|playbook|silk/i', $ua) && ! preg_match('/Mobile/i', $ua)) {
                    $device = 'Tablet';
                } elseif (preg_match('/Mobile|Android.*Mobile|iPhone|iPod|BlackBerry|IEMobile|Opera Mini|Windows Phone/i', $ua)) {
                    $device = 'Mobile';
                }

                // Track visit with user_id (null for anonymous/unregistered visitors)
                Visits::create([
                    'user_id' => Auth::id() ?? null,
                    'ip_address' => $req->ip() ?? '0.0.0.0',
                    'user_agent' => substr($ua, 0, 191),
                    'browser' => substr($browser, 0, 64),
                    'device' => substr($device, 0, 64),
                    'platform' => substr($platform, 0, 64),
                ]);
            } catch (\Throwable $e) {
                // swallow errors so site is not impacted
            }
        });
    }

    /**
     * Check if a path matches a pattern (supports wildcards)
     */
    private function pathMatches(string $path, string $pattern): bool
    {
        // Convert pattern to regex
        $pattern = str_replace('\*', '.*', preg_quote($pattern, '/'));

        return (bool) preg_match('/^'.$pattern.'$/', $path);
    }
}
