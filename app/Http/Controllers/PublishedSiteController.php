<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Models\SitePublication;
use App\Publishing\PublishingHost;
use App\Rules\PuckDocument;
use App\SiteDesign\SiteDesign;
use App\SiteDesign\SiteImageStorage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PublishedSiteController extends Controller
{
    public function home(Request $request, string $subdomain): Response
    {
        [, $publication] = $this->active($request, $subdomain);

        return $this->render($publication, $publication->snapshot['homepage'], $subdomain);
    }

    public function page(Request $request, string $subdomain, string $slug): Response
    {
        [, $publication] = $this->active($request, $subdomain);

        return $this->render($publication, $slug, $subdomain);
    }

    public function image(Request $request, string $subdomain, string $image): StreamedResponse
    {
        [$site, $publication] = $this->active($request, $subdomain);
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

    /** @return array{Site, SitePublication} */
    private function active(Request $request, string $subdomain): array
    {
        $domain = PublishingHost::domain();
        abort_unless($domain !== null && $request->getHost() === $subdomain.'.'.$domain, 404);

        $site = Site::query()->where('public_subdomain', $subdomain)
            ->whereNotNull('live_publication_id')->firstOrFail();
        $publication = $site->publications()->findOrFail($site->live_publication_id);

        return [$site, $publication];
    }

    private function render(SitePublication $publication, string $slug, string $subdomain): Response
    {
        $snapshot = $publication->snapshot;
        $pages = collect($snapshot['pages']);
        $page = $pages->firstWhere('slug', $slug);
        abort_if($page === null, 404);

        $images = array_map(fn (string $id) => [
            'id' => $id,
            'url' => '/_media/'.$id,
        ], SiteDesign::imageIds($page['document']));

        return response()->view('published', [
            'title' => $page['seo_title'] ?? "{$page['title']} · {$snapshot['name']}",
            'description' => $page['seo_description'] ?? null,
            'canonical' => PublishingHost::url($subdomain).($slug === $snapshot['homepage'] ? '' : $slug),
            'payload' => [
                'name' => $snapshot['name'],
                'navigation' => $pages->map(fn (array $item) => [
                    'title' => $item['title'],
                    'url' => $item['slug'] === $snapshot['homepage'] ? '/' : '/'.$item['slug'],
                    'current' => $item['slug'] === $slug,
                ])->all(),
                'document' => PuckDocument::forEditor($page['document']),
                'design' => ['theme' => $snapshot['theme'], 'images' => $images],
            ],
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
