<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Odontogram;

/**
 * Value objekt: rezultat projekcije tooth_events u jednom trenutku (OdontogramProjector::project()).
 *
 * US-04 acceptance: "prikaz razlikuje postojeće, planirano, završeno i problem." Mapiranje na
 * (event_type, status) kombinacije (vidi ToothEventStatus komentar za razlog):
 *
 *  - problem       → event_type=condition, status IN (observed, in_progress)  — aktivan nalaz;
 *  - planirano      → status = planned                                          — bilo koji tip;
 *  - zavrseno       → status = completed                                        — bilo koji tip;
 *  - postojece      → event_type IN (procedure, material, status), status IN (observed, historical)
 *                      — vec postojeci rad (plomba, kruna...) koji nije ni "problem" ni novo
 *                      planiran/zavrsen u ovoj projekciji.
 */
final readonly class OdontogramSnapshot
{
    /**
     * @param  list<ToothStateEntry>  $entries
     */
    public function __construct(private array $entries) {}

    /**
     * @return list<ToothStateEntry>
     */
    public function entries(): array
    {
        return $this->entries;
    }

    /**
     * @return list<ToothStateEntry>
     */
    public function forTooth(FdiToothCode $tooth): array
    {
        return array_values(array_filter(
            $this->entries,
            static fn (ToothStateEntry $entry): bool => $entry->tooth->equals($tooth),
        ));
    }

    /**
     * @return list<ToothStateEntry>
     */
    public function planned(): array
    {
        return $this->byStatus(ToothEventStatus::Planned);
    }

    /**
     * @return list<ToothStateEntry>
     */
    public function completed(): array
    {
        return $this->byStatus(ToothEventStatus::Completed);
    }

    /**
     * @return list<ToothStateEntry>
     */
    public function problems(): array
    {
        return array_values(array_filter(
            $this->entries,
            static fn (ToothStateEntry $entry): bool => $entry->eventType === ToothEventType::Condition
                && in_array($entry->status, [ToothEventStatus::Observed, ToothEventStatus::InProgress], true),
        ));
    }

    /**
     * @return list<ToothStateEntry>
     */
    public function existing(): array
    {
        return array_values(array_filter(
            $this->entries,
            static fn (ToothStateEntry $entry): bool => in_array($entry->eventType, [
                ToothEventType::Procedure,
                ToothEventType::Material,
                ToothEventType::Status,
            ], true) && in_array($entry->status, [ToothEventStatus::Observed, ToothEventStatus::Historical], true),
        ));
    }

    /**
     * @return list<ToothStateEntry>
     */
    private function byStatus(ToothEventStatus $status): array
    {
        return array_values(array_filter(
            $this->entries,
            static fn (ToothStateEntry $entry): bool => $entry->status === $status,
        ));
    }
}
