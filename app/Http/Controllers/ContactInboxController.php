<?php

namespace App\Http\Controllers;

use App\Models\ContactSubmission;
use App\Models\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class ContactInboxController extends Controller
{
    public function index(Site $site): Response
    {
        Gate::authorize('view', $site);

        $submissions = $site->contactSubmissions()->latest('id')->paginate(15, [
            'id', 'page_title', 'form_heading', 'name', 'email', 'message', 'created_at',
        ]);
        if ($submissions->isEmpty() && $submissions->currentPage() > 1) {
            return redirect($submissions->url($submissions->lastPage()));
        }

        $response = Inertia::render('sites/contact-inbox', [
            'site' => $site->only('id', 'name'),
            'submissions' => $submissions,
            // Only the owner can open this page.
            'notifications' => [
                'enabled' => $site->contact_notifications_enabled,
                'email' => $site->contact_notification_email,
                'verified' => $site->contact_notification_email_verified_at !== null,
                'accountEmail' => $site->user->email,
            ],
        ])->toResponse(request());

        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function destroy(Site $site, ContactSubmission $contactSubmission): RedirectResponse
    {
        Gate::authorize('update', $site);
        $contactSubmission->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Message deleted.']);

        return back(fallback: route('contact-inbox.index', $site));
    }
}
