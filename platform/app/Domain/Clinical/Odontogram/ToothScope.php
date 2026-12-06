<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Odontogram;

use App\Domain\Clinical\Odontogram\Exceptions\InvalidToothSurfaceException;
use App\Enums\Dentition;
use InvalidArgumentException;

/**
 * spec.md US-04 acceptance: "procedure mogu obuhvatiti zub, povrsinu, regiju ili cijelu vilicu."
 *
 * Value objekt koji apstrahuje sva cetiri opsega i zna kako se svaki od njih razlaze na konkretne
 * FDI zube (resolveTeeth()) — ToothEventRecorder onda upisuje po jedan tooth_events red za svaki
 * razlozeni zub (schema.sql sekcija 05 nema kolonu za "grupu zuba", pa se povezanost cuva u
 * payload jsonb, vidi ToothEventRecorder).
 *
 * "Regija" je ovdje FDI kvadrant (1-4 stalni, 5-8 mlijecni) jer to je jedina regionalna
 * podjela koju FDI numeracija prirodno definise; "vilica" je gornja/donja/cijela usta u okviru
 * jedne denticije.
 */
final readonly class ToothScope
{
    /**
     * @param  list<ToothSurface>  $surfaces
     */
    private function __construct(
        private ToothScopeType $type,
        private ?FdiToothCode $tooth,
        private array $surfaces,
        private ?Dentition $dentition,
        private ?int $quadrant,
        private ?Jaw $jaw,
    ) {}

    public static function tooth(FdiToothCode $tooth): self
    {
        return new self(ToothScopeType::Tooth, $tooth, [], null, null, null);
    }

    /**
     * @param  list<ToothSurface>  $surfaces
     */
    public static function surfaces(FdiToothCode $tooth, array $surfaces): self
    {
        if ($surfaces === []) {
            throw new InvalidArgumentException('Opseg "povrsina" zahtijeva bar jednu povrsinu.');
        }

        foreach ($surfaces as $surface) {
            // Docblock garantuje list<ToothSurface>, ali PHP to ne provjerava u runtimeu (npr.
            // poziv iz koda bez statičke analize) — provjera ostaje kao odbrana od pogrešnog
            // poziva, PHPStan je samo ne vidi jer vec vjeruje deklarisanom tipu parametra.
            // @phpstan-ignore-next-line instanceof.alwaysTrue
            if (! $surface instanceof ToothSurface) {
                throw new InvalidArgumentException('Ocekivan je niz ToothSurface vrijednosti.');
            }

            if (! $surface->isValidFor($tooth)) {
                throw InvalidToothSurfaceException::forTooth($surface, $tooth);
            }
        }

        return new self(ToothScopeType::Surface, $tooth, $surfaces, null, null, null);
    }

    public static function region(Dentition $dentition, int $quadrant): self
    {
        self::assertQuadrantMatchesDentition($dentition, $quadrant);

        return new self(ToothScopeType::Region, null, [], $dentition, $quadrant, null);
    }

    public static function jaw(Dentition $dentition, Jaw $jaw): self
    {
        return new self(ToothScopeType::Jaw, null, [], $dentition, null, $jaw);
    }

    public function type(): ToothScopeType
    {
        return $this->type;
    }

    /**
     * Razlaze opseg na konkretne FDI zube koje treba upisati u tooth_events.
     *
     * @return list<FdiToothCode>
     */
    public function resolveTeeth(): array
    {
        // $tooth/$dentition/$quadrant/$jaw su nullable na nivou property-ja jer se popunjavaju
        // razlicito po factory metodi (tooth()/surfaces() vs region() vs jaw()), ali su MEDJUSOBNO
        // korelisani sa $this->type: svaki granu ovog match-a dobija tacno one vrijednosti koje
        // je odgovarajuca factory metoda garantovano postavila na non-null. PHPStan ne prati tu
        // korelaciju izmedju $this->type i preostalih polja, pa je sljedeci red lazno pozitivan.
        // @phpstan-ignore-next-line return.type
        return match ($this->type) {
            ToothScopeType::Tooth, ToothScopeType::Surface => [$this->tooth],
            // @phpstan-ignore-next-line argument.type
            ToothScopeType::Region => $this->teethInQuadrant($this->dentition, $this->quadrant),
            // @phpstan-ignore-next-line argument.type
            ToothScopeType::Jaw => $this->teethInJaw($this->dentition, $this->jaw),
        };
    }

    /**
     * @return list<ToothSurface>
     */
    public function surfacesFor(FdiToothCode $tooth): array
    {
        return $this->type === ToothScopeType::Surface ? $this->surfaces : [];
    }

    private static function assertQuadrantMatchesDentition(Dentition $dentition, int $quadrant): void
    {
        $valid = $dentition === Dentition::Permanent
            ? in_array($quadrant, [1, 2, 3, 4], true)
            : in_array($quadrant, [5, 6, 7, 8], true);

        if (! $valid) {
            throw new InvalidArgumentException(sprintf(
                'Kvadrant %d ne odgovara denticiji "%s".',
                $quadrant,
                $dentition->value,
            ));
        }
    }

    /**
     * @return list<FdiToothCode>
     */
    private function teethInQuadrant(Dentition $dentition, int $quadrant): array
    {
        $maxPosition = $dentition === Dentition::Permanent ? 8 : 5;

        $teeth = [];
        for ($position = 1; $position <= $maxPosition; $position++) {
            $teeth[] = FdiToothCode::fromString($quadrant.$position);
        }

        return $teeth;
    }

    /**
     * @return list<FdiToothCode>
     */
    private function teethInJaw(Dentition $dentition, Jaw $jaw): array
    {
        $quadrants = match (true) {
            $dentition === Dentition::Permanent && $jaw === Jaw::Upper => [1, 2],
            $dentition === Dentition::Permanent && $jaw === Jaw::Lower => [3, 4],
            $dentition === Dentition::Permanent => [1, 2, 3, 4],
            // Dentition ima tacno dva slucaja (Primary/Permanent) — u ovoj tacki je Permanent
            // vec iskljucen gornjim granama, pa je $dentition === Dentition::Primary uvijek
            // tacno (PHPStan to i prijavljuje); usporedjivanje je uklonjeno kao redundantno,
            // bez promjene ponasanja.
            $jaw === Jaw::Upper => [5, 6],
            $jaw === Jaw::Lower => [7, 8],
            default => [5, 6, 7, 8],
        };

        $teeth = [];
        foreach ($quadrants as $quadrant) {
            array_push($teeth, ...$this->teethInQuadrant($dentition, $quadrant));
        }

        return $teeth;
    }
}
