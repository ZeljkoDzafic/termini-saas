<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Potvrda registracije. `url = null` znaci da nalog sa tim emailom vec postoji: poruka tada
 * upucuje na prijavu (forma odgovara isto u oba slucaja, bez enumeracije naloga).
 */
final class SignupMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly string $kind, public readonly ?string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('signup.mail_subject'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.signup', with: [
            'kind' => $this->kind,
            'url' => $this->url,
            'loginUrl' => $this->kind === 'practice' ? url('/practice/login') : route('patient.login-page'),
        ]);
    }
}
