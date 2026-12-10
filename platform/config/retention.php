<?php

declare(strict_types=1);

/**
 * Retention pregled dokumenata (documents:retention-review, App\Domain\Documents\RetentionPolicyService).
 *
 * `apply` odredjuje da li SCHEDULER pokrece komandu sa --apply. Podrazumijevano FALSE: dnevni
 * prolaz samo broji i biljezi (dry-run) dok vlasnik/DPO ne potvrdi retention raspored. Cak i sa
 * `apply=true` komanda NIKAD ne brise dokument ni objekat u storage-u — samo oznaci "spreman za
 * fizicko uklanjanje" i upise audit dogadjaj; stvarno uklanjanje je rucni, odobren ops proces.
 */
return [
    'apply' => (bool) env('RETENTION_APPLY', false),
];
