<?php

declare(strict_types=1);

namespace App\Domain\Billing\Exceptions;

use LogicException;

/**
 * Baceno kad se refundacija zatrazi od provajdera cija integracija je ovdje nema. Namjerno baca
 * umjesto da vrati GatewayRefund(accepted: false): "nije uspjelo" i "nije ni pokusano" su dva
 * razlicita stanja, a tiho tretiranje drugog kao prvog znaci da bi neko mogao PaymentService::
 * refund() prebaciti red u 'refunded' bez ijednog stvarnog vracanja novca pacijentu.
 */
final class GatewayRefundNotSupportedException extends LogicException
{
    public static function forGateway(string $gateway): self
    {
        return new self(sprintf(
            "Payment gateway '%s' nema implementiranu refundaciju — novac nije vracen. Vidi TODO u ".
            'konkretnoj gateway klasi za tacan protokol koji treba potvrditi iz zvanicne dokumentacije.',
            $gateway,
        ));
    }
}
