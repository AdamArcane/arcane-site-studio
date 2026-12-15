<?php

namespace App\Http\Controllers;

use App\Jobs\SendContactConfirmation;
use App\Jobs\SendContactNotification;
use App\Publishing\LivePublication;
use App\Publishing\PublishingHost;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Throwable;

class PublishedContactController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $slug = (string) $request->route('slug');
        abort_unless($request->isJson(), 415);
        $origin = $request->headers->get('Origin');
        abort_if($origin !== null && $origin !== PublishingHost::origin($request->getHost()), 403);

        DB::transaction(function () use ($request, $slug): void {
            [$site, $publication] = LivePublication::resolve($request, lock: true);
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

            $submission = $site->contactSubmissions()->create($input + [
                'publication_id' => $publication->id,
                'page_title' => $page['title'],
                'form_heading' => $form['props']['heading'],
            ]);

            $this->queueEmail(new SendContactNotification((int) $submission->getKey()));

            if (($form['props']['confirmation'] ?? false) === true && $site->hasPlusFeatures()) {
                $this->queueEmail(new SendContactConfirmation(
                    (int) $submission->getKey(),
                    $form['props']['confirmationMessage'] ?? null,
                    $form['props']['confirmationSignOff'] ?? null,
                ));
            }
        }, 3);

        return response()->json(['message' => 'Message received.'], 201)->header('Cache-Control', 'no-store');
    }

    /** The message is saved either way, so email trouble never reaches the visitor. */
    private function queueEmail(ShouldQueue $job): void
    {
        DB::afterCommit(function () use ($job): void {
            try {
                Bus::dispatch($job);
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }
}
