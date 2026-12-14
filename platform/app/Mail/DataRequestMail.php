<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Zahtjev ispitanika (pristup, ispravka, brisanje, prigovor) sa javne stranice /zahtjev-podataka, poslat na
 * LEGAL_PRIVACY_EMAIL. Ne čuva se u bazi (repo nema tabelu data_requests); poruka ne ide u log.
 */
final class DataRequestMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $kind,
        public readonly string $senderName,
        public readonly string $contact,
        public readonly string $details,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '[zahtjev-podataka] '.$this->kind, replyTo: [new Address($this->contact, $this->senderName)]);
    }

    public function content(): Content
    {
        return new Content(text: 'emails.data-request');
    }
}
