<?php

declare(strict_types=1);

namespace App\Domain\Billing\Gateway;

/**
 * Ishod jednog callbacka. `Unverified` je NAMJERNO dio istog enuma kao stvarni ishodi transakcije:
 * pozivalac tako ne moze zaboraviti da provjeri autenticnost prije nego pogleda status (nema
 * "status = approved" bez prolaska kroz ovaj enum), sto je klasican izvor gresaka kod webhookova.
 *
 * Ovo NIJE App\Enums\PaymentStatus — ovaj enum opisuje sta je PROVAJDER rekao, ne u koje stanje
 * nas red placanja prelazi. Prevod jednog u drugo je jedina odgovornost
 * App\Domain\Billing\Gateway\OnlinePaymentService::settle(), gdje se cuvaju i
 * PaymentService::ALLOWED_TRANSITIONS pravila.
 */
enum GatewayCallbackOutcome: string
{
    /**
     * Potpis nije bio prisutan, nije bio ispravan, ili je tijelo nepotpuno/neparsabilno.
     * Jedina dozvoljena reakcija je: ne mijenjaj NISTA.
     */
    case Unverified = 'unverified';

    case Approved = 'approved';

    case Declined = 'declined';

    /**
     * Provajder je potvrdio prijem ali transakcija jos nije zavrsena (npr. Skrill status "0").
     * Nije ni uspjeh ni neuspjeh — ceka se novi callback.
     */
    case Pending = 'pending';
}
