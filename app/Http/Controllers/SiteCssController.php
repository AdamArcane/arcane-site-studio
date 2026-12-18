<?php

namespace App\Http\Controllers;

use App\Billing\Billing;
use App\Models\Page;
use App\Models\Site;
use App\Publishing\CustomCss;
use App\Publishing\PageRenderer;
use App\Rules\PuckDocument;
use App\SiteDesign\SiteDesign;
use Illuminate\Foundation\Vite;
use Illuminate\Foundation\ViteException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Inertia\Inertia;
use Inertia\Response;

class SiteCssController extends Controller
{
    public function edit(Site $site): Response
    {
        Gate::authorize('update', $site);

        return Inertia::render('sites/custom-css', [
            'site' => $site->only('id', 'name'),
            'css' => $site->custom_css ?? '',
            'allowed' => $site->hasPlusFeatures(),
            'upgrade' => Billing::offersUpgrade($site),
            'maxLength' => CustomCss::MAX_LENGTH,
            'pages' => $site->pages()->oldest('id')->get(['id', 'title']),
        ]);
    }

    public function update(Request $request, Site $site): RedirectResponse
    {
        Gate::authorize('update', $site);
        abort_unless($site->hasPlusFeatures(), 403);
        $input = $request->validate(
            ['css' => ['present', 'nullable', 'string', 'max:'.CustomCss::MAX_LENGTH]],
            attributes: ['css' => 'CSS'],
        );

        $site->custom_css = $input['css'];
        $site->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'CSS saved.']);

        return to_route('site-css.edit', $site);
    }

    /**
     * A draft page with the saved CSS, shown in a frame on the editor. It uses
     * the published page's markup and none of the dashboard's.
     */
    public function preview(Site $site, Page $page): HttpResponse
    {
        Gate::authorize('view', $page);

        $design = SiteDesign::forDocument($site, $page->content);
        $payload = [
            'badge' => null,
            'source' => null,
            'document' => PuckDocument::forPublication($page->content),
            'design' => $design,
        ];

        try {
            $aliases = SiteDesign::fontAliases($design['theme'], $payload['document']);
            $fonts = $aliases === [] ? new HtmlString('') : app(Vite::class)->fonts($aliases);
        } catch (ViteException $exception) {
            report($exception);
            $fonts = new HtmlString('');
        }

        return response()->view('published', [
            'title' => $page->title,
            'description' => null,
            'canonical' => route('site-css.preview', [$site, $page]),
            'fonts' => $fonts,
            'css' => $site->hasPlusFeatures() ? CustomCss::forStyleElement($site->custom_css) : null,
            'payload' => $payload,
            'html' => app(PageRenderer::class)->render($payload),
        ], 200, ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow']);
    }
}
