<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Odontogram;

/**
 * Katalog nalaza na odontogramu (spec 002, odontogram v2). Vrijednost se cuva u
 * tooth_events.clinical_code; event_type prati klinicko znacenje (stanje, zahvat, status).
 * Boje prate uobicajenu stomatolosku konvenciju: karijes crveno, plomba plavo, krunica zlatno.
 */
enum OdontogramFinding: string
{
    case Caries = 'caries';
    case Fracture = 'fracture';
    case Filling = 'filling';
    case Sealant = 'sealant';
    case Crown = 'crown';
    case RootCanal = 'root_canal';
    case Implant = 'implant';
    case Extraction = 'extraction';
    case Missing = 'missing';

    public function eventType(): ToothEventType
    {
        return match ($this) {
            self::Caries, self::Fracture => ToothEventType::Condition,
            self::Missing => ToothEventType::Status,
            default => ToothEventType::Procedure,
        };
    }

    /** Nalaz koji se biljezi po povrsini (M, O/I, D, B, L), ne na cijelom zubu. */
    public function isSurfaceLevel(): bool
    {
        return in_array($this, [self::Caries, self::Filling, self::Sealant, self::Fracture], true);
    }

    public function color(): string
    {
        return match ($this) {
            self::Caries => '#EF4444',
            self::Fracture => '#F97316',
            self::Filling => '#3B82F6',
            self::Sealant => '#14B8A6',
            self::Crown => '#D4A017',
            self::RootCanal => '#8B5CF6',
            self::Implant => '#64748B',
            self::Extraction, self::Missing => '#9CA3AF',
        };
    }

    public function label(): string
    {
        $value = __('practice.odontogram.findings.'.$this->value);

        return is_string($value) ? $value : $this->value;
    }
}
