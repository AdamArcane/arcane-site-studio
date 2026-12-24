<?php

namespace App\Http\Middleware;

use App\Billing\AccountPlan;
use App\Billing\Billing;
use App\Billing\InvoiceNinja\InvoiceNinjaBilling;
use App\LegalDocuments;
use App\Models\AppSetting;
use App\Models\Site;
use App\Models\User;
use App\Publishing\PublicAddress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'registrationEnabled' => fn (): bool => AppSetting::current()->registration_enabled,
            'legalPages' => fn (): bool => LegalDocuments::available(),
            'billing' => fn (): bool => $request->user() !== null && Billing::visibleTo($request->user()),
            'planStatus' => fn (): ?array => $this->planStatus($request->user()),
            'umami' => fn (): ?array => $this->umami(),
            'sitePublication' => Inertia::always(function () use ($request): ?array {
                $site = $request->route('site');
                if (! $site instanceof Site || Gate::denies('view', $site)) {
                    return null;
                }

                $suspended = $site->suspended_at !== null;
                $published = ! $suspended && $site->live_publication_id !== null;

                return [
                    'published' => $published,
                    'suspended' => $suspended,
                    'url' => $published ? PublicAddress::for($site) : null,
                    'upgrade' => Billing::offersUpgrade($site),
                ];
            }),
        ];
    }

    /**
     * Where the sign-up and login pages report their views, if the operator set it up.
     *
     * @return array{scriptUrl: string, websiteId: string}|null
     */
    private function umami(): ?array
    {
        $scriptUrl = config('analytics.umami.script_url');
        $websiteId = config('analytics.umami.website_id');

        return $scriptUrl && $websiteId ? ['scriptUrl' => $scriptUrl, 'websiteId' => $websiteId] : null;
    }

    /**
     * The plan shown in the sidebar, for installations that sell account plans.
     *
     * @return array{plan: string, status: ?string, endsAt: ?string, canUpgrade: bool}|null
     */
    private function planStatus(?User $user): ?array
    {
        if ($user === null || ! AccountPlan::enabled() || ! Billing::visibleTo($user)) {
            return null;
        }

        $plan = AccountPlan::for($user);
        $subscription = InvoiceNinjaBilling::selected() ? InvoiceNinjaBilling::latest($user) : null;

        return [
            'plan' => $plan,
            'status' => $subscription?->status,
            'endsAt' => $plan === 'plus'
                ? ($subscription->paid_until ?? $user->account_plan_ends_at)?->toIso8601String()
                : null,
            'canUpgrade' => $plan === 'free'
                && (! InvoiceNinjaBilling::selected() || InvoiceNinjaBilling::acceptingOrders()),
        ];
    }
}
