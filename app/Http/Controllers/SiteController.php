<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\SiteDesign\SiteImageStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SiteController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('dashboard', [
            'sites' => $request->user()->sites()
                ->select(['id', 'name'])
                ->withCount('pages')
                ->latest('id')
                ->paginate(24),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $attributes = $request->validate(['name' => ['required', 'string', 'max:120']]);

        $site = DB::transaction(function () use ($request, $attributes): Site {
            $site = $request->user()->sites()->create($attributes);
            $site->pages()->create([
                'title' => 'Home',
                'slug' => 'home',
                'content' => [
                    'root' => (object) [],
                    'content' => [[
                        'type' => 'Hero',
                        'props' => [
                            'id' => 'starter-hero',
                            'heading' => $site->name,
                            'body' => 'Introduce your business and tell visitors what you do.',
                        ],
                    ]],
                ],
            ]);

            return $site;
        });

        return to_route('sites.show', $site);
    }

    public function show(Site $site): Response
    {
        Gate::authorize('view', $site);

        return Inertia::render('sites/show', [
            'site' => $site->only('id', 'name'),
            'pages' => $site->pages()->select(['id', 'title', 'slug', 'seo_title', 'seo_description'])->oldest('id')->paginate(24),
        ]);
    }

    public function update(Request $request, Site $site): RedirectResponse
    {
        Gate::authorize('update', $site);
        $site->update($request->validate(['name' => ['required', 'string', 'max:120']]));

        return to_route('sites.show', $site);
    }

    public function destroy(Site $site): RedirectResponse
    {
        Gate::authorize('delete', $site);
        if ($site->delete()) {
            SiteImageStorage::purge($site->user_id, $site->id);
        }

        return to_route('dashboard');
    }
}
