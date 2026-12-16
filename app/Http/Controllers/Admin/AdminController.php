<?php

namespace App\Http\Controllers\Admin;

use App\Billing\Billing;
use App\Http\Controllers\Controller;
use App\Models\AiUsageRecord;
use App\Models\AppSetting;
use App\Models\Site;
use App\Models\User;
use App\Publishing\CustomDomains;
use App\Publishing\PublishingHost;
use App\SiteGeneration\ModelCatalogue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Views across all accounts, plus operator controls. Select fields explicitly:
 * drafts, website briefs, and contact messages stay out of the admin area.
 */
class AdminController extends Controller
{
    public function usage(): Response
    {
        $rows = AiUsageRecord::query()->toBase()
            ->selectRaw('SUBSTR(created_at, 1, 7) AS month, operation, model, COUNT(*) AS calls')
            ->selectRaw('SUM(input_tokens) AS input_tokens, SUM(cached_input_tokens) AS cached_input_tokens, SUM(output_tokens) AS output_tokens')
            ->groupBy('month', 'operation', 'model')
            ->orderByDesc('month')->orderBy('operation')->orderBy('model')
            ->get()
            ->map(fn (object $row): array => [
                'month' => (string) $row->month,
                'operation' => (string) $row->operation,
                'model' => (string) $row->model,
                'calls' => (int) $row->calls,
                'input_tokens' => (int) $row->input_tokens,
                'cached_input_tokens' => (int) $row->cached_input_tokens,
                'output_tokens' => (int) $row->output_tokens,
            ]);

        return Inertia::render('admin/usage', [
            'totals' => [
                'accounts' => User::query()->count(),
                'websites' => Site::query()->count(),
                'published' => Site::query()->whereNotNull('live_publication_id')->count(),
            ],
            'usage' => $rows,
        ]);
    }

    public function accounts(Request $request): Response
    {
        $search = $this->search($request);

        return Inertia::render('admin/accounts', [
            'search' => $search,
            'accounts' => User::query()
                ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                    ->whereLike('name', "%{$search}%")->orWhereLike('email', "%{$search}%")))
                ->withCount('sites')
                ->withSum('aiUsage as input_tokens', 'input_tokens')
                ->withSum('aiUsage as output_tokens', 'output_tokens')
                ->latest('id')->paginate(25)->withQueryString()
                ->through(fn (User $user): array => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'verified' => $user->email_verified_at !== null,
                    'is_admin' => $user->is_admin,
                    'suspended' => $user->suspended_at !== null,
                    'created_at' => $user->created_at?->toIso8601String(),
                    'sites_count' => (int) $user->getAttribute('sites_count'),
                    'tokens' => (int) $user->getAttribute('input_tokens') + (int) $user->getAttribute('output_tokens'),
                ]),
        ]);
    }

    public function websites(Request $request): Response
    {
        $search = $this->search($request);
        $account = $request->integer('account') ?: null;

        return Inertia::render('admin/websites', [
            'customDomains' => CustomDomains::enabled(),
            'search' => $search,
            'account' => $account === null ? null : User::query()->findOrFail($account)->only('id', 'email'),
            'websites' => Site::query()
                ->select(['id', 'user_id', 'name', 'public_subdomain', 'live_publication_id', 'created_at', 'suspended_at', 'custom_domains_enabled'])
                ->with('user:id,email,suspended_at', 'user.subscriptions', 'domain:id,site_id,hostname,status')
                ->when($account !== null, fn (Builder $query) => $query->where('user_id', $account))
                ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                    ->whereLike('name', "%{$search}%")
                    ->orWhereLike('public_subdomain', "%{$search}%")
                    ->orWhereHas('user', fn (Builder $owner) => $owner->whereLike('email', "%{$search}%"))))
                ->withMax('publications as last_published_at', 'created_at')
                ->withSum('aiUsage as input_tokens', 'input_tokens')
                ->withSum('aiUsage as output_tokens', 'output_tokens')
                ->latest('id')->paginate(25)->withQueryString()
                ->through(fn (Site $site): array => [
                    'id' => (int) $site->getKey(),
                    'name' => (string) $site->getAttribute('name'),
                    'owner' => $site->user->email,
                    'subdomain' => $site->public_subdomain,
                    'url' => ! $site->isSuspended() && $site->live_publication_id !== null && $site->public_subdomain !== null
                        ? PublishingHost::url($site->public_subdomain)
                        : null,
                    'custom_domains' => $site->custom_domains_enabled,
                    'paid' => Billing::subscription($site) !== null,
                    'hostname' => $site->domain?->hostname,
                    'published' => $site->live_publication_id !== null,
                    'suspended' => $site->suspended_at !== null,
                    'owner_suspended' => $site->user->suspended_at !== null,
                    'last_published_at' => $site->getAttribute('last_published_at'),
                    'created_at' => $site->getAttribute('created_at'),
                    'tokens' => (int) $site->getAttribute('input_tokens') + (int) $site->getAttribute('output_tokens'),
                ]),
        ]);
    }

    public function suspendAccount(Request $request, User $user): RedirectResponse
    {
        // Also stops admins locking themselves out. Revoke admin access first.
        abort_if($user->is_admin, 403);
        $suspended = $this->suspended($request);
        $user->forceFill(['suspended_at' => $suspended ? $user->suspended_at ?? now() : null])->save();

        return $this->suspensionChanged($request, 'account', $user->id, $suspended);
    }

    public function suspendWebsite(Request $request, Site $site): RedirectResponse
    {
        $suspended = $this->suspended($request);
        $site->forceFill(['suspended_at' => $suspended ? $site->suspended_at ?? now() : null])->save();

        return $this->suspensionChanged($request, 'website', (int) $site->getKey(), $suspended);
    }

    public function customDomains(Request $request, Site $site): RedirectResponse
    {
        abort_unless(CustomDomains::enabled(), 404);
        $enabled = (bool) $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        $site->forceFill(['custom_domains_enabled' => $enabled])->save();
        Log::info('Custom domains changed.', ['admin_id' => $request->user()?->id, 'site_id' => $site->getKey(), 'enabled' => $enabled]);
        Inertia::flash('toast', ['type' => 'success', 'message' => $enabled ? 'Plus granted.' : 'Plus grant removed.']);

        return back(fallback: route('admin.websites'));
    }

    private function suspended(Request $request): bool
    {
        $request->validate(['suspended' => ['required', 'boolean']]);

        return $request->boolean('suspended');
    }

    private function suspensionChanged(Request $request, string $type, int $id, bool $suspended): RedirectResponse
    {
        Log::info('Suspension changed.', [
            'admin_id' => $request->user()?->id,
            'type' => $type,
            'id' => $id,
            'suspended' => $suspended,
        ]);
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => ucfirst($type).($suspended ? ' suspended.' : ' reinstated.'),
        ]);

        return back(fallback: route("admin.{$type}s"));
    }

    private function search(Request $request): string
    {
        return trim((string) ($request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? ''));
    }

    public function settings(): Response
    {
        return Inertia::render('admin/settings', [
            'registrationEnabled' => AppSetting::current()->registration_enabled,
            'models' => [
                'page_model' => AppSetting::current()->page_model,
                'suggestion_model' => AppSetting::current()->suggestion_model,
            ],
            'availableModels' => AppSetting::availableModels(),
            'canRefreshModels' => filled(config('services.openai.key')),
            'defaultModels' => [
                'page_model' => config('services.openai.site_model'),
                'suggestion_model' => config('services.openai.rewrite_model'),
            ],
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate(['registration_enabled' => ['required', 'boolean']]);

        AppSetting::current()->update($data);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $data['registration_enabled'] ? 'Registration is open.' : 'Registration is closed.',
        ]);

        return to_route('admin.settings');
    }

    public function updateModels(Request $request): RedirectResponse
    {
        $settings = AppSetting::current();
        // A saved model stays valid after it leaves the list.
        $rules = fn (?string $saved): array => ['present', 'nullable', 'string', Rule::in([
            ...array_keys(AppSetting::availableModels()),
            ...array_filter([$saved]),
        ])];
        $data = $request->validate([
            'page_model' => $rules($settings->page_model),
            'suggestion_model' => $rules($settings->suggestion_model),
        ]);

        $settings->update($data);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'AI models saved.']);

        return to_route('admin.settings');
    }

    public function refreshModels(ModelCatalogue $catalogue): RedirectResponse
    {
        try {
            AppSetting::current()->update(['available_models' => $catalogue->fetch()]);
            $toast = ['type' => 'success', 'message' => 'Model list updated.'];
        } catch (Throwable $exception) {
            report($exception);
            $toast = ['type' => 'error', 'message' => 'Could not read the model list. The current list is unchanged.'];
        }

        Inertia::flash('toast', $toast);

        return to_route('admin.settings');
    }
}
