<?php

namespace App\Http\Controllers;

use App\Models\Site;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class ContactInboxController extends Controller
{
    public function index(Site $site): Response
    {
        Gate::authorize('view', $site);

        $response = Inertia::render('sites/contact-inbox', [
            'site' => $site->only('id', 'name'),
            'submissions' => $site->contactSubmissions()->latest('id')->paginate(15, [
                'id', 'page_title', 'form_heading', 'name', 'email', 'message', 'created_at',
            ]),
        ])->toResponse(request());

        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
