<?php

declare(strict_types=1);

namespace App\Filament\Practice\Support;

use App\Domain\Presets\PresetHistory;
use App\Support\Tenancy\TenantContext;
use Throwable;

/**
 * Terminologija biznisa (spec 005 O02): preset odredjuje da li se osoba koja dolazi zove "klijent"
 * ili "pacijent" (physio). Labele panela koje imaju obje varijante citaju se kroz `terms.<mod>.<kljuc>`.
 * Bez tenant konteksta ili preseta vazi "klijent".
 */
final class ClientTerm
{
    public static function mode(): string
    {
        if (! app(TenantContext::class)->has()) {
            return 'client';
        }

        // Bez kesiranja: worker (FrankenPHP) zivi duze od zahtjeva, a preset se moze primijeniti u sred sesije.
        try {
            return app(PresetHistory::class)->terminology()['client'];
        } catch (Throwable) {
            return 'client';
        }
    }

    public static function t(string $key): string
    {
        return PracticeLang::t('terms.'.self::mode().'.'.$key);
    }
}
