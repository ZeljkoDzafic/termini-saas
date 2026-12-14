<?php

declare(strict_types=1);

namespace App\Mail;

use App\Support\MailRotation\Concerns\HasMailPriority;
use App\Support\MailRotation\MessagePriority;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * T401 — jednokratni OTP kod za pacijentski login. `$code` je javno svojstvo namjerno (potrebno
 * testovima da uhvate poslati kod preko Mail::assertSent()), ali se NIGDJE ne loguje — Mailpit
 * (lokalni dev, docker-compose.yml) je jedino mjesto gdje se sadrzaj stvarno vidi.
 */
final class PatientOtpCodeMail extends Mailable
{
    use HasMailPriority;
    use Queueable, SerializesModels;

    public function __construct(public readonly string $code)
    {
        $this->mailPriority(MessagePriority::Critical);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Vas verifikacioni kod');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.patient-otp', with: ['code' => $this->code]);
    }
}
