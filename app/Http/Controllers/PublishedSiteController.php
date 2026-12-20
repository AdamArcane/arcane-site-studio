<?php

namespace App\Http\Controllers;

use App\Analytics\Analytics;
use App\Models\Site;
use App\Models\SiteDomain;
use App\Models\SitePublication;
use App\Publishing\CustomCss;
use App\Publishing\LivePublication;
use App\Publishing\PageRenderer;
use App\Publishing\PublicAddress;
use App\Rules\PuckDocument;
use App\SiteDesign\SiteDesign;
use App\SiteDesign\SiteImageStorage;
use Illuminate\Foundation\Vite;
use Illuminate\Foundation\ViteException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** @phpstan-import-type Snapshot from SitePublication */
class PublishedSiteController extends Controller
{
    // These read route parameters by name because custom domains have no subdomain.
    public function home(Request $request): Response
    {
        [$site, $publication] = LivePublication::resolve($request);

        return $this->render($site, $publication, $publication->snapshot['homepage']);
    }

    public function page(Request $request): Response
    {
        [$site, $publication] = LivePublication::resolve($request);

        return $this->render($site, $publication, (string) $request->route('slug'));
    }

    /**
     * Tells crawlers where the sitemap is, or keeps them out when the owner hides the website from search.
     * A hidden website still answers, so a crawler gets a clear refusal rather than an error.
     */
    public function robots(Request $request): Response
    {
        [$site, $publication] = LivePublication::resolve($request);
        $address = PublicAddress::for($site);

        $lines = ($publication->snapshot['seo']['hideFromSearch'] ?? false) || $address === null
            ? ['User-agent: *', 'Disallow: /']
            : ['User-agent: *', 'Allow: /', '', 'Sitemap: '.$address.'sitemap.xml'];

        return response(implode("\n", $lines)."\n", 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** Every published page at its canonical address. A hidden website has no sitemap. */
    public function sitemap(Request $request): Response
    {
        [$site, $publication] = LivePublication::resolve($request);
        $snapshot = $publication->snapshot;
        $address = PublicAddress::for($site);
        abort_if($address === null || ($snapshot['seo']['hideFromSearch'] ?? false), 404);

        $urls = collect($snapshot['pages'])
            ->map(fn (array $page) => $address.($page['slug'] === $snapshot['homepage'] ? '' : $page['slug']))
            // The homepage first, then pages in their saved order.
            ->sortBy(fn (string $url) => $url === $address ? 0 : 1)
            ->map(fn (string $url) => '  <url><loc>'.e($url, false).'</loc></url>')
            ->implode("\n");

        return response('<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n{$urls}\n</urlset>\n", 200, [
                'Content-Type' => 'application/xml; charset=UTF-8',
                'Cache-Control' => 'no-store',
            ]);
    }

    public function image(Request $request): StreamedResponse
    {
        $image = (string) $request->route('image');
        [$site, $publication] = LivePublication::resolve($request);
        $type = $publication->snapshot['images'][$image] ?? null;
        abort_if($type === null, 404);

        $disk = Storage::disk('site-media');
        $path = SiteImageStorage::path($site, $image);
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, $image, [
            'Content-Type' => $type,
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Answers the request this application makes to confirm a domain reaches it. */
    public function domainCheck(Request $request): Response
    {
        $token = SiteDomain::query()->where('claimed_hostname', $request->getHost())->value('token');
        abort_if(! is_string($token), 404);

        return response($token, 200, ['Content-Type' => 'text/plain', 'Cache-Control' => 'no-store']);
    }

    private function render(Site $site, SitePublication $publication, string $slug): Response
    {
        $snapshot = $publication->snapshot;
        $pages = collect($snapshot['pages']);
        $page = $pages->firstWhere('slug', $slug);
        abort_if($page === null, 404);

        $chrome = $snapshot['chrome'] ?? null;
        $navigation = $pages->map(fn (array $item) => [
            'title' => $item['title'],
            'url' => $item['slug'] === $snapshot['homepage'] ? '/' : '/'.$item['slug'],
            'current' => $item['slug'] === $slug,
            'header' => $item['show_in_header'] ?? true,
            'footer' => $item['show_in_footer'] ?? false,
        ])->all();
        $links = ['/' => '/'];
        foreach ($pages as $item) {
            $links['/'.$item['slug']] = $item['slug'] === $snapshot['homepage'] ? '/' : '/'.$item['slug'];
        }

        $images = array_map(fn (string $id) => [
            'id' => $id,
            'url' => '/_media/'.$id,
        ], SiteDesign::imageIds($page['document'], $chrome['logoId'] ?? null));

        $payload = [
            // Read on each visit, so upgrading removes it without republishing.
            'badge' => $site->hasPlusFeatures() ? null : config('app.url'),
            'source' => config('app.source_url'),
            'name' => $snapshot['name'],
            'navigation' => $navigation,
            'document' => PuckDocument::forEditor($page['document']),
            'design' => [
                'theme' => $snapshot['theme'],
                'pageLinks' => $links,
                'chrome' => ['name' => $snapshot['name'], 'settings' => $chrome, 'navigation' => $navigation],
                'images' => $images,
                'contact' => ['url' => '/_contact/'.$slug, 'publication' => $publication->id],
            ],
        ];

        $title = $page['seo_title'] ?? "{$page['title']} · {$snapshot['name']}";
        // A page's own search description wins; the website's covers pages without one.
        $description = filled($page['seo_description'] ?? null) ? $page['seo_description'] : ($snapshot['seo']['description'] ?? null);
        $address = PublicAddress::for($site);
        $canonical = $address.($slug === $snapshot['homepage'] ? '' : $slug);
        $hidden = (bool) ($snapshot['seo']['hideFromSearch'] ?? false);
        $shareImage = $this->publishedImage($snapshot, $snapshot['seo']['shareImageId'] ?? null);
        $request = request();
        // After the response is sent, so counting never slows or breaks the page.
        defer(fn () => Analytics::record($request, $site, $slug === $snapshot['homepage'] ? '/' : '/'.$slug));

        return response()->view('published', [
            'title' => $title,
            'description' => $description,
            'hidden' => $hidden,
            'favicon' => $this->publishedImage($snapshot, $snapshot['seo']['faviconId'] ?? null),
            // Link previews fetch from outside, so the image needs a full address.
            'share' => $address !== null && $shareImage !== null ? [
                'image' => $address.ltrim($shareImage['url'], '/'),
                'siteName' => $snapshot['name'],
            ] : null,
            'fonts' => $this->fonts($snapshot['theme'], $page['document']),
            'canonical' => $canonical,
            // Kept out of the payload: only the page's style element needs it.
            'css' => $site->hasPlusFeatures() ? CustomCss::forStyleElement($snapshot['css'] ?? null) : null,
            'payload' => $payload,
            'html' => app(PageRenderer::class)->render($payload),
        ], 200, ['Cache-Control' => 'no-store'] + ($hidden ? ['X-Robots-Tag' => 'noindex, nofollow'] : []));
    }

    /**
     * A settings image that this publication still holds, or null when none is chosen.
     *
     * @param  Snapshot  $snapshot
     * @return array{url: string, type: string}|null
     */
    private function publishedImage(array $snapshot, ?string $id): ?array
    {
        $type = $id === null ? null : ($snapshot['images'][$id] ?? null);

        return $type === null ? null : ['url' => '/_media/'.$id, 'type' => $type];
    }

    /**
     * Font links for the theme and the page's blocks. A missing font build must not take a published page down;
     * the page then falls back to the system stack named after each bundled font.
     *
     * @param  array<string, mixed>  $theme
     * @param  array<string, mixed>  $document
     */
    private function fonts(array $theme, array $document): HtmlString
    {
        $aliases = SiteDesign::fontAliases($theme, $document);
        if ($aliases === []) {
            return new HtmlString('');
        }

        try {
            return app(Vite::class)->fonts($aliases);
        } catch (ViteException $exception) {
            report($exception);

            return new HtmlString('');
        }
    }
}
