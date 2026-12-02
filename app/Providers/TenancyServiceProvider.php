<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\Tenancy\Context\RbacContextSwitcher;
use App\Support\Tenancy\Middleware\ConfigureCentralSessionCookie;
use App\Support\Tenancy\Middleware\ConfigureTenantSessionCookie;
use App\Support\Tenancy\Middleware\InitializeTenancyForMode;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use League\Flysystem\AwsS3V3\PortableVisibilityConverter;
use Stancl\JobPipeline\JobPipeline;
use Stancl\Tenancy\Events;
use Stancl\Tenancy\Jobs;
use Stancl\Tenancy\Listeners;
use Stancl\Tenancy\Middleware;

class TenancyServiceProvider extends ServiceProvider
{
    public static string $controllerNamespace = '';

    /**
     * @return array<class-string, list<mixed>>
     */
    public function events(): array
    {
        return [
            Events\CreatingTenant::class => [],
            // Tenant DB creation + migrations are explicitly orchestrated via
            // CreateTenantWithDatabaseAction + Resumable Tenant Migration Runner (erp:tenants-migrate).
            Events\TenantCreated::class => [],
            Events\SavingTenant::class => [],
            Events\TenantSaved::class => [],
            Events\UpdatingTenant::class => [],
            Events\TenantUpdated::class => [],
            Events\DeletingTenant::class => [],
            Events\TenantDeleted::class => [
                JobPipeline::make([
                    Jobs\DeleteDatabase::class,
                ])->send(function (Events\TenantDeleted $event) {
                    return $event->tenant;
                })->shouldBeQueued(false),
            ],

            Events\CreatingDomain::class => [],
            Events\DomainCreated::class => [],
            Events\SavingDomain::class => [],
            Events\DomainSaved::class => [],
            Events\UpdatingDomain::class => [],
            Events\DomainUpdated::class => [],
            Events\DeletingDomain::class => [],
            Events\DomainDeleted::class => [],

            Events\DatabaseCreated::class => [],
            Events\DatabaseMigrated::class => [],
            Events\DatabaseSeeded::class => [],
            Events\DatabaseRolledBack::class => [],
            Events\DatabaseDeleted::class => [],

            Events\InitializingTenancy::class => [],
            Events\TenancyInitialized::class => [
                Listeners\BootstrapTenancy::class,
            ],

            Events\EndingTenancy::class => [],
            Events\TenancyEnded::class => [
                Listeners\RevertToCentralContext::class,
            ],

            Events\BootstrappingTenancy::class => [],
            Events\TenancyBootstrapped::class => [
                function (Events\TenancyBootstrapped $event): void {
                    app(RbacContextSwitcher::class)->switchToTenant((string) $event->tenancy->tenant->getTenantKey());

                    if (
                        !app()->runningUnitTests()
                        && config('filesystems.disks.tenant_s3.driver') === 's3'
                        && (
                            !class_exists(PortableVisibilityConverter::class)
                            || empty(config('filesystems.disks.tenant_s3.bucket'))
                        )
                    ) {
                        Storage::set('tenant_s3', Storage::build([
                            'driver' => 'local',
                            'root' => storage_path('app/private/'.ltrim((string) config('filesystems.disks.tenant_s3.root'), '/')),
                            'visibility' => 'private',
                            'throw' => true,
                        ]));
                    }
                },
            ],
            Events\RevertingToCentralContext::class => [],
            Events\RevertedToCentralContext::class => [
                function (): void {
                    app(RbacContextSwitcher::class)->revertToCentral();
                },
            ],

            Events\SyncedResourceSaved::class => [
                Listeners\UpdateSyncedResource::class,
            ],

            Events\SyncedResourceChangedInForeignDatabase::class => [],
        ];
    }

    public function register(): void
    {
        $this->app->singleton(RbacContextSwitcher::class);
    }

    public function boot(): void
    {
        $this->bootEvents();
        $this->mapRoutes();
        $this->makeTenancyMiddlewareHighestPriority();
    }

    protected function bootEvents(): void
    {
        foreach ($this->events() as $event => $listeners) {
            foreach ($listeners as $listener) {
                if ($listener instanceof JobPipeline) {
                    $listener = $listener->toListener();
                }

                Event::listen($event, $listener);
            }
        }
    }

    protected function mapRoutes(): void
    {
        $this->app->booted(function (): void {
            if (file_exists(base_path('routes/tenant.php'))) {
                Route::namespace(static::$controllerNamespace)
                    ->group(base_path('routes/tenant.php'));
            }
        });
    }

    protected function makeTenancyMiddlewareHighestPriority(): void
    {
        $tenancyMiddleware = [
            // Safeguard #1: Ensure tenancy + strict session cookie names are ALWAYS
            // resolved before StartSession reads config('session.cookie').
            Middleware\PreventAccessFromCentralDomains::class,
            InitializeTenancyForMode::class,
            Middleware\InitializeTenancyByDomain::class,
            Middleware\InitializeTenancyBySubdomain::class,
            Middleware\InitializeTenancyByDomainOrSubdomain::class,
            Middleware\InitializeTenancyByPath::class,
            Middleware\InitializeTenancyByRequestData::class,
            ConfigureCentralSessionCookie::class,
            ConfigureTenantSessionCookie::class,
        ];

        /** @var Kernel $kernel */
        $kernel = $this->app[Kernel::class];

        // Put StartSession right after our tenancy & cookie middlewares in global priority.
        if (method_exists($kernel, 'prependToMiddlewarePriority')) {
            $kernel->prependToMiddlewarePriority(StartSession::class);
            foreach (array_reverse($tenancyMiddleware) as $middleware) {
                $kernel->prependToMiddlewarePriority($middleware);
            }
        }
    }
}
