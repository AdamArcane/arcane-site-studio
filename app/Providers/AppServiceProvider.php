<?php

namespace App\Providers;

use App\Publishing\CustomDomains;
use App\Publishing\Domains\CloudflareDomainProvider;
use App\Publishing\Domains\DomainProvider;
use App\Publishing\Domains\ManualDomainProvider;
use App\Publishing\PublishingHost;
use App\SiteGeneration\OpenAiPageGenerator;
use App\SiteGeneration\PageGenerator;
use Aws\CommandInterface;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Cashier\Cashier;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PageGenerator::class, OpenAiPageGenerator::class);
        $this->app->bind(DomainProvider::class, fn (): DomainProvider => config('publishing.custom_domain_provider') === 'cloudflare'
            ? new CloudflareDomainProvider((string) config('publishing.cloudflare.token'), (string) config('publishing.cloudflare.zone'))
            : new ManualDomainProvider);

        // routes/stripe.php registers the one Cashier route this application uses.
        Cashier::ignoreRoutes();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        // Plus stays on while Stripe retries a failed renewal.
        Cashier::keepPastDueSubscriptionsActive();

        Storage::extend('r2', function ($app, array $config) {
            // R2 does not accept S3 ACL headers; bucket access remains private.
            $config['options']['before_upload'] = static function (CommandInterface $command): void {
                unset($command['ACL']);
            };

            return $app['filesystem']->createS3Driver($config);
        });

        RateLimiter::for('published-contact', fn (Request $request) => Limit::perMinute(8)
            ->by($request->getHost().'|'.$request->ip()));

        // Plan allowances apply only while Plus is for sale. This applies everywhere.
        RateLimiter::for('field-rewrite', fn (Request $request) => Limit::perMinute(15)
            ->by((string) $request->user()?->getAuthIdentifier()));

        Event::listen(function (RouteMatched $event): void {
            // With custom domains on, only the dashboard host reaches the dashboard.
            $host = $event->request->getHost();
            $public = PublishingHost::isCustomerHost($host)
                || (CustomDomains::enabled() && $host !== PublishingHost::dashboard());

            abort_if($public && ! $event->route->named('published.*'), 404);
        });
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
