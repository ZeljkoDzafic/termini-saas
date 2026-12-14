<?php

declare(strict_types=1);

namespace App\Support\Fiscal;

/** Nacini placanja iz OFS dokumentacije (invoiceRequest.payment[].paymentType). */
enum FiscalPaymentType: string
{
    case Cash = 'Cash';
    case Card = 'Card';
    case Check = 'Check';
    case WireTransfer = 'WireTransfer';
    case Voucher = 'Voucher';
    case MobileMoney = 'MobileMoney';
    case Other = 'Other';
}
