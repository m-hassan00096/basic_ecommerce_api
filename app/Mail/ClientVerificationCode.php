<?php

namespace App\Mail;

use App\Enums\ClientOtpPurpose;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class ClientVerificationCode extends Mailable
{
    public function __construct(public readonly ClientOtpPurpose $purpose, public readonly string $code) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('clients.subject'));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.client-verification-code');
    }
}
