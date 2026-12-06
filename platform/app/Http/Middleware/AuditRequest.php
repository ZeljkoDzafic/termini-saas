<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Audit\AuditLogger;
use App\Support\Audit\ReadAuditAggregator;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Registrovan globalno (bootstrap/app.php, $middleware->append) da omota CIJELI zahtjev,
 * uključujući "tenant" (ResolveTenant) middleware — vidi finally blok ispod.
 *
 * Ustav §4: čitanje osjetljivih podataka mora biti auditabilno. Tokom zahtjeva se audit
 * događaji samo BAFERUJU (AuditLogger::record, ReadAuditAggregator::record iz
 * SensitiveModelObserver) — ovdje se, na kraju zahtjeva, prvo agregirana čitanja pretvaraju u
 * pojedinačne AuditEvent-e (jedan po grupi model+organizacija+pacijent, ne po redu), a onda se
 * SVE bafovano upisuje jednim batch INSERT-om.
 *
 * finally garantuje flush čak i kad $next() baci izuzetak (npr. ResolveTenant koji baca 403 za
 * neuspješan tenant pristup) — upravo TAJ neuspjeh mora biti auditiran, ne izgubljen.
 */
final class AuditRequest
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly ReadAuditAggregator $readAggregator,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        try {
            return $next($request);
        } finally {
            $this->readAggregator->flushInto($this->auditLogger);
            $this->auditLogger->flush();
        }
    }
}
