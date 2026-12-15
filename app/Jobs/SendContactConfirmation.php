<?php

namespace App\Jobs;

use App\Mail\ContactConfirmation;
use App\Models\ContactSubmission;
use App\Models\Site;
use App\Models\User;
use App\Publishing\PublicAddress;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Tell a visitor their message arrived. The send is claimed first and tried
 * once, so a retry or a mail failure can never email someone twice.
 */
class SendContactConfirmation implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public int $submissionId,
        public ?string $note = null,
        public ?string $signOff = null,
    ) {}

    public function handle(): void
    {
        $submission = ContactSubmission::query()->find($this->submissionId);
        $site = $submission === null ? null : Site::query()->whereKey($submission->getAttribute('site_id'))->first();
        if ($site === null || $site->isSuspended() || $site->live_publication_id === null || ! $site->hasPlusFeatures()) {
            return;
        }

        $email = (string) $submission->getAttribute('email');
        if (! $this->claim($site->user_id, $email)) {
            return;
        }

        $owner = $site->user;
        Mail::to($email)->send(new ContactConfirmation(
            siteName: (string) $site->getAttribute('name'),
            siteUrl: PublicAddress::for($site),
            note: $this->note,
            signOff: $this->signOff,
            replyToAddress: $owner->email_verified_at === null ? null : $owner->email,
        ));
    }

    /** Record this send if the account and the recipient are within their limits. */
    private function claim(int $userId, string $email): bool
    {
        $recipient = hash('sha256', Str::lower($email));
        $limits = (array) config('billing.confirmations');

        return DB::transaction(function () use ($userId, $recipient, $limits): bool {
            User::query()->whereKey($userId)->lockForUpdate()->firstOrFail();
            $sent = fn () => DB::table('contact_confirmations')->lockForUpdate();

            if ($sent()->where('contact_submission_id', $this->submissionId)->exists()
                || $sent()->where('recipient_hash', $recipient)->where('created_at', '>', now()->subDay())->count() >= $limits['per_recipient_per_day']
                || $sent()->where('user_id', $userId)->where('created_at', '>', now()->subDay())->count() >= $limits['per_day']
                || $sent()->where('user_id', $userId)->where('created_at', '>=', now()->utc()->startOfMonth())->count() >= $limits['per_month']) {
                return false;
            }

            return DB::table('contact_confirmations')->insert([
                'user_id' => $userId,
                'contact_submission_id' => $this->submissionId,
                'recipient_hash' => $recipient,
                'created_at' => now(),
            ]);
        }, 3);
    }
}
