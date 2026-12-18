<?php

namespace App\Http\Middleware;

use App\Models\Site;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * An archived website is read-only until restored: only restoring and deleting it work.
 * Other accounts' websites pass through so the site policy still answers for them.
 */
class EnsureSiteNotArchived
{
    private const ALLOWED = ['sites.archive', 'sites.destroy'];

    public function handle(Request $request, Closure $next): Response
    {
        $site = $request->route('site');
        $site = $site instanceof Site ? $site : (is_scalar($site) ? Site::query()->find($site) : null);

        if ($site === null || $site->archived_at === null
            || (int) $site->user_id !== $request->user()?->id
            || in_array($request->route()?->getName(), self::ALLOWED, true)) {
            return $next($request);
        }

        abort_if($request->expectsJson(), 409, 'This website is archived. Restore it to make changes.');
        Inertia::flash('toast', ['type' => 'error', 'message' => 'This website is archived. Restore it to make changes.']);

        return redirect()->route('dashboard', ['archived' => 1]);
    }
}
