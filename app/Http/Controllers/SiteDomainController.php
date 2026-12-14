<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Models\SiteDomain;
use App\Publishing\CustomDomains;
use App\Publishing\Domains\DomainCheck;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class SiteDomainController extends Controller
{
    public function store(Request $request, Site $site): RedirectResponse
    {
        Gate::authorize('update', $site);
        $this->requireEnabled($site);
        $input = $request->validate(['hostname' => ['required', 'string', 'max:300']]);
        $hostname = CustomDomains::normalize($input['hostname']);

        if ($hostname === null) {
            throw ValidationException::withMessages(['hostname' => 'Enter a domain such as www.example.com.']);
        }
        if (CustomDomains::isReserved($hostname)) {
            throw ValidationException::withMessages(['hostname' => 'That address belongs to this service. Enter a domain you own.']);
        }

        DB::transaction(function () use ($site, $hostname): void {
            Site::query()->lockForUpdate()->findOrFail($site->id);
            if ($site->domain()->exists()) {
                throw ValidationException::withMessages(['hostname' => 'Disconnect the current domain first.']);
            }
            $site->domain()->forceCreate([
                'hostname' => $hostname,
                'status' => SiteDomain::PENDING,
                'token' => 'arcane-'.Str::random(32),
            ]);
        }, 3);

        return to_route('publications.index', $site);
    }

    public function check(Site $site, DomainCheck $check): RedirectResponse
    {
        Gate::authorize('update', $site);
        $this->requireEnabled($site);
        $domain = $site->domain()->firstOrFail();

        $check->run($domain);

        if ($domain->status === SiteDomain::ACTIVE && $domain->problem === null) {
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Domain connected.']);
        }

        return to_route('publications.index', $site);
    }

    /** Allowed even after custom domains are switched off for the website. */
    public function destroy(Site $site): RedirectResponse
    {
        Gate::authorize('update', $site);
        $providerIds = CustomDomains::providerIds([(int) $site->getKey()]);
        $site->domain()->delete();
        CustomDomains::release($providerIds);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Domain disconnected.']);

        return to_route('publications.index', $site);
    }

    private function requireEnabled(Site $site): void
    {
        abort_unless(CustomDomains::enabled() && $site->custom_domains_enabled, 404);
    }
}
