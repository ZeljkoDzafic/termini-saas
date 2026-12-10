<?php

declare(strict_types=1);

/*
 * Privatnost klijenta i vlasnika (port iz dental-saas, prilagodjeno uslugama).
 *
 * `deletion_grace_days`: razmak izmedju potvrde zahtjeva i stvarne anonimizacije; u tom periodu se
 * zahtjev moze otkazati jednim klikom. Vrijednost je operativni default, NIJE pravni savjet
 * (rok i granice brisanja potvrdjuje advokat).
 */
return [
    'deletion_grace_days' => max(1, (int) env('ACCOUNT_DELETION_GRACE_DAYS', 14)),
    'deletion_confirm_minutes' => max(5, (int) env('ACCOUNT_DELETION_CONFIRM_MINUTES', 60)),
];
