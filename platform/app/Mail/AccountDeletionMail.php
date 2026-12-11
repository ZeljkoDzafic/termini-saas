<?php

declare(strict_types=1);

namespace App\Mail;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Transakcione poruke o brisanju naloga (potvrda zahtjeva, zakazano sa linkom za otkazivanje,
 * izvrseno). Nosi samo potpisani link i datum, nikad licne podatke. Namjerno `locale` iz naloga.
 */
final class AccountDeletionMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public const string CONFIRM = 'confirm';

    public const string SCHEDULED = 'scheduled';

    public const string COMPLETED = 'completed';

    public function __construct(
        public readonly string $stage,
        public readonly ?string $url,
        public readonly ?CarbonImmutable $date,
        ?string $locale = null,
    ) {
        $this->locale($locale ?? config()->string('app.locale'));
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('privacy.mail_'.$this->stage.'_subject'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.account-deletion', with: [
            'stage' => $this->stage,
            'url' => $this->url,
            'date' => $this->date?->timezone(config()->string('app.display_timezone', 'UTC'))->format('d.m.Y. H:i'),
            'minutes' => config()->integer('privacy.deletion_confirm_minutes', 60),
        ]);
    }
}
