<?php

namespace App\Http\Controllers;

use App\Publishing\LivePublication;
use App\Publishing\PublishingHost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PublishedContactController extends Controller
{
    public function store(Request $request, string $subdomain, string $slug): JsonResponse
    {
        abort_unless($request->isJson(), 415);
        $origin = $request->headers->get('Origin');
        $publicUrl = PublishingHost::url($subdomain);
        abort_if($origin !== null && ($publicUrl === null || $origin !== rtrim($publicUrl, '/')), 403);

        DB::transaction(function () use ($request, $subdomain, $slug): void {
            [$site, $publication] = LivePublication::resolve($request, $subdomain, lock: true);
            $page = collect($publication->snapshot['pages'])->firstWhere('slug', $slug);
            abort_if($page === null, 404);

            $target = $request->validate([
                'publication' => ['required', 'integer', 'min:1'],
                'form' => ['required', 'string', 'max:100'],
            ]);
            abort_unless((int) $target['publication'] === $publication->id, 409);
            $sections = $page['document']['content'] ?? null;
            abort_unless(is_array($sections), 404);
            $form = collect($sections)->first(
                fn (array $section) => $section['type'] === 'ContactForm' && $section['props']['id'] === $target['form'],
            );
            abort_if($form === null, 404);

            if ($request->filled('website')) {
                return;
            }

            $input = $request->validate([
                'name' => ['required', 'string', 'max:120'],
                'email' => ['required', 'email:rfc', 'max:254'],
                'message' => ['required', 'string', 'max:4000'],
            ]);

            $site->contactSubmissions()->create($input + [
                'publication_id' => $publication->id,
                'page_title' => $page['title'],
                'form_heading' => $form['props']['heading'],
            ]);
        }, 3);

        return response()->json(['message' => 'Message received.'], 201)->header('Cache-Control', 'no-store');
    }
}
