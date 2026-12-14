<?php

namespace App\Support\MailRotation\Concerns;

use App\Support\MailRotation\Cast;
use App\Support\MailRotation\MessagePriority;
use Symfony\Component\Mime\Email;

/**
 * For Mailables: `$this->mailPriority(MessagePriority::Critical)` in the constructor, or declare
 * `public string $mailPriority = 'critical';` and call `$this->applyMailPriority()`.
 * Other senders can add the header X-Mail-Priority: critical|normal|bulk directly.
 */
trait HasMailPriority
{
    public function mailPriority(MessagePriority $priority): static
    {
        $this->withSymfonyMessage(function (Email $message) use ($priority) {
            $message->getHeaders()->remove(MessagePriority::HEADER);
            $message->getHeaders()->addTextHeader(MessagePriority::HEADER, $priority->value);
        });

        return $this;
    }

    public function applyMailPriority(): static
    {
        return $this->mailPriority(MessagePriority::tryFrom(Cast::string(get_object_vars($this)['mailPriority'] ?? '')) ?? MessagePriority::Normal);
    }
}
