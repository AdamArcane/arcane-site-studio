<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\SiteDesign\SampleImages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class SampleImageController extends Controller
{
    /** A small preview in the website's current brand color. */
    public function show(Site $site, string $style): Response
    {
        Gate::authorize('view', $site);
        abort_unless(isset(SampleImages::STYLES[$style]), 404);

        return response(SampleImages::render($style, SampleImages::accent($site), 480, 300), 200, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(Request $request, Site $site): RedirectResponse|JsonResponse
    {
        Gate::authorize('update', $site);
        $input = $request->validate(['style' => ['required', 'string', Rule::in(array_keys(SampleImages::STYLES))]]);

        $image = SampleImages::ensure($site, $input['style']);

        if ($request->expectsJson()) {
            return response()->json([
                'id' => $image->id,
                'name' => $image->name,
                'archived' => false,
                'url' => route('site-media.show', [$site, $image], absolute: false),
            ], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $image->name.' added to your media library.']);

        return to_route('site-media.index', $site);
    }
}
