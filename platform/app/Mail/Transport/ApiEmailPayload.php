<?php

declare(strict_types=1);

namespace App\Mail\Transport;

use RuntimeException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Header\HeaderInterface;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\MessageConverter;
use Symfony\Component\Mime\Part\DataPart;

/**
 * Provajder-neutralan snimak jedne poruke, izvucen iz Symfony `Email` objekta jednom pa mapiran u
 * JSON oblik koji svaki HTTP-API transport ocekuje (SendGrid, Brevo, Mailchimp Transactional).
 * Postoji da bi normalizacija adresa, tijela i priloga bila napisana i testirana na jednom mjestu —
 * cetiri transporta bi inace cetiri puta ponavljala isti posao sa cetiri razlicita buga.
 *
 * Ovaj objekat SADRZI sadrzaj poruke (subject, html, text, prilozi). Zato se nikad ne smije poslati
 * u `Log`, exception message, ni trace atribut — AGENTS.md pravilo 7. Transporti ga koriste
 * iskljucivo kao ulaz u HTTP zahtjev; greske se prijavljuju samo statusnim kodom provajdera.
 */
final class ApiEmailPayload
{
    /**
     * Zaglavlja koja provajderski API postavlja sam iz strukturisanih polja — proslijediti ih i kao
     * custom header znaci duplikat ili odbijen zahtjev (npr. SendGrid vraca 400 na `headers.subject`).
     */
    private const BYPASSED_HEADERS = [
        'from',
        'to',
        'cc',
        'bcc',
        'reply-to',
        'sender',
        'subject',
        'content-type',
        'content-transfer-encoding',
        'mime-version',
        'date',
        'message-id',
        'return-path',
    ];

    /**
     * @param  array{email: string, name: string}  $from
     * @param  list<array{email: string, name: string}>  $to
     * @param  list<array{email: string, name: string}>  $cc
     * @param  list<array{email: string, name: string}>  $bcc
     * @param  list<array{email: string, name: string}>  $replyTo
     * @param  list<array{filename: string, contentType: string, base64: string, inline: bool, contentId: string|null}>  $attachments
     * @param  array<string, string>  $headers
     */
    private function __construct(
        public readonly array $from,
        public readonly array $to,
        public readonly array $cc,
        public readonly array $bcc,
        public readonly array $replyTo,
        public readonly string $subject,
        public readonly ?string $html,
        public readonly ?string $text,
        public readonly array $attachments,
        public readonly array $headers,
    ) {}

    public static function fromSentMessage(SentMessage $message): self
    {
        $original = $message->getOriginalMessage();

        // SentMessage po tipu nosi RawMessage, a MessageConverter::toEmail() prima Message. Laravel
        // Mailer uvijek predaje Email, ali Symfony dopusta i slanje sirove MIME poruke — iz nje se
        // nijedno strukturisano polje (to, subject, prilozi) ne moze izvuci, a HTTP-API provajderi
        // primaju samo strukturisan JSON. Fail-closed izuzetak je zato jedini ispravan ishod:
        // alternativa je prazan payload koji provajder prihvati kao "poslato". Poruka izuzetka nosi
        // samo tip, nikad sadrzaj poruke (AGENTS.md pravilo 7).
        if (! $original instanceof Message) {
            throw new RuntimeException(sprintf(
                'HTTP-API transport zahtijeva Symfony\Component\Mime\Message, dobijeno %s.',
                get_debug_type($original),
            ));
        }

        $email = MessageConverter::toEmail($original);
        $envelope = $message->getEnvelope();

        $from = $email->getFrom();
        $sender = $from[0] ?? $envelope->getSender();

        $cc = self::addresses($email->getCc());
        $bcc = self::addresses($email->getBcc());

        // Email::getTo() je uobicajen put (Laravel Mailer ga uvijek postavlja), ali `Mail::to()` sa
        // globalnim `to` override-om ili rucno sastavljen Envelope mogu ostaviti Email bez `to` —
        // tada su primaoci samo u Envelope-u. Envelope adrese nose samo e-mail bez imena (Symfony
        // ih rekonstruise kao `new Address($address)`), pa su cc/bcc iz njih odbijeni po adresi.
        $to = self::addresses($email->getTo());

        if ($to === []) {
            $excluded = array_merge(
                array_column($cc, 'email'),
                array_column($bcc, 'email'),
            );

            $to = array_values(array_filter(
                self::addresses($envelope->getRecipients()),
                static fn (array $address): bool => ! in_array($address['email'], $excluded, true),
            ));
        }

        return new self(
            from: ['email' => $sender->getAddress(), 'name' => $sender->getName()],
            to: $to,
            cc: $cc,
            bcc: $bcc,
            replyTo: self::addresses($email->getReplyTo()),
            subject: $email->getSubject() ?? '',
            html: self::bodyToString($email->getHtmlBody()),
            text: self::bodyToString($email->getTextBody()),
            attachments: self::attachments($email->getAttachments()),
            headers: self::forwardedHeaders($email->getHeaders()->all()),
        );
    }

    /**
     * Kljucevi su `array-key`, ne `int`: Symfony geteri (Email::getTo(), Envelope::getRecipients())
     * su tipizirani kao `Address[]`, dakle bez garancije da su kljucevi cjelobrojni. array_map cuva
     * kljuceve, pa array_values() ispod svakako vraca listu.
     *
     * @param  array<array-key, Address>  $addresses
     * @return list<array{email: string, name: string}>
     */
    private static function addresses(array $addresses): array
    {
        return array_values(array_map(
            static fn (Address $address): array => [
                'email' => $address->getAddress(),
                'name' => $address->getName(),
            ],
            $addresses,
        ));
    }

    /**
     * Symfony drzi tijelo kao string ILI kao stream (npr. kad je Mailable renderovan iz fajla), pa
     * se resource cita jednom uz rewind — bez rewind-a bi drugi poziv vratio prazan string.
     */
    private static function bodyToString(mixed $body): ?string
    {
        if (is_string($body)) {
            return $body;
        }

        if (! is_resource($body)) {
            return null;
        }

        $meta = stream_get_meta_data($body);

        if ($meta['seekable'] === true) {
            rewind($body);
        }

        $contents = stream_get_contents($body);

        return $contents === false ? null : $contents;
    }

    /**
     * @param  array<array-key, DataPart>  $parts  Kljucevi kakve Email::getAttachments() vraca (`DataPart[]`).
     * @return list<array{filename: string, contentType: string, base64: string, inline: bool, contentId: string|null}>
     */
    private static function attachments(array $parts): array
    {
        $attachments = [];

        foreach ($parts as $part) {
            $filename = $part->getFilename();
            $inline = $part->getPreparedHeaders()->getHeaderBody('Content-Disposition') === 'inline';

            $attachments[] = [
                'filename' => $filename ?? 'attachment',
                'contentType' => $part->getContentType(),
                'base64' => base64_encode($part->getBody()),
                'inline' => $inline,
                'contentId' => $inline ? $part->getContentId() : null,
            ];
        }

        return $attachments;
    }

    /**
     * @param  iterable<mixed, mixed>  $headers
     * @return array<string, string>
     */
    private static function forwardedHeaders(iterable $headers): array
    {
        $forwarded = [];

        foreach ($headers as $header) {
            // Headers::all() je generator bez PHPStan generika (vraca `iterable`), pa je instanceof
            // provjera stvarna zastita, ne kozmetika — nikad ne pretpostavljaj tip iz mixed.
            if (! $header instanceof HeaderInterface) {
                continue;
            }

            $name = $header->getName();

            if (in_array(strtolower($name), self::BYPASSED_HEADERS, true)) {
                continue;
            }

            $forwarded[$name] = $header->getBodyAsString();
        }

        return $forwarded;
    }
}
