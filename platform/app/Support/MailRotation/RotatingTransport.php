<?php

namespace App\Support\MailRotation;

use Symfony\Component\Mailer\Exception\LogicException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Email;

/** MAIL_MAILER=rotating. All logic lives in MailRotator; this is only the Symfony adapter. */
class RotatingTransport extends AbstractTransport
{
    public function __construct(private readonly MailRotator $rotator)
    {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $original = $message->getOriginalMessage();
        if (! $original instanceof Email) {
            throw new LogicException('The rotating transport sends Email messages only.');
        }

        $id = $this->rotator->send($original, $message->getEnvelope());
        if ($id !== '') {
            $message->setMessageId($id);
        }
    }

    public function __toString(): string
    {
        return 'rotating://';
    }
}
