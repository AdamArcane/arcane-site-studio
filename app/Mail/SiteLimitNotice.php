<?php

namespace App\Mail;

use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Tells an owner over their website limit what will happen, or what just did. */
class SiteLimitNotice extends Mailable
{
    use Queueable;

    /** A null deadline means the other websites have been archived. */
    public function __construct(
        public ?CarbonInterface $deadline,
        public string $keptSiteName,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->deadline === null
            ? 'Your extra websites are now archived'
            : 'Choose which website to keep online');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.site-limit-notice');
    }
}
