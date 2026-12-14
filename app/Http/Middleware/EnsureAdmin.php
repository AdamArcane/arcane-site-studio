<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdmin
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user?->is_admin === true, 404);

        // A passkey alone leaves password-only sign-in open, so require two-factor.
        if (! $user->hasEnabledTwoFactorAuthentication()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Turn on two-factor authentication to use the admin area.']);

            return to_route('security.edit');
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
