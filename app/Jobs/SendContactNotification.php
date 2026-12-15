<?php

namespace App\Jobs;

use App\Mail\ContactNotification;
use App\Models\ContactSubmission;
use App\Models\Site;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Tell a website's owner, or the address they chose, about a new message. The send is claimed first and
 * tried once, so a retry or a mail failure can never email it twice.
 */
class SendContactNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $submissionId) {}

    public function handle(): void
    {
        $submission = ContactSubmission::query()->find($this->submissionId);
        $site = $submission === null ? null : Site::query()->whereKey($submission->getAttribute('site_id'))->first();
        $recipient = $site === null || $site->isSuspended() ? null : $site->contactNotificationRecipient();
        if ($recipient === null || ! $this->claim($site->user_id)) {
            return;
        }

        Mail::to($recipient)->send(new ContactNotification(
            siteName: (string) $site->getAttribute('name'),
            pageTitle: (string) $submission->getAttribute('page_title'),
            visitorName: (string) $submission->getAttribute('name'),
            visitorEmail: (string) $submission->getAttribute('email'),
            body: (string) $submission->getAttribute('message'),
            // A queued or published request has another host, so build from the dashboard's.
            inboxUrl: rtrim((string) config('app.url'), '/').route('contact-inbox.index', $site, absolute: false),
        ));
    }

    /** Record this send if the account is within its limits. */
    private function claim(int $userId): bool
    {
        $limits = (array) config('publishing.contact_notifications');

        return DB::transaction(function () use ($userId, $limits): bool {
            User::query()->whereKey($userId)->lockForUpdate()->firstOrFail();
            $sent = fn () => DB::table('contact_notifications')->lockForUpdate();

            if ($sent()->where('contact_submission_id', $this->submissionId)->exists()
                || $sent()->where('user_id', $userId)->where('created_at', '>', now()->subDay())->count() >= $limits['per_day']
                || $sent()->where('user_id', $userId)->where('created_at', '>=', now()->utc()->startOfMonth())->count() >= $limits['per_month']) {
                return false;
            }

            return DB::table('contact_notifications')->insert([
                'user_id' => $userId,
                'contact_submission_id' => $this->submissionId,
                'created_at' => now(),
            ]);
        }, 3);
    }
}
