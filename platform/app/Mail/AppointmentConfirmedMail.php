<?php

declare(strict_types=1);

namespace App\Mail;

use App\Support\MailRotation\Concerns\HasMailPriority;
use App\Support\MailRotation\MessagePriority;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Spec 002 PX-13: potvrda termina emailom. Bez usluge i klinickog sadrzaja (pravilo 7).
 */
final class AppointmentConfirmedMail extends Mailable
{
    use HasMailPriority;
    use Queueable;

    public function __construct(
        public readonly string $practice,
        public readonly string $address,
        public readonly string $time,
        public readonly ?string $respondUrl,
        string $locale,
        public readonly ?string $meetingUrl = null,
    ) {
        $this->locale($locale);
        $this->mailPriority(MessagePriority::Normal);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('ui.email_confirmed_subject', ['practice' => $this->practice], $this->locale));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.appointment-confirmed', with: [
            'practice' => $this->practice,
            'address' => $this->address,
            'time' => $this->time,
            'respondUrl' => $this->respondUrl,
            'meetingUrl' => $this->meetingUrl,
            'portalUrl' => route('patient.portal'),
        ]);
    }
}
