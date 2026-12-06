<?php

declare(strict_types=1);

namespace App\Support\Audit;

use Illuminate\Database\Eloquent\Model;

/**
 * Registrovan centralno u AppServiceProvider::boot() preko Model::observe() za svaki osjetljivi
 * klinički model (RLS-pokrivene tabele, ADR-0007) — NE preko traita u samim modelima, jer
 * app/Models/** nije u dosegu ovog taska (NE DIRAJ). "retrieved" je Eloquent event koji se
 * okida za SVAKI hidrirani red; ReadAuditAggregator ih grupiše da izbjegne jedan audit red po
 * redu (vidi komentar tamo).
 */
final class SensitiveModelObserver
{
    public function __construct(private readonly ReadAuditAggregator $aggregator) {}

    public function retrieved(Model $model): void
    {
        $this->aggregator->record($model);
    }
}
