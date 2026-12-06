<?php

declare(strict_types=1);

namespace App\Mail\Transport;

use Illuminate\Http\Client\Response;
use Symfony\Component\Mailer\SentMessage;

/**
 * SendGrid Web API v3 — `POST /v3/mail/send`, autorizacija `Authorization: Bearer <API key>`.
 * Uspjeh je 202 sa PRAZNIM tijelom; identifikator poruke dolazi samo kroz `X-Message-Id` zaglavlje
 * odgovora, zato se ne cita iz JSON-a.
 *
 * SendGrid nema Symfony bridge u ovom repou (`vendor/symfony/sendgrid-mailer` ne postoji i nikad
 * nije bio dio Laravel-ovih ugradjenih drajvera), pa je ovo sopstvena implementacija REST API-ja.
 */
final class SendGridApiTransport extends ApiMailTransport
{
    public function endpoint(): string
    {
        return $this->baseUrl.'/v3/mail/send';
    }

    public function __toString(): string
    {
        return 'sendgrid';
    }

    protected function dispatch(SentMessage $message, ApiEmailPayload $payload): Response
    {
        return $this->request()
            ->withToken($this->apiKey)
            ->asJson()
            ->post($this->endpoint(), $this->body($payload));
    }

    protected function providerMessageId(Response $response): ?string
    {
        $header = $response->header('X-Message-Id');

        return $header === '' ? null : $header;
    }

    /**
     * @return array<string, mixed>
     */
    private function body(ApiEmailPayload $payload): array
    {
        $personalization = $this->withoutEmptyValues([
            'to' => $this->recipients($payload->to),
            'cc' => $this->recipients($payload->cc),
            'bcc' => $this->recipients($payload->bcc),
        ]);

        $content = [];

        if ($payload->text !== null && $payload->text !== '') {
            $content[] = ['type' => 'text/plain', 'value' => $payload->text];
        }

        if ($payload->html !== null && $payload->html !== '') {
            $content[] = ['type' => 'text/html', 'value' => $payload->html];
        }

        return $this->withoutEmptyValues([
            'personalizations' => [$personalization],
            'from' => $this->recipient($payload->from),
            'reply_to' => $payload->replyTo === [] ? null : $this->recipient($payload->replyTo[0]),
            'subject' => $payload->subject,
            'content' => $content,
            'attachments' => $this->attachments($payload),
            'headers' => $payload->headers,
        ]);
    }

    /**
     * @param  list<array{email: string, name: string}>  $addresses
     * @return list<array<string, string>>
     */
    private function recipients(array $addresses): array
    {
        return array_map(fn (array $address): array => $this->recipient($address), $addresses);
    }

    /**
     * @param  array{email: string, name: string}  $address
     * @return array<string, string>
     */
    private function recipient(array $address): array
    {
        $recipient = ['email' => $address['email']];

        if ($address['name'] !== '') {
            $recipient['name'] = $address['name'];
        }

        return $recipient;
    }

    /**
     * @return list<array<string, string>>
     */
    private function attachments(ApiEmailPayload $payload): array
    {
        $attachments = [];

        foreach ($payload->attachments as $attachment) {
            $item = [
                'content' => $attachment['base64'],
                'filename' => $attachment['filename'],
                'type' => $attachment['contentType'],
                'disposition' => $attachment['inline'] ? 'inline' : 'attachment',
            ];

            if ($attachment['inline'] && $attachment['contentId'] !== null) {
                $item['content_id'] = $attachment['contentId'];
            }

            $attachments[] = $item;
        }

        return $attachments;
    }
}
