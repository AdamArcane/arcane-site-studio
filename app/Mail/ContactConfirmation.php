<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Plain text, and nothing the visitor typed, so a form cannot be used to relay it. */
class ContactConfirmation extends Mailable
{
    public function __construct(
        public string $siteName,
        public string $siteUrl,
        public ?string $note,
        public ?string $signOff,
        public ?string $replyToAddress,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address((string) config('mail.from.address'), $this->siteName),
            replyTo: $this->replyToAddress === null ? [] : [new Address($this->replyToAddress)],
            subject: "We received your message - {$this->siteName}",
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.contact-confirmation');
    }
}
