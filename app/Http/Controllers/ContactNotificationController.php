<?php

namespace App\Http\Controllers;

use App\Mail\ConfirmNotificationAddress;
use App\Models\Site;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Throwable;

class ContactNotificationController extends Controller
{
    /** Confirmation emails one account can cause in a day, to any addresses. */
    private const CONFIRMATIONS_PER_DAY = 5;

    public function update(Request $request, Site $site): RedirectResponse
    {
        Gate::authorize('update', $site);
        $input = $request->validate([
            'enabled' => ['required', 'boolean'],
            'email' => ['nullable', 'string', 'email:rfc', 'max:254'],
        ]);
        $enabled = (bool) $input['enabled'];
        $email = Str::lower(trim((string) ($input['email'] ?? '')));
        // The account email is already verified, so it is stored as the default.
        $email = $email === '' || $email === Str::lower($site->user->email) ? null : $email;

        $changed = $email !== $site->contact_notification_email;
        $verifiedAt = $changed ? null : $site->contact_notification_email_verified_at;
        $confirm = $enabled && $email !== null && $verifiedAt === null;

        $site->forceFill([
            'contact_notifications_enabled' => $enabled,
            'contact_notification_email' => $email,
            'contact_notification_email_verified_at' => $verifiedAt,
        ])->save();

        if ($confirm) {
            $this->sendConfirmation($site, (string) $email);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $confirm
            ? 'Saved. Check that inbox for a confirmation link.'
            : 'Email settings saved.']);

        return back(fallback: route('contact-inbox.index', $site));
    }

    /** A button rather than the link itself confirms, so mail scanners cannot. */
    public function show(Request $request, Site $site, string $hash): View
    {
        $this->pending($site, $hash);

        return view('contact-notification-confirm', [
            'siteName' => (string) $site->getAttribute('name'),
            'email' => $site->contact_notification_email,
            'confirmed' => $site->contact_notification_email_verified_at !== null,
            'action' => $request->fullUrl(),
        ]);
    }

    public function confirm(Request $request, Site $site, string $hash): RedirectResponse
    {
        $this->pending($site, $hash);
        if ($site->contact_notification_email_verified_at === null) {
            $site->forceFill(['contact_notification_email_verified_at' => now()])->save();
        }

        return redirect()->to($request->fullUrl());
    }

    /** A link stops working once the website's chosen address changes. */
    private function pending(Site $site, string $hash): void
    {
        $email = $site->contact_notification_email;
        abort_if($email === null || ! hash_equals(hash('sha256', $email), $hash), 404);
    }

    private function sendConfirmation(Site $site, string $email): void
    {
        $key = "notification-confirmations:{$site->user_id}";
        if (RateLimiter::tooManyAttempts($key, self::CONFIRMATIONS_PER_DAY)) {
            throw ValidationException::withMessages(['email' => 'Too many confirmation emails today. Try again tomorrow.']);
        }
        RateLimiter::hit($key, 86400);

        try {
            Mail::to($email)->send(new ConfirmNotificationAddress(
                siteName: (string) $site->getAttribute('name'),
                ownerEmail: $site->user->email,
                url: URL::temporarySignedRoute('contact-notifications.confirm', now()->addDays(3), [
                    'site' => $site,
                    'hash' => hash('sha256', $email),
                ]),
            ));
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages(['email' => 'Saved, but the confirmation email could not be sent. Save again to retry.']);
        }
    }
}
