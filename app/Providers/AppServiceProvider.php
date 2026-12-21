<?php

namespace App\Providers;

use App\Models\User;
use App\Modules\Ai\Providers\AiProvider;
use App\Modules\Ai\Providers\AnthropicProvider;
use App\Modules\Ai\Providers\FakeAiProvider;
use App\Modules\Ai\Providers\NoAiProvider;
use App\Modules\Audit\AuditLogger;
use App\Modules\Audit\Listeners\AuthEventSubscriber;
use App\Modules\Courses\Video\BunnyStreamProvider;
use App\Modules\Courses\Video\FakeVideoProvider;
use App\Modules\Courses\Video\VideoProvider;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Authorization\ResourceScope;
use App\Modules\Identity\Models\PersonalAccessToken;
use App\Modules\Payments\Gateways\GatewayRegistry;
use App\Modules\Payments\Services\CommissionPolicy;
use App\Modules\Payments\Services\NoCommission;
use App\Modules\Platform\Services\PlatformSettings;
use App\Modules\Tenancy\DatabaseScope;
use App\Modules\Tenancy\Domains\CloudflareSslProvider;
use App\Modules\Tenancy\Domains\DnsResolver;
use App\Modules\Tenancy\Domains\NativeDnsResolver;
use App\Modules\Tenancy\Domains\NullSslProvider;
use App\Modules\Tenancy\Domains\SslProvider;
use App\Modules\Tenancy\HostZone;
use App\Modules\Tenancy\SessionScope;
use App\Modules\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One per request or job; Octane-style workers must reset these.
        $this->app->scoped(TenantContext::class);
        $this->app->scoped(DatabaseScope::class);
        $this->app->scoped(SessionScope::class);
        $this->app->scoped(Authorizer::class);
        $this->app->scoped(AuditLogger::class);
        $this->app->scoped(PlatformSettings::class);

        $this->app->bind(DnsResolver::class, NativeDnsResolver::class);
        $this->app->bind(VideoProvider::class, fn () => match (config('m3een.video.provider')) {
            'bunny' => new BunnyStreamProvider,
            default => new FakeVideoProvider,
        });

        // One instance per request, so tests can queue replies on the fake.
        $this->app->scoped(AiProvider::class, fn () => match (config('m3een.ai.provider')) {
            'anthropic' => new AnthropicProvider,
            'fake' => new FakeAiProvider,
            default => new NoAiProvider,
        });

        // No commission on student payments unless an agreement binds a policy.
        $this->app->bind(CommissionPolicy::class, fn () => app((string) config('m3een.payments.commission_policy', NoCommission::class)));
        $this->app->singleton(GatewayRegistry::class);

        $this->app->bind(SslProvider::class, fn () => match (config('m3een.domains.ssl_provider')) {
            'cloudflare' => new CloudflareSslProvider,
            default => new NullSslProvider,
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthorization();

        // Record ids are UUIDs; anything else is a 404 before it reaches the database.
        Route::patterns(array_fill_keys(['membership', 'assignment', 'branch', 'tenantId', 'domain', 'page', 'file'], '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}'));

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
        Event::subscribe(AuthEventSubscriber::class);
    }

    /**
     * Every permission in config/m3een/permissions.php becomes a gate, so
     * controllers can use $this->authorize('branches.manage', $scope) and
     * routes can use ->can('audit.view').
     */
    protected function configureAuthorization(): void
    {
        foreach (config('m3een.permissions') as $key => [$realm]) {
            Gate::define($key, function (User $user, ?ResourceScope $resource = null) use ($key, $realm) {
                $authorizer = app(Authorizer::class);

                if ($realm === 'platform') {
                    return HostZone::current() === HostZone::Admin && $authorizer->platformAllows($user, $key);
                }

                $context = app(TenantContext::class);

                return $authorizer->allows($context->membershipFor($user->id), $key, $resource);
            });
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
