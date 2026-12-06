<?php

declare(strict_types=1);

namespace App\Mail\Transport;

use Illuminate\Http\Client\Response;
use Symfony\Component\Mailer\SentMessage;

/**
 * Brevo (bivsi Sendinblue) transakcioni API — `POST /v3/smtp/email`, autorizacija kroz sopstveno
 * zaglavlje `api-key: <v3 kljuc>` (NE Bearer; Bearer vraca 401). Uspjeh je 201 sa
 * `{"messageId":"<...>"}`.
 *
 * Brevo koristi camelCase imena polja (`htmlContent`, `textContent`, `replyTo`) i JEDNINU za
 * priloge (`attachment`), sto se lako pobrka sa SendGrid oblikom — zato je mapiranje ovdje
 * eksplicitno, polje po polje, a ne generican prolaz kroz payload.
 *
 * Brevo nema Symfony transport bridge u ovom repou, pa je ovo sopstvena implementacija REST API-ja.
 */
final class BrevoApiTransport extends ApiMailTransport
{
    public function endpoint(): string
    {
        return $this->baseUrl.'/v3/smtp/email';
    }

    public function __toString(): string
    {
        return 'brevo';
    }

    protected function dispatch(SentMessage $message, ApiEmailPayload $payload): Response
    {
        return $this->request()
            ->withHeaders(['api-key' => $this->apiKey])
            ->asJson()
            ->post($this->endpoint(), $this->body($payload));
    }

    protected function providerMessageId(Response $response): ?string
    {
        $messageId = $response->json('messageId');

        return is_string($messageId) ? $messageId : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function body(ApiEmailPayload $payload): array
    {
        return $this->withoutEmptyValues([
            'sender' => $this->recipient($payload->from),
            'to' => $this->recipients($payload->to),
            'cc' => $this->recipients($payload->cc),
            'bcc' => $this->recipients($payload->bcc),
            'replyTo' => $payload->replyTo === [] ? null : $this->recipient($payload->replyTo[0]),
            'subject' => $payload->subject,
            'htmlContent' => $payload->html,
            'textContent' => $payload->text,
            'attachment' => $this->attachments($payload),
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
        return array_map(
            static fn (array $attachment): array => [
                'name' => $attachment['filename'],
                'content' => $attachment['base64'],
            ],
            $payload->attachments,
        );
    }
}
