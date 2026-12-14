<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiUsageRecord;
use App\Models\AppSetting;
use App\Models\Site;
use App\Models\User;
use App\Publishing\PublishingHost;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Read-only views across all accounts. Select fields explicitly: drafts,
 * website briefs, and contact messages stay out of the admin area.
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
            'search' => $search,
            'account' => $account === null ? null : User::query()->findOrFail($account)->only('id', 'email'),
            'websites' => Site::query()
                ->select(['id', 'user_id', 'name', 'public_subdomain', 'live_publication_id', 'created_at'])
                ->with('user:id,email')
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
                    'url' => $site->live_publication_id !== null && $site->public_subdomain !== null
                        ? PublishingHost::url($site->public_subdomain)
                        : null,
                    'published' => $site->live_publication_id !== null,
                    'last_published_at' => $site->getAttribute('last_published_at'),
                    'created_at' => $site->getAttribute('created_at'),
                    'tokens' => (int) $site->getAttribute('input_tokens') + (int) $site->getAttribute('output_tokens'),
                ]),
        ]);
    }

    private function search(Request $request): string
    {
        return trim((string) ($request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? ''));
    }

    public function settings(): Response
    {
        return Inertia::render('admin/settings', [
            'registrationEnabled' => AppSetting::current()->registration_enabled,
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
}
