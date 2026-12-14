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
 * Spec 006: e-mail uz rezervaciju stola (potvrda, podsjetnik, oslobodjen sto sa liste cekanja). Neutralan tekst: bez napomene gosta
 * (alergije, povod) i bez kontakta; samo vrijeme, broj gostiju, lokal i link za izmjenu/otkaz.
 */
final class TableReservationMail extends Mailable
{
    use HasMailPriority;
    use Queueable;

    public const string CONFIRMED = 'confirmed';

    public const string REMINDER = 'reminder';

    public const string WAITLIST = 'waitlist';

    public function __construct(
        public readonly string $kind,
        public readonly string $practice,
        public readonly string $address,
        public readonly string $time,
        public readonly int $party,
        public readonly ?string $manageUrl,
        string $locale,
    ) {
        $this->locale($locale);
        $this->mailPriority(MessagePriority::Normal);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('tables.mail.subject_'.$this->kind, ['practice' => $this->practice], $this->locale));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.table-reservation', with: [
            'kind' => $this->kind,
            'practice' => $this->practice,
            'address' => $this->address,
            'time' => $this->time,
            'party' => $this->party,
            'manageUrl' => $this->manageUrl,
        ]);
    }
}
