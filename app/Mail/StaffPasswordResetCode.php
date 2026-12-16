<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class StaffPasswordResetCode extends Mailable
{
    public function __construct(public readonly string $code) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('recovery.subject'));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.staff-password-reset');
    }
}
