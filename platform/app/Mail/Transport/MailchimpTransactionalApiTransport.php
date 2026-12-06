<?php

declare(strict_types=1);

namespace App\Mail\Transport;

use Illuminate\Http\Client\Response;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;

/**
 * Mailchimp Transactional (bivsi Mandrill) — `POST /api/1.0/messages/send.json`. Jedina od cetiri
 * integracije koja kljuc NE salje kao zaglavlje: `key` ide u TIJELU zahtjeva. Zato ovaj transport
 * nema auth header, i zato se u testu provjerava da kljuc jeste u JSON tijelu.
 *
 * Druga posebnost: Mandrill vraca HTTP 200 i za odbijene primaoce — tijelo je lista po primaocu sa
 * `status` iz {sent, queued, scheduled, rejected, invalid}. `rejected`/`invalid` se ovdje tretiraju
 * kao greska iako je HTTP status uspjesan, jer bi inace poziv izgledao kao poslat.
 *
 * Mailchimp Transactional nema Symfony transport bridge ni Laravel ugradjen drajver, pa je ovo
 * sopstvena implementacija REST API-ja.
 */
final class MailchimpTransactionalApiTransport extends ApiMailTransport
{
    private const REJECTED_STATUSES = ['rejected', 'invalid'];

    public function endpoint(): string
    {
        return $this->baseUrl.'/api/1.0/messages/send.json';
    }

    public function __toString(): string
    {
        return 'mailchimp';
    }

    protected function dispatch(SentMessage $message, ApiEmailPayload $payload): Response
    {
        return $this->request()
            ->asJson()
            ->post($this->endpoint(), [
                'key' => $this->apiKey,
                'message' => $this->message($payload),
            ]);
    }

    protected function assertAccepted(Response $response): void
    {
        foreach ($this->results($response) as $result) {
            $status = $result['status'] ?? null;

            if (is_string($status) && in_array($status, self::REJECTED_STATUSES, true)) {
                // Namjerno bez `reject_reason` u poruci: Mandrill tu umije vratiti adresu primaoca,
                // a exception poruka zavrsi u aplikacionom logu (AGENTS.md pravilo 7).
                throw new TransportException(
                    sprintf('Mail transport [mailchimp]: provajder je odbio primaoca (status %s).', $status),
                );
            }
        }
    }

    protected function providerMessageId(Response $response): ?string
    {
        $first = $this->results($response)[0] ?? null;
        $id = is_array($first) ? ($first['_id'] ?? null) : null;

        return is_string($id) ? $id : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function results(Response $response): array
    {
        $decoded = $response->json();

        if (! is_array($decoded)) {
            return [];
        }

        $results = [];

        foreach ($decoded as $row) {
            if (is_array($row)) {
                /** @var array<string, mixed> $row */
                $results[] = $row;
            }
        }

        return $results;
    }

    /**
     * @return array<string, mixed>
     */
    private function message(ApiEmailPayload $payload): array
    {
        $headers = $payload->headers;

        if ($payload->replyTo !== []) {
            // Mandrill nema strukturisano reply-to polje — jedini podrzan put je custom zaglavlje.
            $headers['Reply-To'] = $payload->replyTo[0]['email'];
        }

        return $this->withoutEmptyValues([
            'from_email' => $payload->from['email'],
            'from_name' => $payload->from['name'],
            'subject' => $payload->subject,
            'html' => $payload->html,
            'text' => $payload->text,
            'to' => $this->recipients($payload),
            'headers' => $headers,
            'attachments' => $this->attachments($payload, inline: false),
            'images' => $this->attachments($payload, inline: true),
        ]);
    }

    /**
     * Mandrill drzi sve primaoce u jednoj listi i razlikuje ih poljem `type`.
     *
     * @return list<array<string, string>>
     */
    private function recipients(ApiEmailPayload $payload): array
    {
        $recipients = [];

        foreach (['to' => $payload->to, 'cc' => $payload->cc, 'bcc' => $payload->bcc] as $type => $addresses) {
            foreach ($addresses as $address) {
                $recipient = ['email' => $address['email'], 'type' => $type];

                if ($address['name'] !== '') {
                    $recipient['name'] = $address['name'];
                }

                $recipients[] = $recipient;
            }
        }

        return $recipients;
    }

    /**
     * @return list<array<string, string>>
     */
    private function attachments(ApiEmailPayload $payload, bool $inline): array
    {
        $attachments = [];

        foreach ($payload->attachments as $attachment) {
            if ($attachment['inline'] !== $inline) {
                continue;
            }

            $attachments[] = [
                'type' => $attachment['contentType'],
                'name' => $inline
                    ? ($attachment['contentId'] ?? $attachment['filename'])
                    : $attachment['filename'],
                'content' => $attachment['base64'],
            ];
        }

        return $attachments;
    }
}
