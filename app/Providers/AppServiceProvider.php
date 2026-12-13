<?php

namespace App\Providers;

use App\Publishing\PublishingHost;
use App\SiteGeneration\OpenAiSiteGenerator;
use App\SiteGeneration\SiteGenerator;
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

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SiteGenerator::class, OpenAiSiteGenerator::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        Storage::extend('r2', function ($app, array $config) {
            // R2 does not accept S3 ACL headers; bucket access remains private.
            $config['options']['before_upload'] = static function (CommandInterface $command): void {
                unset($command['ACL']);
            };

            return $app['filesystem']->createS3Driver($config);
        });

        RateLimiter::for('published-contact', fn (Request $request) => Limit::perMinute(8)
            ->by($request->getHost().'|'.$request->ip()));

        Event::listen(function (RouteMatched $event): void {
            abort_if(
                PublishingHost::isCustomerHost($event->request->getHost()) && ! $event->route->named('published.*'),
                404,
            );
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
