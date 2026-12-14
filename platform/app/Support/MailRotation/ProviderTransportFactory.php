<?php

namespace App\Support\MailRotation;

use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;

/** Builds the Symfony SMTP transport for a provider. Tests bind a fake implementation. */
class ProviderTransportFactory
{
    public function make(ProviderConfig $p): TransportInterface
    {
        // 'ssl' = implicit TLS (port 465); anything else = STARTTLS when the server offers it (587/2525).
        $transport = new EsmtpTransport($p->host, $p->port, $p->encryption === 'ssl' ? true : null);
        $transport->setUsername($p->username);
        $transport->setPassword($p->password);
        $stream = $transport->getStream();
        if (method_exists($stream, 'setTimeout')) {
            $stream->setTimeout(Cast::float(config('mail_rotation.smtp_timeout_seconds', 15)));
        }

        return $transport;
    }
}
