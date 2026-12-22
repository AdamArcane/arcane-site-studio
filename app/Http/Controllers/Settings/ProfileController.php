<?php

namespace App\Http\Controllers\Settings;

use App\Billing\Billing;
use App\Billing\InvoiceNinja\InvoiceNinjaBilling;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Publishing\CustomDomains;
use App\SiteDesign\SiteImageStorage;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Stripe\Exception\ApiErrorException;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $changed = $request->user()->isDirty(['name', 'email']);
        $request->user()->save();

        // Receipts go to the address Stripe has. A Stripe outage must not block the profile.
        if ($changed && Billing::configured() && $request->user()->hasStripeId()) {
            rescue(fn () => $request->user()->syncStripeCustomerDetails());
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();

        // Once someone has bought, or may be buying, keep the association until an
        // operator has verified cancellation and unlinking.
        if (InvoiceNinjaBilling::linked($user)
            && (Cache::has('billing-awaiting-'.$user->id) || ! app(InvoiceNinjaBilling::class)->neverBought($user))) {
            throw ValidationException::withMessages(['password' => 'Contact support to close your billing account before deleting your Studio account.']);
        }

        try {
            Billing::cancel($user, array_values($user->sites()->get()->all()));
        } catch (ApiErrorException $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'password' => 'Stripe could not cancel your subscriptions, so your account was not deleted. Try again.',
            ]);
        }

        $providerIds = CustomDomains::providerIds(array_values($user->sites()->pluck('id')->map(intval(...))->all()));

        Auth::logout();

        if ($user->delete()) {
            SiteImageStorage::purge($user->id);
            CustomDomains::release($providerIds);
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
