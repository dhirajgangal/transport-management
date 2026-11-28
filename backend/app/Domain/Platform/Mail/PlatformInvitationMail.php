<?php

namespace App\Domain\Platform\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Sent synchronously on purpose: queueing would store the link token in the jobs table.
 */
final class PlatformInvitationMail extends Mailable
{
    public function __construct(
        public readonly string $inviteeName,
        public readonly string $acceptUrl,
        public readonly string $expiresAtUtc,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'TransportPro platform access invitation');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.platform-invitation');
    }
}
