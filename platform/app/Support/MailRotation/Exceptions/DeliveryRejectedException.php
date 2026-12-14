<?php

namespace App\Support\MailRotation\Exceptions;

use Symfony\Component\Mailer\Exception\TransportException;

/** Permanent, message-specific rejection (or a policy refusal such as disabled bulk mail). Do not retry. */
class DeliveryRejectedException extends TransportException {}
