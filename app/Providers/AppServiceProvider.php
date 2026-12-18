<?php

namespace App\Providers;

use Anthropic\Client as AnthropicClient;
use App\Domain\FrontDesk\FrontDeskSource;
use App\Domain\FrontDesk\FrontDeskSourceResolver;
use App\Domain\SiteBuilder\ClaudeSiteContentGenerator;
use App\Domain\SiteBuilder\SiteContentGenerator;
use App\Domain\SiteBuilder\SitePrompts;
use App\Domain\Support\ClinicRegistry;
use App\Http\Middleware\AuthenticateAgentKey;
use App\Http\Middleware\AuthenticateApiKey;
use App\Models\User;
use App\Services\Sync\QueueHealthService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        require_once app_path('Support/helpers.php');

        // Single, request-scoped clinic identity map (multi-office source of truth).
        $this->app->scoped(ClinicRegistry::class);

        // AI Front Desk data source for this request (empty until a call platform is connected).
        $this->app->bind(FrontDeskSource::class, fn ($app) => $app->make(FrontDeskSourceResolver::class)->forRequest($app['request']));

        // AI Website Builder: site content comes from Claude (config/site_builder.php).
        $this->app->bind(SiteContentGenerator::class, fn ($app) => new ClaudeSiteContentGenerator(
            client: new AnthropicClient(apiKey: config('site_builder.api_key') ?: null),
            prompts: $app->make(SitePrompts::class),
            model: (string) config('site_builder.model'),
            maxTokens: (int) config('site_builder.max_tokens'),
            timeout: (float) config('site_builder.request_timeout'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Block migrate:fresh, migrate:reset, migrate:refresh, db:wipe in production.
        // Throws even when --force is passed — no agent or deploy script can bypass this.
        DB::prohibitDestructiveCommands($this->app->isProduction());

        // Grant all gates automatically to Super Admin
        Gate::before(function (User $user) {
            if ($user->isSuperAdmin()) {
                return true;
            }
        });

        // Gate specifically for user and access privilege management
        Gate::define('manage-users', function (User $user): bool {
            return $user->isSuperAdmin();
        });

        // Gate for checking module-level permissions
        Gate::define('access-module', function (User $user, string $module): bool {
            return $user->hasModuleAccess($module);
        });

        // Worker heartbeat for the Sync Manager's queue health check: proves a
        // sync worker is alive, whether it is taking a job or polling an empty queue.
        Queue::before(function (JobProcessing $event): void {
            if ($event->connectionName === config('sync.queue.connection')) {
                app(QueueHealthService::class)->recordWorkerAlive($event->job->resolveName());
            }
        });

        Queue::looping(function (Looping $event): void {
            if ($event->connectionName === config('sync.queue.connection')) {
                app(QueueHealthService::class)->recordWorkerAlive();
            }
        });

        // Web tracking beacon: public and unauthenticated, so it is capped per IP. A real
        // visitor sends a handful of events a minute; anything far above that is a script.
        RateLimiter::for('tracking', function (Request $request) {
            return Limit::perMinute((int) config('marketing.tracking.rate_limit', 120))
                ->by($request->ip())
                ->response(fn () => response()->json(['ok' => false], 429));
        });

        // Developer API: each key has its own per-minute allowance, set when it is issued.
        // Runs after AuthenticateApiKey, so the key is always on the request here.
        RateLimiter::for('developer-api', function (Request $request) {
            $key = $request->attributes->get(AuthenticateApiKey::ATTRIBUTE);

            return Limit::perMinute((int) ($key?->rate_limit_per_minute ?: config('developer_api.default_rate_limit')))
                ->by('api-key:'.($key?->id ?? $request->ip()))
                ->response(fn (Request $request, array $headers) => response()->json(
                    ['message' => 'Too many requests for this API key. Retry after '.($headers['Retry-After'] ?? 60).' seconds.'],
                    429,
                    $headers,
                ));
        });

        // Front Desk Agent API: per-key allowance, independent of the Developer API's limiter.
        RateLimiter::for('agent-api', function (Request $request) {
            $key = $request->attributes->get(AuthenticateAgentKey::ATTRIBUTE);

            return Limit::perMinute((int) ($key?->rate_limit_per_minute ?: config('front_desk_agent.default_rate_limit')))
                ->by('agent-key:'.($key?->id ?? $request->ip()))
                ->response(fn (Request $request, array $headers) => response()->json(
                    ['message' => 'Too many requests for this agent key. Retry after '.($headers['Retry-After'] ?? 60).' seconds.'],
                    429,
                    $headers,
                ));
        });
    }
}
