<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Plain text to the owner. Replying answers the visitor. */
class ContactNotification extends Mailable
{
    public function __construct(
        public string $siteName,
        public string $pageTitle,
        public string $visitorName,
        public string $visitorEmail,
        public string $body,
        public string $inboxUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address($this->visitorEmail)],
            subject: "New message from your website {$this->siteName}",
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.contact-notification');
    }
}
