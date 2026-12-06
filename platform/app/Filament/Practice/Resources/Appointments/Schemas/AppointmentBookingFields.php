<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Appointments\Schemas;

use App\Domain\Scheduling\SlotFinder;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\Location;
use App\Models\Provider;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Throwable;

/**
 * Polja za izbor termina: lokacija -> usluga -> (opciono) pruzalac -> dan -> slobodan slot.
 *
 * Slotovi dolaze iskljucivo iz App\Domain\Scheduling\SlotFinder (isti engine koji koristi javni
 * booking), pa osoblje nikad ne bira vrijeme koje engine ne smatra slobodnim. Konacna provjera
 * je ipak u BookingService transakciji (Ustav §5) — izmedju prikaza i potvrde slot moze nestati,
 * sto se korisniku prikazuje kao notifikacija.
 *
 * Vrijednost slot polja je "{provider_id}|{ISO-8601 pocetak u UTC}", jer bez izabranog
 * pruzaoca isti pocetak moze pripadati vise stomatologa.
 */
final class AppointmentBookingFields
{
    /**
     * @param  bool  $withPrefill  citaj pocetne vrijednosti iz query stringa (klik u kalendaru)
     * @param  bool  $lockLocation  lokacija se ne moze mijenjati (potvrda postojeceg zahtjeva)
     * @param  bool  $lockService  usluga se ne moze mijenjati (premjestanje termina, ADR-0019)
     * @return list<Select|DatePicker|Hidden>
     */
    public static function make(bool $withPrefill = true, bool $lockLocation = false, bool $lockService = false): array
    {
        return [
            Select::make('location_id')
                // Potvrda zahtjeva: lokacija je lokacija zahtjeva. BookingService::confirmRequested()
                // ne mijenja location_id termina, pa bi druga lokacija ovdje rezervisala stolicu na
                // jednoj, a termin ostavila na drugoj (nalaz Codex review-a na PR #6).
                ->disabled($lockLocation)
                ->dehydrated()
                ->label(PracticeLang::t('practice.appointment.fields.location'))
                ->options(fn (): array => PracticeOptions::locations())
                ->default(fn (): ?string => $withPrefill ? self::query('location') ?? PracticeOptions::defaultLocationId() : PracticeOptions::defaultLocationId())
                ->required()
                ->live()
                ->afterStateUpdated(function (Set $set) use ($lockLocation): void {
                    if ($lockLocation) {
                        return;
                    }

                    $set('provider_id', null);
                    $set('slot', null);
                }),
            Select::make('service_id')
                ->label(PracticeLang::t('practice.appointment.fields.service'))
                ->options(fn (): array => PracticeOptions::services())
                ->searchable()
                ->disabled($lockService)
                ->dehydrated()
                ->required()
                ->live()
                // Klik u kalendaru donosi vrijeme (?time=15:30), ali slot postoji tek kad je usluga
                // poznata — zato se taj trenutak bira automatski cim se usluga izabere.
                ->afterStateUpdated(fn (Set $set, Get $get) => $set('slot', self::slotMatchingPrefill($get))),
            Select::make('provider_id')
                ->label(PracticeLang::t('practice.appointment.fields.provider'))
                ->placeholder(PracticeLang::t('practice.appointment.fields.provider_any'))
                ->options(fn (Get $get): array => PracticeOptions::providers(self::string($get('location_id'))))
                ->default(fn (): ?string => $withPrefill ? self::query('provider') : null)
                ->live()
                ->afterStateUpdated(fn (Set $set) => $set('slot', null)),
            DatePicker::make('date')
                ->label(PracticeLang::t('practice.appointment.fields.day'))
                ->native(false)
                ->displayFormat('d.m.Y')
                ->default(fn (): string => ($withPrefill ? self::query('date') : null) ?? CarbonImmutable::now()->toDateString())
                ->minDate(CarbonImmutable::now()->startOfDay())
                ->required()
                ->live()
                ->afterStateUpdated(fn (Set $set) => $set('slot', null)),
            Hidden::make('prefill_time')
                ->default(fn (): ?string => $withPrefill ? self::query('time') : null)
                ->dehydrated(false),
            Select::make('slot')
                ->label(PracticeLang::t('practice.appointment.fields.slot'))
                ->options(fn (Get $get): array => self::slotOptions(
                    self::string($get('location_id')),
                    self::string($get('service_id')),
                    self::string($get('provider_id')),
                    self::string($get('date')),
                ))
                ->default(fn (Get $get): ?string => $withPrefill ? self::slotMatchingPrefill($get, self::query('time')) : null)
                ->searchable()
                ->required()
                ->helperText(fn (Get $get): string => self::slotHelper($get))
                ->columnSpanFull(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function slotOptions(?string $locationId, ?string $serviceId, ?string $providerId, ?string $date): array
    {
        if ($locationId === null || $serviceId === null || $date === null) {
            return [];
        }

        $location = Location::query()->find($locationId);
        $service = Service::query()->find($serviceId);

        if (! $location instanceof Location || ! $service instanceof Service) {
            return [];
        }

        $provider = $providerId !== null ? Provider::query()->find($providerId) : null;
        $providerNames = PracticeOptions::providers($locationId);

        try {
            $dayStart = CarbonImmutable::parse($date, $location->timezone)->startOfDay();
        } catch (Throwable) {
            return [];
        }

        $now = CarbonImmutable::now();
        $slots = app(SlotFinder::class)->find(
            $service,
            $location,
            $dayStart->utc(),
            $dayStart->addDay()->utc(),
            $provider instanceof Provider ? $provider : null,
        );

        usort($slots, fn ($a, $b): int => [$a->start->getTimestamp(), $a->providerId] <=> [$b->start->getTimestamp(), $b->providerId]);

        $options = [];

        foreach ($slots as $slot) {
            if ($slot->start->lessThan($now)) {
                continue;
            }

            $label = sprintf(
                '%s – %s',
                $slot->start->setTimezone($location->timezone)->format('H:i'),
                $slot->end->setTimezone($location->timezone)->format('H:i'),
            );

            if ($providerId === null) {
                $label .= ' · '.($providerNames[$slot->providerId] ?? PracticeLang::t('practice.common.dentist'));
            }

            $options[self::encodeSlot($slot->providerId, $slot->start)] = $label;
        }

        return $options;
    }

    public static function encodeSlot(string $providerId, CarbonImmutable $start): string
    {
        return $providerId.'|'.$start->utc()->toIso8601String();
    }

    /**
     * @return array{providerId: string, start: CarbonImmutable}|null
     */
    public static function decodeSlot(mixed $value): ?array
    {
        if (! is_string($value) || ! str_contains($value, '|')) {
            return null;
        }

        [$providerId, $iso] = explode('|', $value, 2);

        try {
            return ['providerId' => $providerId, 'start' => CarbonImmutable::parse($iso)->utc()];
        } catch (Throwable) {
            return null;
        }
    }

    private static function slotHelper(Get $get): string
    {
        if (self::string($get('service_id')) === null) {
            return PracticeLang::t('practice.appointment.slot_helper.pick_service');
        }

        $count = count(self::slotOptions(
            self::string($get('location_id')),
            self::string($get('service_id')),
            self::string($get('provider_id')),
            self::string($get('date')),
        ));

        return $count === 0
            ? PracticeLang::t('practice.appointment.slot_helper.none')
            : PracticeLang::t('practice.appointment.slot_helper.count', ['count' => $count]);
    }

    private static function slotMatchingPrefill(Get $get, ?string $time = null): ?string
    {
        $time ??= self::string($get('prefill_time'));

        if ($time === null) {
            return null;
        }

        $options = self::slotOptions(
            self::string($get('location_id')),
            self::string($get('service_id')),
            self::string($get('provider_id')),
            self::string($get('date')),
        );

        foreach ($options as $key => $label) {
            if (str_starts_with($label, $time)) {
                return $key;
            }
        }

        return null;
    }

    private static function query(string $key): ?string
    {
        $value = request()->query($key);

        return is_string($value) && $value !== '' ? $value : null;
    }

    private static function string(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
