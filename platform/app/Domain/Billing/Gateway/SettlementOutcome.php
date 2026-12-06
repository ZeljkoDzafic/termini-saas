<?php

declare(strict_types=1);

namespace App\Domain\Billing\Gateway;

/**
 * Sta je OnlinePaymentService::settle() stvarno uradio sa jednim callbackom. Namjerno bogatiji od
 * boolean-a: idempotentnost webhookova se ne moze testirati ni dijagnostikovati ako se "prvi put
 * naplaceno" i "isti callback ponovo, nista promijenjeno" izvana ne mogu razlikovati.
 *
 * Ove vrijednosti su bezbjedne za aplikacioni log (nema reference, iznosa, potpisa ni licnog
 * podatka — AGENTS.md pravilo 7) i NIKAD se ne vracaju u HTTP odgovoru: odgovor callback rute je
 * uniforman bez obzira na ishod (vidi PaymentCallbackController).
 */
enum SettlementOutcome: string
{
    /** Potpis nije verifikovan — nista nije procitano ni promijenjeno. */
    case Unverified = 'unverified';

    /** Autentican callback, ali referenca ne pripada nijednom nasem redu placanja. */
    case UnknownReference = 'unknown_reference';

    /**
     * Ista `provider_reference` pronadjena na vise redova. Nikad se ne smije "izabrati prvi" —
     * to bi znacilo naplatiti pogodjeni red naslijepo.
     */
    case AmbiguousReference = 'ambiguous_reference';

    /** Potpisan iznos iz callbacka ne odgovara iznosu naseg `pending` reda — naplata se ODBIJA. */
    case AmountMismatch = 'amount_mismatch';

    case Completed = 'completed';

    /** Isti uspjesan callback primljen ponovo — bez ikakve izmjene stanja (idempotentnost). */
    case AlreadyCompleted = 'already_completed';

    case MarkedFailed = 'marked_failed';

    /**
     * Autentican callback koji ne vodi ni na jednu izmjenu: Skrill "pending" status, ili red koji je
     * vec u konacnom stanju (failed/refunded) i ne smije se vracati u 'completed'.
     */
    case Ignored = 'ignored';
}
