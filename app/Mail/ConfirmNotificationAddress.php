<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Sent to an address an owner typed, before anything else goes to it. */
class ConfirmNotificationAddress extends Mailable
{
    public function __construct(
        public string $siteName,
        public string $ownerEmail,
        public string $url,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Confirm this address for website messages');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.confirm-notification-address');
    }
}
